from pathlib import Path
import json
import os
import subprocess
import tempfile
import unittest

SOURCE = Path(__file__).parents[2] / 'scripts/operations/backup.sh'


class BackupTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        self.bin = self.root / 'bin'
        self.bin.mkdir()
        for path in ['root', 'var/lib/mydhiranbook-operations', 'var/lock', 'var/www/mydhiranbook/storage/app/private']:
            (self.root / path).mkdir(parents=True, exist_ok=True)
        (self.root / 'root/.mydhiranbook-release-backup-pass').write_text('synthetic key')
        (self.root / 'var/www/mydhiranbook/.env').write_text('SYNTHETIC=true\n')
        (self.root / 'var/www/mydhiranbook/storage/app/private/example.txt').write_text('synthetic file')
        script = SOURCE.read_text()
        for prefix in ['/var/www/', '/var/lib/', '/var/lock/', '/root/']:
            script = script.replace(prefix, str(self.root) + prefix)
        self.script = self.root / 'backup.sh'
        self.script.write_text(script)
        self.adapter('sudo', '''import os,sys
from pathlib import Path
with open(Path(os.environ['FIXTURE'])/'postgres.log','a') as stream: stream.write(' '.join(sys.argv[3:])+'\\n')
command=sys.argv[3]
if command==os.environ.get('FAIL_STEP'): raise SystemExit(1)
if command == 'pg_dump': print('synthetic dump')
elif command == 'pg_restore':
 sys.stdin.read()
 if os.environ.get('FAIL_RESTORE') == '1': raise SystemExit(1)
elif command == 'psql': print('1')
''')
        self.adapter('gpg', '''from pathlib import Path
import os,sys
if '--output' in sys.argv and os.environ.get('FAIL_STEP')=='encryption': raise SystemExit(1)
if '--decrypt' in sys.argv: sys.stdout.buffer.write(Path(sys.argv[-1]).read_bytes())
else: Path(sys.argv[sys.argv.index('--output')+1]).write_bytes(sys.stdin.buffer.read())
''')

        self.adapter('rsync', "import os\nif os.environ.get('FAIL_STEP')=='offsite': raise SystemExit(1)\n")

    def adapter(self, name, code):
        path = self.bin / name
        path.write_text('#!/usr/bin/python3\n' + code)
        path.chmod(0o755)

    def run_backup(self, fail=False, fault='', offsite=''):
        env = dict(os.environ, PATH=str(self.bin) + ':' + os.environ['PATH'], FAIL_RESTORE='1' if fail else '0', FAIL_STEP=fault, FIXTURE=str(self.root), OFFSITE_TARGET=offsite)
        return subprocess.run(['bash', str(self.script)], env=env, capture_output=True, text=True)

    def test_success_is_recorded_only_after_database_restore(self):
        result = self.run_backup()
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        record = json.loads((self.root / 'var/lib/mydhiranbook-operations/backup.json').read_text())
        self.assertTrue(record['restore_verified'])

    def test_restore_failure_marks_backup_failed_and_does_not_claim_success(self):
        result = self.run_backup(True)
        self.assertNotEqual(result.returncode, 0)
        self.assertTrue((self.root / 'var/lib/mydhiranbook-operations/backup-failed').exists())
        self.assertFalse((self.root / 'var/lib/mydhiranbook-operations/backup.json').exists())

    def test_dump_encryption_database_creation_and_upload_failures_never_replace_last_good_status(self):
        for fault in ['pg_dump', 'encryption', 'createdb', 'offsite']:
            with self.subTest(fault=fault):
                state = self.root / 'var/lib/mydhiranbook-operations'
                previous = '{"at":123,"restore_verified":true}'
                (state / 'backup.json').write_text(previous)
                result = self.run_backup(fault=fault, offsite='fixture@example.test:/backups')
                self.assertNotEqual(result.returncode, 0, result.stdout + result.stderr)
                self.assertEqual((state / 'backup.json').read_text(), previous)
                self.assertTrue((state / 'backup-failed').exists())
                self.assertIn('dropdb --if-exists dhiran_restorecheck_', (self.root / 'postgres.log').read_text())
                # Timestamp names have one-second resolution; clear only this fixture between subcases.
                import shutil
                shutil.rmtree(self.root / 'root/mydhiranbook-backups/automatic')

    def test_offsite_success_is_recorded_and_retention_preserves_unrelated_directories(self):
        import time
        base = self.root / 'root/mydhiranbook-backups/automatic'
        old = base / '20250101T000000Z'
        other = base / 'manual-archive'
        for path in [old, other]:
            path.mkdir(parents=True)
            os.utime(path, (time.time()-45*86400,)*2)
        result = self.run_backup(offsite='fixture@example.test:/backups')
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        record = json.loads((self.root / 'var/lib/mydhiranbook-operations/backup.json').read_text())
        self.assertTrue(record['offsite_copied'])
        self.assertFalse(old.exists())
        self.assertTrue(other.exists())

    def tearDown(self):
        self.temp.cleanup()
