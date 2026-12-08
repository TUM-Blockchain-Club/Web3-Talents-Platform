import importlib.util
import io
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
from types import SimpleNamespace
from release import TREES, decode, encode, snapshot

spec = importlib.util.spec_from_file_location('receiver', Path(__file__).with_name('oracle-receiver.py'))
receiver = importlib.util.module_from_spec(spec)
spec.loader.exec_module(receiver)


class ReceiverTests(unittest.TestCase):
    def test_deploy_and_failed_smoke_check_rollback(self):
        for fail in [False, True]:
            with self.subTest(fail=fail), tempfile.TemporaryDirectory() as directory:
                root = Path(directory).resolve() / 'code'
                state = Path(directory).resolve() / 'state'
                root.mkdir(); state.mkdir()
                old = {tree + '/version.php': b'<?php // same version' for tree in TREES}
                old[TREES[0] + '/index.php'] = b'previous code'
                new = dict(old)
                new[TREES[0] + '/index.php'] = b'new code'
                new[TREES[0] + '/new/page.php'] = b'new page'
                manifest, _ = decode(encode(old, 'a' * 40))
                (state / 'current.json').write_text(json.dumps(manifest))
                with patch.object(receiver, 'ROOT', root), patch.object(receiver, 'STATE', state):
                    receiver.write_files(old, {})
                    def run(*args, **kwargs):
                        if args[0] == 'curl':
                            if fail:
                                raise RuntimeError('Synthetic failed health check')
                            return 'name="username" name="password"'
                    originalmask = os.umask(0o077)
                    try:
                        with patch.object(receiver.os, 'geteuid', return_value=0), \
                             patch.object(receiver.sys, 'argv', ['receiver']), \
                             patch.object(receiver.sys, 'stdin', SimpleNamespace(buffer=io.BytesIO(encode(new, 'b' * 40)))), \
                             patch.object(receiver, 'run', side_effect=run), \
                             patch.object(receiver, 'php', return_value='0') as php:
                            if fail:
                                with self.assertRaises(RuntimeError):
                                    receiver.main()
                            else:
                                receiver.main()
                            php.assert_any_call('maintenance.php', '--disable')
                    finally:
                        os.umask(originalmask)
                self.assertEqual(snapshot(root), old if fail else new)
                self.assertEqual(json.loads((state / 'current.json').read_text())['commit'], ('a' if fail else 'b') * 40)
                self.assertEqual(len(list(state.glob('backup-*.tgz'))), 1)

    def test_write_and_partial_rollback_with_private_umask(self):
        with tempfile.TemporaryDirectory() as directory:
            receiver.ROOT = Path(directory).resolve()
            name = 'plugins/local_web3talents/new/nested/example.php'
            oldmask = os.umask(0o077)
            try:
                receiver.write_files({name: b'new'}, {})
            finally:
                os.umask(oldmask)
            target = receiver.ROOT / name
            self.assertEqual(target.read_bytes(), b'new')
            self.assertEqual(target.stat().st_mode & 0o777, 0o644)
            for parent in target.parents:
                if parent == receiver.ROOT:
                    break
                self.assertEqual(parent.stat().st_mode & 0o777, 0o755)
            # A failed deploy may not have created every incoming file yet.
            receiver.write_files({}, {name: b'new', name + '.missing': b'not written'})
            self.assertFalse(target.exists())

    def test_refuses_symlink_parent(self):
        with tempfile.TemporaryDirectory() as directory:
            receiver.ROOT = Path(directory).resolve()
            (receiver.ROOT / 'plugins').symlink_to('/tmp')
            with self.assertRaises(ValueError):
                receiver.write_files({'plugins/local_web3talents/index.php': b'no'}, {})
