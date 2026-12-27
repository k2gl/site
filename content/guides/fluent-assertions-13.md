---
title: "Testing APIs and collections with Fluent Assertions 13"
description: "Write PHPUnit 13 assertions for JSON contracts, timestamps and collections, with examples that run against the published package in CI."
order: 65
---

[Fluent Assertions](/packages/phpunit-fluent-assertions) gives PHPUnit tests a
consistent shape: start with the actual value using `fact()`, then chain the
assertions that describe it. Version 13 requires PHP 8.4.1 or later and PHPUnit 13.

Install it in your test dependencies.

```sh
composer require --dev phpunit/phpunit:^13.0 k2gl/phpunit-fluent-assertions:^13.1
```

## A complete example

Save the following file as `tests/FluentAssertionsGuideTest.php`. These examples
are executed as part of this site's CI using the published Fluent Assertions
package.

```php
<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

use function K2gl\PHPUnitFluentAssertions\fact;

final class FluentAssertionsGuideTest extends TestCase
{
    public function testJsonContract(): void
    {
        $json = '{"status":"ready","count":2,"details":{}}';

        fact($json)
            ->matchesJson(['details' => (object) [], 'count' => 2.0, 'status' => 'ready'])
            ->notMatchesJson(['details' => [], 'count' => '2', 'status' => 'ready']);

        fact('{"items":[1,2]}')->notMatchesJson('{"items":[2,1]}');
    }

    public function testPartialResponse(): void
    {
        $json = '{"status":"ready","meta":{"request/id":"abc"},"items":[2,1,2]}';

        fact($json)
            ->containsJson(['status' => 'ready', 'items' => [2, 2]])
            ->jsonPointer('/meta/request~1id', 'abc');
    }

    public function testTimestamps(): void
    {
        $createdAt = new DateTimeImmutable('2026-12-20T13:00:00+01:00');

        fact($createdAt)
            ->isAtSameInstantAs('2026-12-20T12:00:00Z')
            ->isBetween('2026-12-20T12:00:00Z', '2026-12-20T12:01:00Z');

        $observedAt = new DateTimeImmutable('2026-12-20T12:00:00.125Z');

        fact($observedAt)->isWithinSecondsOf('2026-12-20T12:00:00Z', seconds: 0.125);
    }

    public function testCollections(): void
    {
        $rows = [['id' => 2], ['id' => 1], ['id' => 2]];

        fact($rows)->mapsTo([2, 1, 2], by: fn (array $row) => $row['id']);

        fact([2, 1, 2])->containsExactlyInAnyOrder([1, 2, 2]);

        fact([['id' => 42]])
            ->hasSingleItem(inspect: fn (array $row) => fact($row['id'])->is(42));
    }

    public function testCollectionDiagnostics(): void
    {
        $permissions = ['read', 'read'];
        fact(fn () => fact($permissions)->containsExactlyInAnyOrder(['read', 'write']))
            ->throws(AssertionFailedError::class, "Missing 'write' at expected key 1. Unexpected 'read' at actual key 1.");

        $response = ['profile' => ['id' => '42'], 'trace' => 'example'];
        fact(fn () => fact($response)->arrayContainsAssociativeArray(['profile' => ['id' => 42]]))
            ->throws(AssertionFailedError::class, "Failed at ['profile']['id']. Expected 42, got '42'.");
    }
}
```

Run the example from your project.

```sh
vendor/bin/phpunit tests/FluentAssertionsGuideTest.php
```

## Choose the comparison that expresses the contract

- Use `matchesJson()` for an entire JSON document. Object member order is
  immaterial, array order matters, and JSON types are distinguished. Numbers
  compare by value, so `2` and `2.0` match. JSON strings such as `"2"` differ.
- Use `containsJson()` when a response includes fields that vary between
  requests. Object properties are matched by key, while expected array
  elements are matched by membership with duplicate counts respected.
- Use `jsonPointer()` to select a single JSON value using RFC 6901 syntax.
  Escape a slash within a property name as `~1` and a tilde as `~0`.
- Use `isAtSameInstantAs()` when the same moment can be expressed in different
  time zones, and `isWithinSecondsOf()` for a bounded time difference.
  `isBetween()` includes both endpoints.
- Use `mapsTo()` when the selected fields and their iteration order matter.
  `containsExactlyInAnyOrder()` requires strict equality and the exact number
  of occurrences of each value. `hasSingleItem()` checks cardinality with
  an optional callback for further assertions.

## Reading a collection failure

Version 13.1 shows which occurrence is missing and which one is unexpected
in an unordered comparison. In the example above, the first `read` matches.
The second `read` occupies the slot where a distinct `write` was expected.

For a nested array subset, the message points to `['profile']['id']` and
shows the expected integer and the actual string. Unrelated response fields
stay out of the message. If `mapsTo()` fails on an associative array, the
source key accompanies the mapped index so you can find the original row.

## Upgrading from version 12

Review JSON expectations that previously relied on PHP's loose comparisons.
An empty JSON object is represented by `(object) []` or the JSON string
`'{}'`. An empty PHP array represents a JSON array. Use the JSON subset
assertions if only part of the response belongs to your contract.

Projects using older PHP or PHPUnit releases can stay on version 12.

See the [version 13 migration guide](https://github.com/k2gl/phpunit-fluent-assertions/blob/13.0.0/docs/migrating-to-13.md)
and the [full assertion reference](/packages/phpunit-fluent-assertions).
