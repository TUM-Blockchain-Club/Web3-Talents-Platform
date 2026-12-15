#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
if [[ -f moodle/.env ]] || { [[ -f moodle/src/config.php ]] && ! cmp -s moodle/ci/config.php moodle/src/config.php; }; then
  echo 'Refusing to use a checkout containing runtime configuration. Use a disposable clean checkout.'
  exit 1
fi
# Prepare mount targets before mounting Moodle core read-only.
cp moodle/ci/config.php moodle/src/config.php
mkdir -p moodle/src/public/local/web3talents moodle/src/public/theme/web3talents moodle/src/public/blocks/web3talents
# Fixed disposable project name; this never addresses the production compose project.
dc=(docker compose -p w3t-ci -f moodle/docker-compose.ci.yml)
trap '"${dc[@]}" down --volumes' EXIT
"${dc[@]}" up -d --build
"${dc[@]}" exec -T web php admin/cli/install_database.php --agree-license --adminuser=ciadmin \
  --adminpass='Synthetic-CI-Only!42' --adminemail=ci@example.invalid \
  --fullname='Isolated regression fixtures' --shortname=CI
"${dc[@]}" exec -T web php /opt/web3talents/ci/bootstrap.php
for mode in dashboard add-participant participants buddy-groups topics rooms applicants progress follow-up zoom-host course settings; do
  "${dc[@]}" exec -T web php admin/cli/purge_caches.php
  "${dc[@]}" exec -T web php /opt/web3talents/tooling/validate-admin-navigation.php "--$mode"
done
"${dc[@]}" exec -T -e W3T_ZOOM_TEST=1 web php /opt/web3talents/tooling/validate-zoom-host.php
for test in topic-poll team-drafts generated-room-mentors mentor-session-selection room-exports speaker-ratings; do
  "${dc[@]}" exec -T web php admin/cli/purge_caches.php
  "${dc[@]}" exec -T web php "/opt/web3talents/tooling/validate-${test}.php"
done
for mode in mentor admin student; do
  "${dc[@]}" exec -T web php admin/cli/purge_caches.php
  "${dc[@]}" exec -T web php /opt/web3talents/tooling/validate-mentor-room-overview.php "--$mode"
done
for mode in mentor admin lecture; do
  "${dc[@]}" exec -T web php admin/cli/purge_caches.php
  args=(--grading)
  if [[ "$mode" != mentor ]]; then args+=("--$mode"); fi
  "${dc[@]}" exec -T web php /opt/web3talents/tooling/validate-mentor-grading-runtime.php "${args[@]}"
done
