# Web3 Talents Moodle Development

This folder contains the local Moodle 5.2.5 development environment for the Web3 Talents Moodle migration.

Production uses the HTTPS overlay and additional hardening. See [production security operations](SECURITY-OPERATIONS.md) before deploying or enabling scheduled jobs.

## Requirements

- Docker
- Docker Compose
- `curl`
- `tar`

## First-Time Setup

From the repository root:

```bash
cp moodle/.env.example moodle/.env
bash moodle/tooling/fetch-moodle.sh
docker compose --project-directory moodle build
bash moodle/tooling/install-moodle.sh
```

Open Moodle:

```text
http://localhost:8080
```

Open local email inbox:

```text
http://localhost:8025
```

Default local admin credentials come from `moodle/.env`.

## Local Test Accounts

The first-time install creates the Moodle admin account from `moodle/.env`:

| Role | Username | Default password |
| --- | --- | --- |
| Site admin | `admin` | `Admin123!` |

Phase 2 creates the main smoke-test users:

| Role | Username | Default password |
| --- | --- | --- |
| Student | `w3t.student1` | `ChangeMe123!` |
| Student | `w3t.student2` | `ChangeMe123!` |
| Mentor / editing teacher | `w3t.mentor1` | `ChangeMe123!` |
| Program admin / manager | `w3t.programadmin` | `ChangeMe123!` |

The student, mentor, and program-admin password is read from
`WEB3T_PHASE2_TEST_PASSWORD` in `moodle/.env`, falling back to `ChangeMe123!`.

## Teams and topic rounds

On the admin dashboard, **Create teams** is a separate card below the weekly steps. The first numbered weekly step is **Create topic round**.

1. **Create teams** when the cohort starts or teammates change. Generate and review a draft or enter teams manually. Activating a team set makes it available for future topic rounds.
2. **Create topic round** for each topic, reusing the active teams. Select a course topic and click **Preview topic round**. Moodle fills in the topic round name from the parent section and the four choices from its named subtopics in course order. Review or edit the fields, team limit and voting duration, then click **Open topic round** to start voting.

If a topic is missing from the list, check that its section and all four subsections are visible and named. Placeholder labels such as “Subtopic 1” are skipped. Manual topic round entry is also available. Editing the topic round leaves the original course materials unchanged.

Pages show dates as “2 December 2026” and times as “2 December 2026, 18:00” (`classes/local/display_date.php`), the same day-month-year order as the public site.

## Dashboard notices for participants

The Web3 Talents block on the dashboard shows short notices to enrolled participants above the shortcuts (`classes/local/student_notices.php`):

- **Topic selection is open** while a topic round is open and the participant is in a team, with the closing time and a link to choose (or change) the team's topic. It appears as soon as an admin opens the round; there is no separate email.
- **Next session** when a session starts within the next 7 days.
- **Rate the lecture** for the latest lecture the participant has not rated yet, while the 14-day rating window is open.
- **Absence rule**, off by default. Turn it on under Web3 Talents → Settings → “Show the absence rule on the dashboard” once the rule has been announced.

The notices are read-only and send no messages. If they fail to load, only the notices are hidden and the shortcuts still show.

On the course page the section that holds "Choose weekly topic" (Topic Selection) starts expanded, like the general section and the current topic, so participants do not have to open it to find the link.

## Demo accounts

To show the platform as a student, use a shared demo account and list its email under Web3 Talents → Settings → “Demo accounts” (one per line). The account keeps its student role and sees the student pages, but it is left out of attendance and Zoom matching, absence flags, participant progress, speaker rating results, team drafts, setup counts and the weekly checklist (`classes/local/demo_accounts.php`). Records it already has stay in the database and are only hidden from these views; removing the email brings the account back. The setting is empty by default.

## Daily Development

Start services:

```bash
docker compose --project-directory moodle up -d
```

Stop services:

```bash
docker compose --project-directory moodle down
```

Run Moodle cron:

```bash
docker compose --project-directory moodle exec web php admin/cli/cron.php
```

Run environment checks:

```bash
bash moodle/tooling/doctor.sh
```

Apply plugin and theme database upgrades after pulling a commit that bumps any
`version.php`. Skipping this makes Moodle redirect admins to the upgrade screen,
which in turn makes several validation scripts fail for unrelated-looking
reasons:

