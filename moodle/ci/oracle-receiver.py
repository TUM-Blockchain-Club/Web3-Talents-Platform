#!/usr/bin/python3
"""Root-owned, forced-command SSH receiver. Install with release.py; never grant a general root shell.

No arguments: accept a release on stdin. --bootstrap FILE: operator-only initial baseline.
Database/core/configuration upgrades are deliberately excluded.
"""
import fcntl
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import time
from release import MAX_ARCHIVE, TREES, check_transition, decode, encode, snapshot

ROOT = Path('/opt/web3talents/moodle')
STATE = Path('/var/lib/web3talents-deploy')
CONTAINER = 'moodle-web-1'


def run(*args, capture=False):
    return subprocess.run(args, check=True, stdout=subprocess.PIPE if capture else None,
                          text=True, timeout=180).stdout


def php(script, *args, capture=False):
    return run('docker', 'exec', '-u', 'www-data', CONTAINER, 'php',
               '/var/www/html/admin/cli/' + script, *args, capture=capture)


def write_files(desired, previous):
    # decode() restricts every path. Never extract a caller-provided tar into the live filesystem.
    for name, data in desired.items():
        dest = ROOT / name
        if any(parent.is_symlink() for parent in dest.parents) or dest.is_symlink():
            raise ValueError('Symlink target refused')
        # State/backups stay private under umask 077; new web-code directories must be readable.
        for parent in reversed(dest.parent.parents):
            if parent != ROOT and ROOT not in parent.parents:
                continue
            if not parent.exists():
                parent.mkdir()
                parent.chmod(0o755)
        if not dest.parent.exists():
            dest.parent.mkdir()
            dest.parent.chmod(0o755)
        with tempfile.NamedTemporaryFile(dir=dest.parent, delete=False) as handle:
            handle.write(data)
            temporary = Path(handle.name)
        temporary.chmod(0o644)
        temporary.replace(dest)
    # Explicit, validated file paths only; never recursively delete a component or data directory.
    for name in previous.keys() - desired.keys():
        (ROOT / name).unlink(missing_ok=True)


def main():
    if os.geteuid() != 0:
        raise SystemExit('Run through the fixed sudo/SSH deployment entry point')
    os.umask(0o077)
    STATE.mkdir(mode=0o700, parents=True, exist_ok=True)
    with (STATE / 'deploy.lock').open('w') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        bootstrap = len(sys.argv) == 3 and sys.argv[1] == '--bootstrap'
        if len(sys.argv) != 1 and not bootstrap:
            raise ValueError('Unsupported arguments')
        data = Path(sys.argv[2]).read_bytes() if bootstrap else sys.stdin.buffer.read(MAX_ARCHIVE + 1)
        manifest, incoming = decode(data)
        current = snapshot(ROOT)
        statefile = STATE / 'current.json'
        if bootstrap:
            if statefile.exists():
                raise ValueError('Baseline already exists; investigate drift instead of resetting it')
            if current != incoming:
                raise ValueError('Bootstrap refused: live code does not exactly match the approved Git release')
            statefile.write_text(json.dumps(manifest))
            print('Baseline registered:', manifest['commit'])
            return
        if not statefile.is_file():
            raise ValueError('An operator must reconcile and bootstrap the live baseline first')
        baseline = json.loads(statefile.read_text())
        check_transition(current, baseline, incoming)
        if current == incoming:
            statefile.write_text(json.dumps(manifest))
            print('Already deployed:', manifest['commit'])
            return
        maintenance = php('cfg.php', '--name=maintenance_enabled', capture=True).strip()
        if maintenance != '0':
            raise ValueError('Site already in maintenance or status unknown; operator review required')
        backup = STATE / ('backup-' + str(time.time_ns()) + '.tgz')
        backup.write_bytes(encode(current, baseline['commit']))
        print('Code backup:', backup.name)
        php('maintenance.php', '--enable')
        try:
            run('docker', 'stop', '--time', '30', CONTAINER)
            write_files(incoming, current)
            run('docker', 'start', CONTAINER)
            php('purge_caches.php')
            php('maintenance.php', '--disable')
            # Anonymous HTTP smoke check only: never launch cron, mail or setup scripts.
            body = run('curl', '--fail', '--silent', '--show-error', '--location', '--max-redirs', '3', '--retry', '6',
                       '--retry-connrefused', '--retry-delay', '2', '--max-time', '20',
                       'https://moodle.web3-talents.com/login/index.php', capture=True)
            if 'name="username"' not in body or 'name="password"' not in body:
                raise RuntimeError('Login page smoke check failed')
        except BaseException:
            print('Deploy failed; restoring matching code backup', file=sys.stderr)
            run('docker', 'stop', '--time', '30', CONTAINER)
            write_files(current, incoming)
            run('docker', 'start', CONTAINER)
            php('purge_caches.php')
            php('maintenance.php', '--disable')
            raise
        tempstate = STATE / 'next.json'
        tempstate.write_text(json.dumps(manifest))
        tempstate.replace(statefile)
        print('Deployed:', manifest['commit'])


if __name__ == '__main__':
    main()
