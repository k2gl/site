---
title: "A TUF client for PHP?"
description: "Yes — k2gl/tuf is a pure-PHP client for The Update Framework: resolve and verify TUF metadata, no external tooling."
---

**Yes.** [`k2gl/tuf`](/packages/tuf) is a pure-PHP client for
[The Update Framework (TUF)](https://theupdateframework.io) — it resolves and
verifies the metadata chain (root, targets, snapshot, timestamp) so you can trust
what a repository claims to distribute.

## Common use

If you're verifying Sigstore signatures, you may not need TUF directly —
[`k2gl/sigstore-verify`](/packages/sigstore-verify) uses it under the hood to fetch
Sigstore's trusted root. Reach for `k2gl/tuf` on its own when you:

- consume a TUF-secured repository and need to verify its metadata, or
- build a client that distributes signed artifacts with TUF's freshness and
  key-rotation guarantees.

## Install

```bash
composer require 'k2gl/tuf:^1.3'
```

## Keep version history across restarts

After the first successful refresh, save `$updater->getTrustedStateBytes()` in
protected storage for that repository. The saved state includes the root,
timestamp and snapshot. A client that starts from `root.json` alone has no record
of the versions it accepted on a previous run.

On the next run, restore the client before resolving a target.

```php
use K2gl\Tuf\Updater;

$updater = Updater::fromTrustedState($savedState, $metadataUrl, $targetsUrl, $fetcher);
$updater->refresh();
$stateToSave = $updater->getTrustedStateBytes();
```

Replace the saved state atomically after a successful refresh. Keep the last
good file if the refresh fails. If the file is missing or damaged after setup,
recover it from protected storage before resuming updates.

See the [migration guide](https://github.com/k2gl/tuf/blob/1.3.0/README.md#preserving-rollback-protection-across-restarts)
and the [supply-chain overview](/supply-chain).
