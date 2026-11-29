import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('monitor', Path(__file__).parents[2] / 'scripts/operations/monitor.py')
monitor = importlib.util.module_from_spec(spec)
spec.loader.exec_module(monitor)


class MonitorTest(unittest.TestCase):
    def test_failure_is_deduplicated_then_recovery_is_sent(self):
        sent = []
        state = {}
        monitor.notify(state, {'database': 'Database unavailable'}, 1000, sent.append)
        monitor.notify(state, {'database': 'Database unavailable'}, 1060, sent.append)
        self.assertEqual(len(sent), 1)
        monitor.notify(state, {}, 1120, sent.append)
        self.assertEqual(len(sent), 2)
        self.assertIn('RECOVERED', sent[-1])

    def test_delivery_failure_remains_pending(self):
        state = {}
        def fail(_):
            raise OSError('SMTP unavailable')
        with self.assertRaises(OSError):
            monitor.notify(state, {'database': 'Database unavailable'}, 1000, fail)
        sent = []
        monitor.notify(state, {'database': 'Database unavailable'}, 1060, sent.append)
        self.assertEqual(len(sent), 1)

    def test_persistent_failure_is_reminded(self):
        sent = []
        state = {}
        monitor.notify(state, {'disk': 'Disk almost full'}, 1000, sent.append)
        monitor.notify(state, {'disk': 'Disk almost full'}, 2000, sent.append)
        self.assertEqual(len(sent), 2)

    def test_deployment_lock_is_observed_without_blocking_monitor(self):
        import fcntl
        import tempfile
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'deploy.lock'
            self.assertFalse(monitor.deployment_active(path))
            with open(path, 'a') as held:
                fcntl.flock(held, fcntl.LOCK_EX)
                self.assertTrue(monitor.deployment_active(path))
            self.assertFalse(monitor.deployment_active(path))

    def test_monitor_check_failure_sends_deduplicated_alert_and_recovery(self):
        import json
        import tempfile
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            config = Path(directory) / 'config.json'
            config.write_text(json.dumps({'state': directory, 'storage': directory}))
            with patch('sys.argv', ['monitor', '--config', str(config)]), patch.object(monitor, 'mail') as send:
                with patch.object(monitor, 'collect', side_effect=RuntimeError('private failure')):
                    monitor.main()
                    monitor.main()
                self.assertEqual(send.call_count, 1)
                self.assertIn('monitor-check', send.call_args.args[1])
                self.assertNotIn('private failure', send.call_args.args[1])
                with patch.object(monitor, 'collect', return_value={}):
                    monitor.main()
                self.assertEqual(send.call_count, 2)
                self.assertIn('RECOVERED', send.call_args.args[1])

    def test_delivery_rehearsal_sends_labelled_failure_and_recovery(self):
        import json
        import tempfile
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            config = Path(directory) / 'config.json'
            config.write_text(json.dumps({}))
            with patch('sys.argv', ['monitor', '--config', str(config), '--test-alert']), patch.object(monitor, 'mail') as send:
                monitor.main()
                self.assertEqual(send.call_count, 2)
                self.assertIn('TEST:', send.call_args_list[0].args[1])
                self.assertIn('FAILURE:', send.call_args_list[0].args[1])
                self.assertIn('RECOVERED:', send.call_args_list[1].args[1])

    def test_backup_service_failure_alerts_even_when_previous_backup_is_fresh(self):
        import json
        import tempfile
        import time
        from unittest.mock import Mock, patch
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / 'active-color').write_text('blue')
            now = int(time.time())
            (root / 'backup.json').write_text(json.dumps({'at': now}))
            config = {'state': directory, 'storage': directory, 'services': [], 'installed_at': now,
                      'url': 'https://example.test', 'backup_status': str(root / 'backup.json'),
                      'backup_failure': str(root / 'absent')}
            response = Mock()
            response.__enter__ = Mock(return_value=Mock(status=200))
            response.__exit__ = Mock(return_value=False)
            def command(args, **kwargs):
                return 'exit-code' if 'show' in args else '0|0'
            with patch.object(monitor, 'deployment_active', return_value=False), patch.object(monitor, 'command', command), patch.object(monitor.urllib.request, 'urlopen', return_value=response), patch.object(monitor.shutil, 'disk_usage', return_value=Mock(total=100 * 1024**3, free=90 * 1024**3)):
                problems = monitor.collect(config, {}, now)
            self.assertIn('backup-failure', problems)
            self.assertNotIn('backup', problems)

    def test_outage_is_not_lost_when_email_recovers_after_the_website(self):
        import json
        import tempfile
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            config = Path(directory) / 'config.json'
            config.write_text(json.dumps({'state': directory, 'storage': directory}))
            with patch('sys.argv', ['monitor', '--config', str(config)]):
                with patch.object(monitor, 'collect', return_value={'website': 'Public check failed.'}), patch.object(monitor, 'mail', side_effect=OSError('SMTP unavailable')):
                    with self.assertRaises(OSError): monitor.main()
                with patch.object(monitor, 'collect', return_value={}), patch.object(monitor, 'mail') as send:
                    monitor.main()
                    self.assertEqual(send.call_count, 1)
                    self.assertIn('website', send.call_args.args[1])
                    self.assertIn('RECOVERED', send.call_args.args[1])

    def test_corrupt_monitor_state_raises_an_alert_instead_of_disabling_checks(self):
        import json
        import tempfile
        from unittest.mock import patch
        with tempfile.TemporaryDirectory() as directory:
            config = Path(directory) / 'config.json'
            config.write_text(json.dumps({'state': directory, 'storage': directory}))
            (Path(directory) / 'monitor.json').write_text('{')
            with patch('sys.argv', ['monitor', '--config', str(config)]), patch.object(monitor, 'collect', return_value={}), patch.object(monitor, 'mail') as send:
                monitor.main()
                self.assertEqual(send.call_count, 1)
                self.assertIn('monitor-state', send.call_args.args[1])

    def test_invalid_state_field_types_cannot_disable_alerts(self):
        import json
        import tempfile
        from unittest.mock import patch
        cases = [{'last_sent': 'bad'}, {'pending': {'website': []}},
                 {'pending': {'website': {'first_at': 'bad'}}}, {'observed': {'website': []}}]
        for state in cases:
            with self.subTest(state=state), tempfile.TemporaryDirectory() as directory:
                config = Path(directory) / 'config.json'
                config.write_text(json.dumps({'state': directory, 'storage': directory}))
                (Path(directory) / 'monitor.json').write_text(json.dumps(state))
                with patch('sys.argv', ['monitor', '--config', str(config)]), patch.object(monitor, 'collect', return_value={'website': 'Failed'}), patch.object(monitor, 'mail') as send:
                    monitor.main()
                    self.assertEqual(send.call_count, 1)
                    self.assertIn('monitor-state', send.call_args.args[1])

    def test_signal_file_reads_fail_closed_on_partial_json(self):
        import tempfile
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'signal.json'
            path.write_text('{')
            with self.assertRaises(ValueError):
                monitor.read_json(path)
