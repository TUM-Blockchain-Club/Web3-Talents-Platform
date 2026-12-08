import io
import json
from pathlib import Path
import tarfile
import tempfile
import unittest
from release import TREES, allowed, check_transition, decode, digest, encode, snapshot


class ReleaseTests(unittest.TestCase):
    def setUp(self):
        self.files = {tree + '/version.php': b'<?php $plugin->version = 1;' for tree in TREES}
        self.files[TREES[0] + '/index.php'] = b'<?php echo "fixture";'
        self.manifest, _ = decode(encode(self.files, 'a' * 40))

    def test_roundtrip(self):
        self.assertEqual(decode(encode(self.files, 'a' * 40))[1], self.files)

    def test_reject_paths(self):
        for name in ['/etc/passwd', '../config.php', 'plugins/local_web3talents/../config.php',
                     'plugins/local_web3talents/.env', 'src/config.php', 'moodledata/file']:
            self.assertFalse(allowed(name), name)

    def test_reject_link_and_duplicate(self):
        for symlink in [True, False]:
            stream = io.BytesIO()
            with tarfile.open(fileobj=stream, mode='w:gz') as tar:
                entry = tarfile.TarInfo(TREES[0] + '/index.php')
                if symlink:
                    entry.type = tarfile.SYMTYPE
                    entry.linkname = '/etc/passwd'
                tar.addfile(entry)
                if not symlink:
                    tar.addfile(entry)
            with self.assertRaises(ValueError):
                decode(stream.getvalue())

    def test_drift_blocks_deploy(self):
        drift = dict(self.files)
        drift[TREES[0] + '/index.php'] = b'private server override'
        with self.assertRaisesRegex(ValueError, 'drift'):
            check_transition(drift, self.manifest, self.files)

    def test_migrations_blocked(self):
        incoming = dict(self.files)
        incoming[TREES[0] + '/version.php'] = b'new schema'
        with self.assertRaisesRegex(ValueError, 'upgrade'):
            check_transition(self.files, self.manifest, incoming)

    def test_code_only_change_allowed(self):
        incoming = dict(self.files)
        incoming[TREES[0] + '/index.php'] = b'reviewed change'
        check_transition(self.files, self.manifest, incoming)

    def test_snapshot_rejects_symlink(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for name, data in self.files.items():
                target = root / name
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(data)
            self.assertEqual(snapshot(root), self.files)
            (root / TREES[0] / 'link.php').symlink_to('/etc/passwd')
            with self.assertRaises(ValueError):
                snapshot(root)


if __name__ == '__main__':
    unittest.main()
