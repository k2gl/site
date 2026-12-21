#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
test_dir=$(mktemp -d)
trap 'rm -rf "$test_dir"' EXIT

# The guide contains one complete PHP test file. Run the published example itself.
awk '
    /^```php$/ { blocks++; inside = 1; next }
    /^```$/ && inside { inside = 0; next }
    inside { print }
    END { if (blocks != 1 || inside) exit 1 }
' content/guides/fluent-assertions-13.md > "$test_dir/FluentAssertionsGuideTest.php"

php api/vendor/bin/phpunit --no-configuration --bootstrap api/vendor/autoload.php \
    --fail-on-empty-test-suite --fail-on-warning --fail-on-risky \
    "$test_dir/FluentAssertionsGuideTest.php"
