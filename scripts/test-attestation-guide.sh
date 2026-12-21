#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
scratch=$(mktemp -d)
trap 'rm -rf "$scratch"' EXIT

awk '
    /^```sh$/ { blocks++; inside = 1; next }
    /^```$/ && inside { inside = 0; next }
    inside { print }
    END { if (blocks != 1 || inside) exit 1 }
' content/guides/attest-your-package.md > "$scratch/example.sh"

cd "$scratch"
bash -euo pipefail example.sh
