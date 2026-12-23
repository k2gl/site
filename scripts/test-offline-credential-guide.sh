#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
test_dir=$(mktemp -d)
trap 'rm -rf "$test_dir"' EXIT

# Run the complete published PHP example with the API's locked development dependencies.
awk '
    /^```php$/ { blocks++; inside = 1; next }
    /^```$/ && inside { inside = 0; next }
    inside { print }
    END { if (blocks != 1 || inside) exit 1 }
' content/guides/offline-credential-verification.md > "$test_dir/example.php"
ln -s "$PWD/api/vendor" "$test_dir/vendor"
output=$(php "$test_dir/example.php")
printf '%s\n' "$output"
expected=$(printf '%s\n' 'Valid presentation accepted offline' 'Missing cached status rejected offline' 'Revoked credential rejected offline')
[[ "$output" == "$expected" ]]
