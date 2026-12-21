#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
scratch=$(mktemp -d)
trap 'rm -rf "$scratch"' EXIT

if [[ -n ${GH_TOKEN:-} ]]; then
    export COMPOSER_AUTH
    COMPOSER_AUTH=$(php -r 'echo json_encode(["github-oauth" => ["github.com" => getenv("GH_TOKEN")]], JSON_THROW_ON_ERROR);')
fi
export COMPOSER_HOME="$scratch/composer-home"
export COMPOSER_CACHE_DIR="$scratch/composer-cache"

for guide in attest-your-package verify-provenance-at-install; do
    mkdir "$scratch/$guide"
    awk '
        /^```sh$/ { blocks++; inside = 1; next }
        /^```$/ && inside { inside = 0; next }
        inside { print }
        END { if (blocks != 1 || inside) exit 1 }
    ' "content/guides/$guide.md" > "$scratch/$guide/example.sh"
    (cd "$scratch/$guide" && bash -euo pipefail example.sh)
done
