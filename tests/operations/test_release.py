"""Exercise the real Bash rollout with filesystem fixtures and isolated process adapters."""
from pathlib import Path
import os
import subprocess
import tempfile
import unittest

SOURCE = Path(__file__).parents[2] / 'scripts/operations/release.sh'


class ReleaseTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        self.bin = self.root / 'bin'
        self.bin.mkdir()
        paths = ['var/www/mydhiranbook-releases/old/public/build/assets',
                 'var/www/mydhiranbook-releases/old/vendor',
                 'root/mydhiranbook-releases/test-20261129/public/build/assets',
                 'root/mydhiranbook-releases/test-20261129/vendor',
                 'etc/nginx', 'var/lib/mydhiranbook-operations', 'var/lock',
                 'opt/mydhiranbook-operations']
        for path in paths:
            (self.root / path).mkdir(parents=True, exist_ok=True)
        self.old = self.root / 'var/www/mydhiranbook-releases/old'
        self.previous = self.root / 'var/www/mydhiranbook-releases/previous'
        (self.previous / 'vendor').mkdir(parents=True)
        (self.previous / 'vendor/autoload.php').touch()
        self.new = self.root / 'root/mydhiranbook-releases/test-20261129'
        for release in [self.old, self.new]:
            (release / 'vendor/autoload.php').touch()
        self.current = self.root / 'var/www/mydhiranbook-current'
        self.current.symlink_to(self.old)
        (self.root / 'var/www/mydhiranbook-blue').symlink_to(self.old)
        (self.root / 'var/www/mydhiranbook-green').symlink_to(self.previous)
        self.state = self.root / 'var/lib/mydhiranbook-operations'
        (self.state / 'active-color').write_text('blue\n')
        (self.state / 'previous-release').write_text(str(self.previous)+'\n')
        self.active = self.root / 'etc/nginx/mydhiranbook-active.conf'
        self.active.write_text('old configuration\n')
        backup = self.root / 'opt/mydhiranbook-operations/backup.sh'
        backup.write_text('#!/bin/bash\nexit 0\n')
        (backup.parent / 'release-check.php').touch()
        script = SOURCE.read_text()
        for prefix in ['/var/www/', '/var/lib/', '/var/lock/', '/etc/nginx/', '/opt/', '/root/']:
            script = script.replace(prefix, str(self.root) + prefix)
        self.script = self.root / 'release.sh'
        self.script.write_text(script)
        self.adapter('sudo', '''import os, sys
if os.environ.get('FAIL_MODE') == 'helper' and sys.argv[-1] == 'identity': raise SystemExit(1)
if os.environ.get('FAIL_MODE') == 'build' and sys.argv[-1] == 'optimize': raise SystemExit(1)
if sys.argv[-1] == 'identity': print('same identity')
elif sys.argv[-1] == 'pending' and os.environ.get('FAIL_MODE') == 'migration': print('unapproved  unsafe.php')
''')
        self.adapter('systemctl', '''import os,sys
from pathlib import Path
root=Path(os.environ['FIXTURE'])
with open(root/'services.log','a') as stream: stream.write(' '.join(sys.argv[1:])+'\\n')
mode=os.environ.get('FAIL_MODE')
command=' '.join(sys.argv[1:])
fail=(mode in ['fpm-start','interrupt'] and command=='start mydhiranbook-php84@green') or (mode=='queue-start' and command=='start mydhiranbook-queue')
if fail and not (root/'injected').exists():
 (root/'injected').touch()
 if mode=='interrupt':
  import signal
  os.kill(os.getppid(),signal.SIGTERM)
 raise SystemExit(1)
''')
        self.adapter('mv', '''import os,sys,subprocess,signal
from pathlib import Path
result=subprocess.call(['/bin/mv']+sys.argv[1:])
marker=Path(os.environ['FIXTURE'])/'injected'
if os.environ.get('FAIL_MODE')=='current-interrupt' and sys.argv[-1].endswith('/mydhiranbook-current') and not marker.exists():
 marker.touch(); os.kill(os.getppid(),signal.SIGTERM)
raise SystemExit(result)
''')
        self.adapter('nginx', '''import os
from pathlib import Path
marker=Path(os.environ['FIXTURE'])/'injected'
if os.environ.get('FAIL_MODE')=='nginx' and not marker.exists():
 marker.touch(); raise SystemExit(1)
''')
        self.adapter('install', '''from pathlib import Path
import sys
Path(sys.argv[-1]).mkdir(parents=True, exist_ok=True)
''')
        self.adapter('rsync', '''import shutil, sys
from pathlib import Path
source, target=map(Path,sys.argv[-2:])
shutil.copytree(source,target,dirs_exist_ok=True)
''')
        self.adapter('curl', '''import os, sys
from pathlib import Path
mode=os.environ.get('FAIL_MODE','')
url=sys.argv[-1]
if '-I' in sys.argv:
 import re
 config=(Path(os.environ['FIXTURE'])/'etc/nginx/mydhiranbook-active.conf').read_text()
 print('X-Dhiran-Release: '+re.search('X-Dhiran-Release \"([^\"]+)\"',config).group(1)); raise SystemExit()
status='302' if url.endswith('/dhiran/loans') else '200'
if mode == 'candidate' and ':18082' in url: status='503'
if mode == 'failed-recovery' and 'https:' in url: status='503'
if mode == 'post-switch' and 'https:' in url and 'old configuration' not in (Path(os.environ['FIXTURE'])/'etc/nginx/mydhiranbook-active.conf').read_text(): status='503'
print(status,end='')
''')

    def adapter(self, name, code):
        path = self.bin / name
        path.write_text('#!/usr/bin/python3\n' + code)
        path.chmod(0o755)

    def run_release(self, mode='', action='deploy'):
        env = dict(os.environ, PATH=str(self.bin) + ':' + os.environ['PATH'], FIXTURE=str(self.root), FAIL_MODE=mode)
        return subprocess.run(['bash', str(self.script), action, 'test-20261129'], env=env, capture_output=True, text=True)

    def test_success_switches_complete_release_and_retains_previous(self):
        result = self.run_release()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve().name, 'test-20261129')
        self.assertEqual((self.state / 'previous-release').read_text().strip(), str(self.old))
        self.assertEqual((self.state / 'active-color').read_text().strip(), 'green')

    def test_failed_helper_triggers_recovery(self):
        result = self.run_release('helper')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertIn('Previous release restored and checked', result.stderr)
        self.assertTrue((self.state / 'deployment-failed').exists())
        self.assertEqual(self.current.resolve(), self.old)

    def test_failed_build_triggers_recovery(self):
        result = self.run_release('build')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertIn('Previous release restored and checked', result.stderr)
        self.assertEqual(self.current.resolve(), self.old)

    def test_bad_candidate_never_changes_public_traffic(self):
        result = self.run_release('candidate')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve(), self.old)
        self.assertEqual(self.active.read_text(), 'old configuration\n')

    def test_failed_public_check_restores_traffic_and_worker_release(self):
        result = self.run_release('post-switch')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve(), self.old)
        self.assertEqual(self.active.read_text(), 'old configuration\n')
        self.assertEqual((self.root / 'services.log').read_text().count('stop mydhiranbook-queue'), 2)
        self.assertEqual((self.root / 'services.log').read_text().count('start mydhiranbook-queue'), 2)
        self.assertTrue((self.state / 'deployment-failed').exists())

    def test_failed_recovery_is_not_reported_as_success(self):
        result = self.run_release('failed-recovery')
        self.assertEqual(result.returncode, 2, result.stdout + result.stderr)
        self.assertIn('Immediate operator intervention required', result.stderr)
        self.assertTrue((self.state / 'deployment-failed').exists())

    def test_unapproved_migration_never_changes_public_traffic(self):
        result = self.run_release('migration')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve(), self.old)
        self.assertEqual(self.active.read_text(), 'old configuration\n')

    def test_rejected_candidate_preserves_the_previous_rollback_environment(self):
        result = self.run_release('candidate')
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual((self.root / 'var/www/mydhiranbook-green').resolve(), self.previous)
        self.assertEqual((self.state / 'previous-release').read_text().strip(), str(self.previous))

    def test_diagnostic_write_failure_cannot_prevent_traffic_recovery(self):
        (self.state / 'deployment-failed').symlink_to('/dev/full')
        result = self.run_release('post-switch')
        self.assertEqual(self.current.resolve(), self.old, result.stdout + result.stderr)
        self.assertEqual(self.active.read_text(), 'old configuration\n')

    def test_manual_rollback_selects_the_previous_complete_release(self):
        result = self.run_release(action='rollback')
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve(), self.previous)
        self.assertEqual((self.state / 'previous-release').read_text().strip(), str(self.old))

    def test_metadata_failure_restores_previous_rollback_pointer(self):
        self.adapter('date', "import sys,subprocess\nif sys.argv[1:] == ['+%s']: raise SystemExit(1)\nraise SystemExit(subprocess.call(['/usr/bin/date']+sys.argv[1:]))\n")
        result = self.run_release()
        self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
        self.assertEqual(self.current.resolve(), self.old)
        self.assertEqual((self.state / 'previous-release').read_text().strip(), str(self.previous))

    def test_service_start_interrupt_and_nginx_failures_restore_both_environments(self):
        for mode in ['fpm-start', 'interrupt', 'queue-start', 'nginx', 'current-interrupt']:
            with self.subTest(mode=mode):
                result = self.run_release(mode)
                self.assertEqual(result.returncode, 1, result.stdout + result.stderr)
                self.assertEqual(self.current.resolve(), self.old)
                self.assertEqual(self.active.read_text(), 'old configuration\n')
                self.assertEqual((self.root / 'var/www/mydhiranbook-green').resolve(), self.previous)
                self.assertEqual((self.state / 'previous-release').read_text().strip(), str(self.previous))
                # Each fault starts from an independent release artifact and injection point.
                import shutil
                shutil.rmtree(self.root / 'var/www/mydhiranbook-releases/test-20261129')
                (self.root / 'injected').unlink(missing_ok=True)

    def tearDown(self):
        self.temp.cleanup()
