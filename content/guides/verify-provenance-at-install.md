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
composer require --dev k2gl/composer-attest:^1.5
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
      "require-release-provenance-for": {
        "k2gl/enum": "k2gl/enum/.github/workflows/attest.yml"
      }
    }
  }
}
```

- `mode`: `warn` (report only), `enforce` (fail the install on a bad attestation),
  or `off`. Missing required attestations and verification errors also fail
  under `enforce`.
- `require-release-provenance-for` requires an attestation from the named
  repository and workflow, with a certificate-backed source commit matching
  Composer's reference. The example pins the release workflow of `k2gl/enum`.
- `require-attestation-for` requires provenance for exact, lowercase package
  names when you do not need the additional workflow and source commit policy.
  Other packages may have no provenance attestation.
- `require-attestation`: set to `true` to require attestations for every
  verifiable GitHub dist. Defaults to `false`.

The plugin works alongside Composer's
[native dependency policies](https://getcomposer.org/doc/06-config.md#policy)
and [Composer License Gate](/packages/composer-license-gate). They check
advisories, provenance and declared licenses at their respective stages.

## Try a mixed set of dependencies

Run this example in an empty directory with PHP 8.4 or newer and Composer.
Configure GitHub authentication in Composer if needed to avoid API rate limits.
The first dependency publishes attestations; the second uses an older release
without an attestation.

```sh
composer init --name=example/provenance --no-interaction
composer config allow-plugins.k2gl/composer-attest true
composer require --dev 'k2gl/composer-attest:^1.5' --no-interaction --prefer-dist
composer config extra.k2gl-attest.mode enforce
composer config --json extra.k2gl-attest.require-release-provenance-for '{"k2gl/enum":"k2gl/enum/.github/workflows/attest.yml"}'
composer require 'k2gl/enum:2.4.1' 'psr/log:3.0.2' --no-interaction --prefer-dist
composer attest
```

Both commands succeed. Change the configured workflow to a different workflow
in the repository to see `composer attest` reject the otherwise valid signature.
Add `psr/log` to `require-attestation-for` to require provenance for that package
as well. CI runs this example against the published packages.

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
Actions workflow of the package's own repository. The verified in-toto
statement must carry a SLSA build-provenance predicate for the artifact.
With the release policy enabled, the verifier also checks the source repository
and immutable commit recorded in the signing certificate.

To attest your **own** Composer packages, see
[Attest your own Composer package](/guides/attest-your-package) and the
[supply-chain overview](/supply-chain).
