#!/usr/bin/env bash
set -euo pipefail

script=$(cd "$(dirname "$0")" && pwd)/deploy-vps.sh
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

mkdir "$work/bin"
export SSH_CALLS="$work/calls" SSH_STATUSES="$work/statuses"
cat > "$work/bin/ssh" <<'SSH'
#!/usr/bin/env bash
set -euo pipefail
printf '%s\n' "$*" >> "$SSH_CALLS"
cat >/dev/null
index=$(wc -l < "$SSH_CALLS")
status=$(sed -n "${index}p" "$SSH_STATUSES")
exit "${status:?missing test status}"
SSH
cat > "$work/bin/sleep" <<'SLEEP'
#!/usr/bin/env bash
exit 0
SLEEP
chmod +x "$work/bin/ssh" "$work/bin/sleep"
export PATH="$work/bin:$PATH"

check() {
    local expected_status=$1 expected_calls=$2
    shift 2

    printf '%s\n' "$@" > "$SSH_STATUSES"
    : > "$SSH_CALLS"

    local result=0
    "$script" example.test test-key || result=$?

    local calls
    calls=$(wc -l < "$SSH_CALLS")
    [[ $result == "$expected_status" && $calls == "$expected_calls" ]]
    grep -q -- 'ConnectTimeout=20' "$SSH_CALLS"
    grep -q -- 'ServerAliveInterval=15' "$SSH_CALLS"
}

check 0 1 0
check 0 2 255 0
check 1 1 1
check 255 3 255 255 255
printf 'VPS deploy retry checks passed.\n'