```bash
docker compose --project-directory moodle exec -T -w /var/www/html web php admin/cli/upgrade.php --non-interactive
```

Purge caches after editing theme SCSS or Mustache templates. The first page load
after a purge can still serve stale CSS, so reload once more before judging the
result:

```bash
docker compose --project-directory moodle exec -T -w /var/www/html web php admin/cli/purge_caches.php
```

Apply the Phase 2 base configuration:

```bash
bash moodle/tooling/configure-phase2.sh
```

Validate the Phase 2 base configuration:

```bash
bash moodle/tooling/validate-phase2.sh
```

Phase 2 creates local smoke-test users for role validation. Their password is read from
`WEB3T_PHASE2_TEST_PASSWORD` in `moodle/.env`, falling back to `ChangeMe123!`.

Apply the Phase 3 theme and public overview configuration:

```bash
bash moodle/tooling/configure-phase3.sh
```

Validate the Phase 3 public overview page:

```bash
bash moodle/tooling/validate-phase3.sh
```

## Source And Data

Ignored local artifacts:

- `moodle/src/`: downloaded Moodle source (currently pinned to 5.2.5).
- `moodle/moodledata/`: Moodle file data.
- `moodle/dbdata/`: PostgreSQL data.

Versioned development code should live in:

- `moodle/plugins/local_web3talents/`
- `moodle/blocks/web3talents/`
- `moodle/themes/web3talents/`
- `moodle/tooling/`

## Plugin And Theme Mounts

The compose stack mounts:

```text
moodle/plugins/local_web3talents -> /var/www/html/public/local/web3talents
moodle/themes/web3talents -> /var/www/html/public/theme/web3talents
```

This keeps custom code in git while keeping Moodle core source out of git.

Apply the Phase 4 local plugin scaffold:

```bash
bash moodle/tooling/configure-phase4.sh
```

Validate the Phase 4 local plugin scaffold:

```bash
bash moodle/tooling/validate-phase4.sh
```

Apply the Phase 5 accepted-applicant workflow:

```bash
bash moodle/tooling/configure-phase5.sh
```

Validate the Phase 5 accepted-applicant workflow:

```bash
bash moodle/tooling/validate-phase5.sh
```

Apply the Phase 6 first-login agreement workflow:

```bash
bash moodle/tooling/configure-phase6.sh
```

Validate the Phase 6 first-login agreement workflow:

```bash
bash moodle/tooling/validate-phase6.sh
```

Apply the Phase 7 course materials and communication setup:

```bash
bash moodle/tooling/configure-phase7.sh
```

Validate the Phase 7 course materials and communication setup:

```bash
bash moodle/tooling/validate-phase7.sh
```

Apply the Phase 8 Moodle groups and Choice source-data setup:

```bash
bash moodle/tooling/configure-phase8.sh
```

Validate the Phase 8 Moodle groups and Choice source-data setup:

```bash
bash moodle/tooling/validate-phase8.sh
```

Apply the Phase 8B weekly group-slot topic-selection setup:

```bash
bash moodle/tooling/configure-phase8b.sh
```

Validate the Phase 8B weekly group-slot topic-selection setup:

```bash
bash moodle/tooling/validate-phase8b.sh
```

Apply the Phase 9 hidden room-generation setup:

```bash
bash moodle/tooling/configure-phase9.sh
```

Validate the Phase 9 hidden room-generation setup:

```bash
bash moodle/tooling/validate-phase9.sh
```

Apply the Phase 10 Zoom CSV export setup:

```bash
bash moodle/tooling/configure-phase10.sh
```

Validate the Phase 10 Zoom CSV export:

```bash
bash moodle/tooling/validate-phase10.sh
```

Apply the Phase 11 retention cleanup and operations-readiness setup:

```bash
bash moodle/tooling/configure-phase11.sh
```

Validate the Phase 11 cleanup, permission guards, and operations plan:

```bash
bash moodle/tooling/validate-phase11.sh
```

Apply the P1 attendance, participation, mentor availability, and mentor grading setup:

```bash
bash moodle/tooling/configure-p1.sh
```

Validate the P1 attendance, participation, mentor availability, and mentor grading workflow:

```bash
bash moodle/tooling/validate-p1.sh
```
