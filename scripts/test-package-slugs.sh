#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
scratch=$(mktemp -d)
trap 'rm -rf "$scratch"' EXIT

mkdir -p "$scratch/scripts" "$scratch/src"
cp scripts/package-slugs.sh "$scratch/scripts/"
catalog="$scratch/src/content.config.ts"

cat > "$catalog" <<'CATALOG'
export const PACKAGES = [
  // 'ignored-comment'
  'dsse', 'signed-note', // 'ignored-tail'
];
CATALOG
slugs=$("$scratch/scripts/package-slugs.sh")
test "$slugs" = 'dsse signed-note '

printf 'export const PACKAGES = [\n  "unexpected-format",\n' > "$catalog"
if "$scratch/scripts/package-slugs.sh"; then
  echo 'Incomplete catalog must be rejected.' >&2
  exit 1
fi

printf 'export const PACKAGES = [\n];\n' > "$catalog"
if "$scratch/scripts/package-slugs.sh"; then
  echo 'An empty catalog must be rejected.' >&2
  exit 1
fi

echo 'Package catalog checks passed.'
