# Moodle checks and Oracle deployment

The public repository accepts direct pushes from its authorized writers. No required
PR approval is introduced. Public readers cannot push; external PR checks receive no
Oracle secrets. Treat write access as production-code authority.

## Checks

`.github/workflows/moodle.yml` runs on pushes to `main` and `codex/**`, PRs to
`main`, and manual checks. It runs PHP/JavaScript/shell syntax checks, standalone
regressions, release safety tests, and an isolated Moodle/PostgreSQL test install.
Runtime tests cover team eligibility/activation, available-only mentor assignment,
room access controls, half-point grading and combined attendance saves.

The runtime test network is internal, with no published ports, SMTP credentials or
cron. Moodle explicitly disables mail and SMS. The fixed `w3t-ci` compose project is
disposable; its own fixture volumes are removed on exit. Never use that project name
for a real database. TypeScript reference applications are not deployed by this workflow.

## Production gate

Only a **push to main**, after both jobs pass, can deploy. `workflow_dispatch` runs
checks only. Production is additionally gated by repository variable
`ORACLE_DEPLOY_ENABLED=true` and environment `oracle-production`, restricted to the
`main` branch (no reviewers). Deployment jobs serialize and skip superseded commits.
Pin action versions to reviewed full commit SHAs.

Environment configuration:

- Variable `ORACLE_HOST`: the Oracle host address.
- Secret `ORACLE_DEPLOY_KEY`: dedicated `w3t-deploy` key, never the operator's key.
- Secret `ORACLE_KNOWN_HOSTS`: host key verified using existing trusted operator SSH.

## Receiver provisioning (operator only)

Install `oracle-receiver.py` and `release.py` root-owned under
`/usr/local/lib/web3talents`, executable receiver mode 0755, module 0644. The
`w3t-deploy` account must have no Docker group membership or general sudo. Its SSH
authorized key must use `restrict,command="sudo -n /usr/local/lib/web3talents/oracle-receiver.py"`.
Sudoers must permit only that exact command **with no arguments** (the `""`
argument specification), not a shell or Python interpreter. Keep authorized_keys
root-owned. Root-owned state/backups live in `/var/lib/web3talents-deploy` mode 0700.

Before enabling deployments, compare the live custom-code trees with the committed
release. Preserve intentional private runtime overrides in configuration, not Git.
After operator review and reconciliation, build `python3 moodle/ci/release.py release.tgz`
and run the receiver as root with `--bootstrap release.tgz`. Bootstrap refuses any
live/source mismatch and will not replace an existing baseline.

## What deployment changes

Only the tracked local plugin, theme and block code trees. No Moodle core,
configuration, database, files, course materials or credentials are included.
Releases have path/type/size and SHA-256 manifest validation. Live checksum drift
or any component `version.php` change blocks the deployment before writes.
Database/schema/capability upgrades require a separate reviewed maintenance procedure.

For code changes the receiver stores a private backup, enables maintenance, stops
the web container while copying, restarts, purges caches, disables maintenance, and
checks the anonymous login page. Failure attempts code rollback. It never runs cron,
an invitation sender, a migration or a production test fixture. Brief maintenance is
expected; this is not a zero-downtime deployment system.

## Recovery

Inspect the failed Action and receiver output through operator SSH. Do not reset the
baseline merely to silence a drift failure. Reconcile the exact files first. If an
interrupted deploy leaves maintenance enabled, confirm container health and code
consistency before using Moodle's `admin/cli/maintenance.php --disable`. Backups are
code only; they are not a substitute for the existing database/moodledata backups.
Changing a root-owned receiver requires a separate operator update; application
artifacts cannot replace it. Git writers can change PHP application code and should
therefore be trusted with application data, even though their SSH key has no shell.

The obsolete API/web Vercel configurations disable automatic Git deployments.
The separate marketing website is not affected.
