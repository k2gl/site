<?php

declare(strict_types=1);

namespace App;

use App\Http\HttpProblem;
use Composer\InstalledVersions;
use K2gl\Sigstore\TrustedRoot;
use K2gl\Tuf\Exception\DownloadException;
use K2gl\Tuf\Fetcher;
use K2gl\Tuf\Updater;
use DateTimeImmutable;
use RuntimeException;
use Throwable;

/** The verified Sigstore target and the TUF versions that authorized it move together. */
final class TrustedRootStore
{
    private const string METADATA = 'https://tuf-repo-cdn.sigstore.dev';
    private const string TARGETS = self::METADATA . '/targets';
    private const int TTL = 86_400;

    public function __construct(
        private readonly string $directory,
        private readonly Fetcher $fetcher,
        private readonly ?DateTimeImmutable $referenceTime = null,
    ) {}

    /** @return array{TrustedRoot, string} */
    public function load(): array
    {
        if (! is_dir($this->directory) && ! @mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw self::unavailable();
        }
        $lock = fopen($this->directory . '/refresh.lock', 'c');

        if ($lock === false) {
            throw self::unavailable();
        }

        try {
            // Read after locking so concurrent workers refresh from the latest committed versions.
            if (! flock($lock, LOCK_EX)) {
                throw self::unavailable();
            }

            return $this->resolve($this->directory . '/trusted-root.json');
        } catch (Throwable $error) {
            error_log('Sigstore root refresh failed: ' . $error->getMessage());

            throw self::unavailable();
        } finally {
            fclose($lock);
        }
    }

    /** @return array{TrustedRoot, string} */
    private function resolve(string $path): array
    {
        $now = $this->referenceTime ?? new DateTimeImmutable;
        clearstatcache(true, $path);
        $hasState = is_file($path);

        if ($hasState) {
            $entry = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

            if (! is_string($entry['state'] ?? null) || ! is_string($entry['root'] ?? null) || ! is_int($entry['until'] ?? null)) {
                throw new RuntimeException('Incomplete Sigstore trust state.');
            }
            $updater = Updater::fromTrustedState($entry['state'], self::METADATA, self::TARGETS, $this->fetcher, $now);

            if ($entry['until'] > $now->getTimestamp()) {
                return [TrustedRoot::fromJson($entry['root']), 'tuf-cached'];
            }
        } else {
            $anchor = InstalledVersions::getInstallPath('k2gl/sigstore-verify') . '/resources/sigstore-tuf-root.json';
            $updater = new Updater((string) file_get_contents($anchor), self::METADATA, self::TARGETS, $this->fetcher, $now);
        }

        try {
            $updater->refresh();
            $target = $updater->getTargetInfo('trusted_root.json') ?? throw new RuntimeException('Missing Sigstore root.');
            $bytes = $updater->downloadTarget($target);
        } catch (DownloadException $error) {
            if ($hasState) {
                throw $error;
            }

            // The bundled offline copy is available only during first use.
            $bundled = (string) file_get_contents(dirname(__DIR__) . '/resources/trusted_root.json');

            return [TrustedRoot::fromJson($bundled), 'bundled-fallback'];
        }

        $root = TrustedRoot::fromJson($bytes);
        $this->save($path, json_encode([
            'state' => $updater->getTrustedStateBytes(),
            'root' => $bytes,
            'until' => $now->getTimestamp() + self::TTL,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return [$root, 'tuf'];
    }

    private function save(string $path, string $bytes): void
    {
        $tmp = tempnam($this->directory, 'root-');

        if ($tmp === false) {
            throw self::unavailable();
        }

        try {
            if (file_put_contents($tmp, $bytes) !== \strlen($bytes) || ! rename($tmp, $path)) {
                throw self::unavailable();
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    private static function unavailable(): HttpProblem
    {
        return new HttpProblem(503, 'trusted_root_unavailable', 'The Sigstore trusted root could not be refreshed.');
    }
}
