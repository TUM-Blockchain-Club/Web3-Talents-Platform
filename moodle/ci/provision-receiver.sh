#!/usr/bin/env bash
# Operator-only first installation. Re-running refuses to replace an existing deploy account/key.
set -euo pipefail
[[ "$EUID" == 0 && "$#" == 1 ]] || { echo 'Usage: sudo bash provision-receiver.sh PUBLIC_KEY_FILE'; exit 1; }
source_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
key_file="$1"
ssh-keygen -lf "$key_file" >/dev/null
[[ "$(wc -l < "$key_file")" == 1 ]] || { echo 'Expected exactly one public key'; exit 1; }
[[ "$(cut -d' ' -f1 "$key_file")" == ssh-ed25519 ]] || { echo 'Expected ed25519 key'; exit 1; }
if id w3t-deploy >/dev/null 2>&1 || [[ -e /etc/sudoers.d/w3t-deploy ]]; then
  echo 'Deploy account already exists; review manually instead of replacing its access.'
  exit 1
fi
install -d -o root -g root -m 0755 /usr/local/lib/web3talents
install -o root -g root -m 0755 "$source_dir/oracle-receiver.py" /usr/local/lib/web3talents/oracle-receiver.py
install -o root -g root -m 0644 "$source_dir/release.py" /usr/local/lib/web3talents/release.py
install -d -o root -g root -m 0700 /var/lib/web3talents-deploy
useradd --system --home-dir /var/lib/w3t-deploy --shell /bin/bash w3t-deploy
install -d -o root -g root -m 0755 /var/lib/w3t-deploy /var/lib/w3t-deploy/.ssh
task_auth=$(mktemp)
task_sudo=$(mktemp)
trap 'rm -f "$task_auth" "$task_sudo"' EXIT
printf 'restrict,command="sudo -n /usr/local/lib/web3talents/oracle-receiver.py" %s\n' "$(< "$key_file")" > "$task_auth"
printf 'w3t-deploy ALL=(root) NOPASSWD: /usr/local/lib/web3talents/oracle-receiver.py ""\n' > "$task_sudo"
visudo -cf "$task_sudo"
install -o root -g root -m 0440 "$task_sudo" /etc/sudoers.d/w3t-deploy
install -o root -g root -m 0644 "$task_auth" /var/lib/w3t-deploy/.ssh/authorized_keys
echo 'Restricted account installed. Bootstrap the exact live code before enabling GitHub deployment.'
