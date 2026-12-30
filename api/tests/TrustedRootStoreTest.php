<?php

declare(strict_types=1);

namespace App\Tests;

use App\Http\HttpProblem;
use App\Tests\Support\ApiTestCase;
use App\TrustedRootStore;
use K2gl\Tuf\Exception\DownloadException;
use K2gl\Tuf\Fetcher;
use PHPUnit\Framework\Attributes\CoversClass;
use DateTimeImmutable;

use function K2gl\PHPUnitFluentAssertions\fact;

#[CoversClass(TrustedRootStore::class)]
final class TrustedRootStoreTest extends ApiTestCase
{
    private string $directory;
    private Fetcher $offline;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/sigstore-test-' . bin2hex(random_bytes(8));
        $this->offline = new class implements Fetcher {
            public function fetch(string $url, int $maxLength): string
            {
                throw new DownloadException('Offline');
            }
        };
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->directory);
    }

    public function testRestartsKeepTheVerifiedStateWhenRefreshFails(): void
    {
        $time = new DateTimeImmutable('2026-06-01T00:00:00Z');
        $store = new TrustedRootStore($this->directory, $this->snapshot(), $time);
        [$root, $source] = $store->load();
        fact($source)->is('tuf');
        $path = $this->directory . '/trusted-root.json';
        $before = file_get_contents($path);
        fact($before)->isString();

        $restart = new TrustedRootStore($this->directory, $this->offline, $time->modify('+1 hour'));
        [$cached, $source] = $restart->load();
        fact($source)->is('tuf-cached');
        fact($cached)->equals($root);

        $stale = new TrustedRootStore($this->directory, $this->offline, $time->modify('+1 day'));
        fact(static fn () => $stale->load())->throws(HttpProblem::class);
        fact(file_get_contents($path))->is($before);

        $retry = new TrustedRootStore($this->directory, $this->snapshot(), $time->modify('+1 day'));
        fact($retry->load()[1])->is('tuf');
    }

    public function testOfflineBootstrapDoesNotCreateUpdateHistory(): void
    {
        $store = new TrustedRootStore($this->directory, $this->offline);
        fact($store->load()[1])->is('bundled-fallback');
        fact(is_file($this->directory . '/trusted-root.json'))->false();
    }

    public function testUnreadableHistoryRequiresRecovery(): void
    {
        mkdir($this->directory, 0700);
        $path = $this->directory . '/trusted-root.json';
        file_put_contents($path, '{}');
        $store = new TrustedRootStore($this->directory, $this->snapshot(), new DateTimeImmutable('2026-06-01'));

        fact(static fn () => $store->load())->throws(HttpProblem::class);
        fact(file_get_contents($path))->is('{}');
    }

    private function snapshot(): Fetcher
    {
        return new class implements Fetcher {
            public function fetch(string $url, int $maxLength): string
            {
                $name = basename($url);
                $file = match ($name) {
                    'timestamp.json', '165.snapshot.json', '14.targets.json' => __DIR__ . '/fixtures/tuf/' . $name,
                    hash('sha256', (string) file_get_contents(__DIR__ . '/../resources/trusted_root.json')) . '.trusted_root.json'
                        => __DIR__ . '/../resources/trusted_root.json',
                    default => throw new DownloadException('Missing test metadata.'),
                };

                return (string) file_get_contents($file);
            }
        };
    }
}
