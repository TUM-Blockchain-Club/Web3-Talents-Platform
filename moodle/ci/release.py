"""Build/validate a code-only Moodle release. No runtime configuration or course data."""
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
import tarfile

TREES = ('plugins/local_web3talents', 'themes/web3talents', 'blocks/web3talents')
MAX_ARCHIVE = 32 * 1024 * 1024
MAX_CONTENT = 128 * 1024 * 1024


def allowed(name):
    path = PurePosixPath(name)
    return (str(path) == name and not path.is_absolute()
            and all(part not in ('', '.', '..') and not part.startswith('.') for part in path.parts)
            and any(name.startswith(tree + '/') for tree in TREES)
            and path.suffix not in ('.pem', '.key', '.sql', '.env', '.log'))


def digest(data):
    return hashlib.sha256(data).hexdigest()


def encode(files, commit):
    if not re.fullmatch(r'[0-9a-f]{40}', commit):
        raise ValueError('Invalid commit')
    if not files or any(not allowed(name) for name in files):
        raise ValueError('Invalid release paths')
    manifest = {'schema': 1, 'commit': commit, 'files': {name: digest(data) for name, data in files.items()}}
    stream = io.BytesIO()
    with tarfile.open(fileobj=stream, mode='w:gz') as archive:
        for name, data in {'manifest.json': json.dumps(manifest, sort_keys=True).encode(), **files}.items():
            entry = tarfile.TarInfo(name)
            entry.size = len(data)
            entry.mode = 0o644
            archive.addfile(entry, io.BytesIO(data))
    return stream.getvalue()


def decode(data):
    if len(data) > MAX_ARCHIVE:
        raise ValueError('Archive too large')
    files = {}
    size = 0
    with tarfile.open(fileobj=io.BytesIO(data), mode='r:gz') as archive:
        for entry in archive:
            size += entry.size
            if (not entry.isfile() or entry.name in files or len(files) >= 5000 or size > MAX_CONTENT
                    or (entry.name != 'manifest.json' and not allowed(entry.name))):
                raise ValueError('Unsafe archive entry')
            files[entry.name] = archive.extractfile(entry).read()
    manifest = json.loads(files.pop('manifest.json'))
    if manifest.get('schema') != 1 or not re.fullmatch(r'[0-9a-f]{40}', manifest.get('commit', '')):
        raise ValueError('Invalid manifest')
    if manifest['files'] != {name: digest(value) for name, value in files.items()}:
        raise ValueError('Release checksums differ')
    for tree in TREES:
        if tree + '/version.php' not in files:
            raise ValueError('Missing component version')
    return manifest, files


def snapshot(root):
    files = {}
    for tree in TREES:
        base = root / tree
        if not base.is_dir() or base.is_symlink():
            raise ValueError('Missing or symlinked component')
        for path in base.rglob('*'):
            if path.is_symlink():
                raise ValueError('Symlink in live code')
            if path.is_file():
                name = path.relative_to(root).as_posix()
                if not allowed(name):
                    raise ValueError('Unexpected live code file: ' + name)
                files[name] = path.read_bytes()
    return files


def check_transition(current, baseline, incoming):
    if baseline['files'] != {name: digest(value) for name, value in current.items()}:
        raise ValueError('Live code drift: reconcile the server before deploying')
    for tree in TREES:
        name = tree + '/version.php'
        if current.get(name) != incoming.get(name):
            raise ValueError('Component version change requires a separately reviewed Moodle upgrade')


def build(output):
    repo = Path(__file__).resolve().parents[2]
    commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=repo, text=True).strip()
    files = {}
    names = subprocess.check_output(['git', 'ls-tree', '-r', '--name-only', '-z', commit, '--',
                                     *['moodle/' + tree for tree in TREES]], cwd=repo).decode().split('\0')
    for name in filter(None, names):
        # Read committed blobs, never local runtime/uncommitted files.
        mode = subprocess.check_output(['git', 'ls-tree', commit, '--', name], cwd=repo).split()[0]
        if mode not in (b'100644', b'100755'):
            raise ValueError('Only regular tracked files can deploy')
        files[name.removeprefix('moodle/')] = subprocess.check_output(['git', 'show', commit + ':' + name], cwd=repo)
    data = encode(files, commit)
    decode(data)
    Path(output).write_bytes(data)
    print('Release:', commit, 'files:', len(files), 'sha256:', digest(data))


if __name__ == '__main__':
    if len(sys.argv) != 2:
        raise SystemExit('Usage: python3 moodle/ci/release.py OUTPUT.tgz')
    build(sys.argv[1])
