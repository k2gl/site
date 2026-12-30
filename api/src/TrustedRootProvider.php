<?php

declare(strict_types=1);

namespace App;

use K2gl\Sigstore\TrustedRoot;
use K2gl\Tuf\HttpFetcher;

/**
 * Resolve the pinned root or use the public-good repository's persistent TUF state.
 */
final class TrustedRootProvider
{
    private static ?TrustedRoot $memo = null;

    private static string $source = 'unset';

    public static function get(): TrustedRoot
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        $pinned = getenv('TRUSTED_ROOT_PATH');

        if (is_string($pinned) && $pinned !== '') {
            self::$source = 'pinned';

            return self::$memo = TrustedRoot::fromJson((string) file_get_contents($pinned));
        }

        $store = new TrustedRootStore(sys_get_temp_dir() . '/k2gl-api/sigstore', new HttpFetcher);
        [$root, self::$source] = $store->load();

        return self::$memo = $root;
    }

    public static function source(): string
    {
        return self::$source;
    }

    /** Test hook: forget the memo so the next get() re-resolves. */
    public static function reset(): void
    {
        self::$memo = null;
        self::$source = 'unset';
    }
}
