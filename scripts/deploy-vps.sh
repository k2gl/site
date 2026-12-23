#!/usr/bin/env bash
set -euo pipefail

host=${1:?VPS host required}
key=${2:?SSH key path required}

for attempt in 1 2 3; do
    if ssh -i "$key" -o BatchMode=yes -o StrictHostKeyChecking=accept-new \
        -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=3 \
        "root@$host" 'bash -s' <<'REMOTE'
set -euo pipefail

cd /opt/k2gl

# Serialize remote changes even if a previous SSH session lost its connection.
exec 9>.site-deploy.lock
flock -w 120 9
docker compose pull
docker compose up -d --remove-orphans
sleep 5
docker compose ps
REMOTE
    then
        exit 0
    else
        status=$?
    fi

    # OpenSSH reports transport errors as 255. A failed remote command
    # should surface immediately with its original status.
    if [[ $status != 255 || $attempt == 3 ]]; then
        exit "$status"
    fi

    printf 'SSH transport failed (attempt %d of 3); retrying.\n' "$attempt" >&2
    sleep "$((attempt * 5))"
done
