#!/usr/bin/env python3
"""Independent host monitor. Configuration and SMTP secrets remain root-only."""
import argparse
import fcntl
import json
import os
from pathlib import Path
import shutil
import smtplib
import ssl
import subprocess
import time
import urllib.request
from email.message import EmailMessage

DAILY_TASKS = ['dhiran-accrue-interest', 'dhiran-forfeiture-check', 'subscription-check-expiry',
               'dhiran-purge-old-loan-uploads', 'dhiran-prune-idempotency-keys']


def read_json(path):
    with open(path) as stream:
        fcntl.flock(stream, fcntl.LOCK_SH)
        return json.load(stream)


def save_json(path, value):
    temporary = Path(str(path) + '.tmp')
    with open(temporary, 'w') as stream:
        os.chmod(temporary, 0o600)
        json.dump(value, stream)
        stream.flush()
        os.fsync(stream.fileno())
    os.replace(temporary, path)


def validate_state(state):
    if not isinstance(state, dict) or any(not isinstance(state.get(key, {}), dict) for key in ['problems', 'observed', 'pending', 'signals']):
        raise ValueError('Invalid monitor state shape.')
    def timestamp(value):
        return type(value) is int and 0 <= value <= int(time.time()) + 86400
    if not timestamp(state.get('last_sent', 0)):
        raise ValueError('Invalid delivery timestamp.')
    if any(not isinstance(value, str) for key in ['problems', 'observed'] for value in state.get(key, {}).values()):
        raise ValueError('Invalid observed problem.')
    if any(type(value) is not int or value < 0 for value in state.get('signals', {}).values()):
        raise ValueError('Invalid signal count.')
    for event in state.get('pending', {}).values():
        if not isinstance(event, dict) or not timestamp(event.get('first_at')) or not timestamp(event.get('last_at', 0)) or not isinstance(event.get('failure', ''), str) or type(event.get('recovered', False)) is not bool:
            raise ValueError('Invalid pending event.')


def notify(state, problems, now, send):
    observed = state.get('observed', state.get('problems', {}))
    pending = state.setdefault('pending', {})
    for key, message in problems.items():
        if observed.get(key) != message:
            event = pending.setdefault(key, {'first_at': now})
            event.update(failure=message, recovered=False, last_at=now)
    for key in set(observed) - set(problems):
        event = pending.setdefault(key, {'first_at': now})
        event.update(recovered=True, last_at=now)
    state['observed'] = problems.copy()
    if not pending and (not problems or now - state.get('last_sent', 0) < 900):
        return
    lines = ['MyDhiranBook operations']
    if pending:
        for key, event in sorted(pending.items()):
            if event.get('failure'):
                lines.append(f"FAILURE: {key}: {event['failure']}")
            if event.get('recovered'):
                lines.append(f'RECOVERED: {key}')
            lines.append('First observed UTC: ' + time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime(event['first_at'])))
    else:
        lines += [f'FAILURE: {key}: {message}' for key, message in sorted(problems.items())]
    send('\n'.join(lines))
    # Pending transitions are durable even if the service recovers before SMTP does.
    state['pending'] = {}
    state['problems'] = problems.copy()
    state['last_sent'] = now


def mail(config, body):
    smtp = config['smtp']
    message = EmailMessage()
    message['From'] = smtp['from']
    message['To'] = config['recipient']
    message['Subject'] = '[MyDhiranBook] ' + ('TEST alert' if body.startswith('TEST') else 'Operations status')
    message.set_content(body + '\n\nUTC: ' + time.strftime('%Y-%m-%d %H:%M:%S', time.gmtime()))
    context = ssl.create_default_context()
    use_ssl = smtp.get('scheme') == 'smtps' or int(smtp['port']) == 465
    client_type = smtplib.SMTP_SSL if use_ssl else smtplib.SMTP
    with client_type(smtp['host'], int(smtp['port']), timeout=20, **({'context': context} if use_ssl else {})) as client:
        if not use_ssl:
            client.starttls(context=context)
        if smtp.get('username'):
            client.login(smtp['username'], smtp['password'])
        refused = client.send_message(message)
        if refused:
            raise RuntimeError('Alert recipient refused.')


def command(arguments, timeout=15):
    return subprocess.check_output(arguments, text=True, timeout=timeout, stderr=subprocess.DEVNULL).strip()


