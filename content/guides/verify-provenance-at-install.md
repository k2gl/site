---
title: "Verify build provenance at composer install"
description: "Add the composer-attest plugin so Composer checks each dependency's GitHub build-provenance attestation as it downloads it."
order: 10
---

[`k2gl/composer-attest`](/packages/composer-attest) verifies GitHub
build-provenance attestations for packages **as Composer downloads them**, including
archives loaded from its cache. It also provides a command to verify the
published dist archives of installed dependencies.

## Install

```bash
composer require --dev k2gl/composer-attest:^1.4
```

Composer will ask to trust the plugin the first time (it runs during install).
With `--dev`, run the verification in CI before deploying a production install
that omits development dependencies.

## Configure

Set the policy in your root `composer.json`:

```json
{
  "extra": {
    "k2gl-attest": {
      "mode": "enforce",
      "require-attestation-for": ["k2gl/enum"]
    }
  }
}
```

- `mode`: `warn` (report only), `enforce` (fail the install on a bad attestation),
  or `off`. Missing required attestations and verification errors also fail
  under `enforce`.
- `require-attestation-for`: require attestations for exact, lowercase package
  names. The example requires provenance for `k2gl/enum`. Missing attestations
  are allowed for other packages, while invalid attestations still fail.
- `require-attestation`: set to `true` to require attestations for every
  verifiable GitHub dist. Defaults to `false`.

## Try a mixed set of dependencies

Run this example in an empty directory with PHP 8.4 or newer and Composer.
Configure GitHub authentication in Composer if needed to avoid API rate limits.
The first dependency publishes attestations; the second uses an older release
without an attestation.

```sh
composer init --name=example/provenance --no-interaction
composer config allow-plugins.k2gl/composer-attest true
composer require --dev 'k2gl/composer-attest:^1.4' --no-interaction --prefer-dist
composer config extra.k2gl-attest.mode enforce
composer config --json extra.k2gl-attest.require-attestation-for '["k2gl/enum"]'
composer require 'k2gl/enum:2.4.1' 'psr/log:3.0.2' --no-interaction --prefer-dist
composer attest
```

Both commands succeed. You can then add `psr/log` to the required list to see
`composer attest` fail on the missing attestation. CI runs the example above
against the published packages.

## What you'll see

```
  ✓ attestation verified for k2gl/enum
  · no attestation for psr/log
```

Under `enforce`, a failed verification stops the install. A selected package
without a verifiable dist or installed from source also fails.

## Verify after installation

The plugin may be activated after some dependencies have been downloaded on a
fresh install. It does not recheck already installed packages during an ordinary
install. Run `composer attest` after installing or updating dependencies as part
of your CI gate. The command re-fetches published archives and applies the same
policy. It cannot detect changes to extracted files in `vendor/`.

Keep plugins and package events enabled, and prefer dist archives. The
`--no-plugins` option disables the plugin and `--no-scripts` disables the
package-event check for source installs.

## How it works

On each package download the plugin hashes the dist, asks GitHub for an attestation
bound to that digest, and verifies the Sigstore bundle with
[`k2gl/sigstore-verify`](/packages/sigstore-verify) — checking the certificate
chain, transparency-log inclusion, and that the signing identity is a GitHub
Actions workflow of the package's own repository.

To attest your **own** Composer packages, see
[Attest your own Composer package](/guides/attest-your-package) and the
[supply-chain overview](/supply-chain).
