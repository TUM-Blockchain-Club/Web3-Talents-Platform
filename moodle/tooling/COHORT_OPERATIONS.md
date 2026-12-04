# Cohort operations and private configuration

The December 2026 reminder scripts are historical, explicitly invoked operations,
not deployment hooks or scheduled jobs. Their original date, count, manifest,
code-hash and explicit-send guards remain in place. Do not rerun them as part of a
deployment. Recipient manifests and backups belong under Moodle's private data
directory, never in Git.

Private batch inputs have been externalised before committing:

- `W3T_APPROVED_USER_IDS_JSON`: reviewed JSON array of 22 positive integer IDs for
  the pending-account reminder.
- `W3T_EXCLUDED_EMAILS_JSON`: nonempty JSON array of privately reviewed email
  exclusions for either reminder. Missing configuration fails closed.
- `W3T_APPROVED_ZOOM_URL_SHA256`: SHA-256 of the approved full meeting URL for the
  activated-participant reminder. The URL itself is read from the Moodle activity;
  its meeting passcode must not be copied into source control.

Buddy teams exclude mentors, admins, suspended accounts, users without completed
setup, and users marked with the `web3talents_internal_test` preference. Any extra
deployment-specific email exclusions must be supplied through the private Moodle
`config.php` setting `$CFG->web3talents_excluded_participant_emails` (an array).
When deploying this version over the original implementation, migrate the former
hard-coded exclusions into that setting before replacing the team service.

These source-control cleanups do not change production configuration or resend
past emails. Existing private send journals remain authoritative.