def deployment_active(path='/var/lock/mydhiranbook-deploy.lock'):
    with open(path, 'a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_SH | fcntl.LOCK_NB)
            return False
        except BlockingIOError:
            return True


def collect(config, state, now):
    problems = {}
    deploying = deployment_active()
    try:
        active_color = (Path(config['state']) / 'active-color').read_text().strip()
    except OSError:
        active_color = ''
        problems['deployment-state'] = 'Active environment state is unavailable.'
    for service in config['services']:
        if deploying and (service == 'mydhiranbook-queue' or (service.startswith('mydhiranbook-php84@') and not service.endswith('@' + active_color))):
            continue
        try:
            command(['systemctl', 'is-active', '--quiet', service])
        except (subprocess.SubprocessError, OSError):
            problems['service-' + service] = 'Required service is not active.'
    for label, url in [('website', config['url'] + '/up'), ('login', config['url'] + '/login')]:
        try:
            with urllib.request.urlopen(url, timeout=12) as response:
                if response.status != 200:
                    raise ValueError('Non-success response.')
        except Exception:
            problems[label] = 'Public HTTPS health check failed.'
    usage = shutil.disk_usage(config['storage'])
    if usage.free < max(2 * 1024**3, usage.total * .1):
        problems['disk'] = 'Less than 10 percent or 2 GB disk space remains.'
    signals = Path(config['storage']) / 'app/operations'
    installed = config['installed_at']
    for name, maximum in [('scheduler', 180), ('worker', 300)]:
        try:
            at = read_json(signals / f'heartbeat-{name}.json')['at']
        except (OSError, ValueError, KeyError):
            at = installed
        if now - at > maximum:
            problems[name] = 'Heartbeat is missing or stale.'
    for name in DAILY_TASKS:
        try:
            task = read_json(signals / f'task-{name}.json')
            if not task['success']:
                problems[name] = 'Daily task reported failure.'
            last = task.get('last_success_at') or installed
        except (OSError, ValueError, KeyError):
            last = installed
        if now - last > 26 * 3600:
            problems[name] = 'Daily task has not succeeded in 26 hours.'
    for path in signals.glob('alert-*.json'):
        try:
            signal = read_json(path)
            delivered = state.get('signals', {}).get(path.name, 0)
            if signal['count'] > delivered:
                problems[path.stem] = 'Application failure recorded; review private application logs.'
        except (OSError, ValueError, KeyError):
            problems['signals'] = 'An application signal could not be read.'
    try:
        sql = "select (select count(*) from jobs where queue='dhiran-production' and available_at < extract(epoch from now())-300), (select count(*) from failed_jobs)"
        counts = command(['sudo', '-u', 'postgres', 'psql', '-X', '-At', '-d', 'dhiran_production', '-c', sql]).split('|')
        if int(counts[0]) > 0:
            problems['queue-backlog'] = 'Background jobs have been waiting longer than five minutes.'
        if int(counts[1]) > 0:
            problems['failed-jobs'] = 'Failed background jobs require review.'
    except (subprocess.SubprocessError, OSError, ValueError, IndexError):
        problems['database'] = 'Database or queue checks failed.'
    try:
        backup = read_json(config['backup_status'])
        if now - backup['at'] > 26 * 3600:
            problems['backup'] = 'No verified backup in 26 hours.'
    except (OSError, ValueError, KeyError):
        problems['backup'] = 'No verified backup status is available.'
    if (Path(config['state']) / 'deployment-failed').exists():
        problems['deployment'] = 'A deployment failed; inspect recovery checks before acknowledging it.'
    try:
        result = command(['systemctl', 'show', '--property=Result', '--value', 'mydhiranbook-backup.service'])
        if result != 'success':
            problems['backup-failure'] = 'The backup service did not complete successfully.'
    except (subprocess.SubprocessError, OSError):
        problems['backup-failure'] = 'The backup service result could not be checked.'
    if Path(config['backup_failure']).exists():
        problems['backup-failure'] = 'The latest backup or restore rehearsal failed.'
    return problems


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--config', default='/etc/mydhiranbook-operations.json')
    parser.add_argument('--test-alert', action='store_true')
    args = parser.parse_args()
    config = read_json(args.config)
    if args.test_alert:
        rehearsal = {}
        send = lambda body: mail(config, 'TEST: Alert delivery rehearsal. No production failure or customer data.\n\n' + body)
        now = int(time.time())
        notify(rehearsal, {'delivery-test': 'Synthetic failure for delivery verification.'}, now, send)
        notify(rehearsal, {}, now + 1, send)
        print('Failure and recovery test alerts accepted by SMTP.')
        return
    directory = Path(config['state'])
    directory.mkdir(mode=0o700, parents=True, exist_ok=True)
    with open(directory / 'monitor.lock', 'a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        path = directory / 'monitor.json'
        invalid_state = False
        try:
            state = read_json(path) if path.exists() else {}
            validate_state(state)
        except (OSError, ValueError):
            state = {}
            invalid_state = True
            try:
                os.replace(path, directory / ('monitor.invalid-' + str(time.time_ns()) + '.json'))
            except OSError:
                pass
        now = int(time.time())
        try:
            problems = collect(config, state, now)
        except Exception:
            problems = dict(state.get('observed', state.get('problems', {})))
            problems['monitor-check'] = 'Health checks could not complete; inspect the monitor journal.'
        if invalid_state:
            problems['monitor-state'] = 'Saved monitor state was unreadable and has been rebuilt.'
        signal_counts = {}
        for signal in (Path(config['storage']) / 'app/operations').glob('alert-*.json'):
            try:
                signal_counts[signal.name] = read_json(signal)['count']
            except (OSError, ValueError, KeyError):
                pass
        try:
            notify(state, problems, now, lambda body: mail(config, body))
        except Exception:
            save_json(path, state)
            raise
        # Leave signals active until fifteen quiet minutes have passed, then send recovery.
        previous_counts = state.setdefault('signals', {})
        for name, count in signal_counts.items():
            try:
                record = read_json(Path(config['storage']) / 'app/operations' / name)
                if now - record['last_at'] >= 900:
                    previous_counts[name] = count
            except (OSError, ValueError, KeyError):
                pass
        save_json(path, state)
        print('Health checks complete; active issues:', ', '.join(sorted(problems)) or 'none')


if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        # SMTP errors can include addresses or credentials: log only the error class.
        print('Operations monitor failed:', type(error).__name__, flush=True)
        raise SystemExit(1)
