#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

# Only repository files; never include Moodle core, .env, runtime data or live credentials.
while IFS= read -r -d '' task_file; do
  case "$task_file" in
    *.php) php -l "$task_file" >/dev/null ;;
    *.js|*.cjs) node --check "$task_file" ;;
    *.sh) bash -n "$task_file" ;;
  esac
done < <(git ls-files -z -- moodle)

for test in applicant-mail-pause applicant-overview applicant-pagination course-index dashboard-course demo-accounts festive follow-up image-alt invitation-email student-notices review-decisions review-navigation tally-webhook weekly-status; do
  php "moodle/tooling/validate-${test}.php"
done
node moodle/tooling/validate-room-moves-js.cjs
python3 -m unittest discover -s moodle/ci -p 'test_*.py' -v
git diff --check
