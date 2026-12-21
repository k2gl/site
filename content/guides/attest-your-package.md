---
title: "Attest your own Composer package"
description: "Add build-provenance attestations to your package's releases with one line, using composer-attest-action — so anyone can verify what they install."
order: 15
---

If you publish a Composer package, you can attest its provenance so consumers can
verify it. [`k2gl/composer-attest-action`](https://github.com/k2gl/composer-attest-action)
does the whole thing in one line.

## Add the workflow

Create `.github/workflows/attest.yml`, triggered on version tags:

```yaml
name: Attest
on:
  push:
    tags: ['[0-9]*.[0-9]*.[0-9]*']
permissions:
  id-token: write        # request the Sigstore signing certificate
  attestations: write    # record the attestation
  contents: write        # attach signed assets to the release
jobs:
  attest:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1
        with: { persist-credentials: false }
      - uses: k2gl/composer-attest-action@cb538b75f6b3fce137a7e606d3b0ac0896cea723 # v1.1.1
```

## Why it matters

The crucial detail: Composer installs the **dist zipball**
(`api.github.com/repos/{owner}/{repo}/zipball/{commit}`), not a release tarball.
The action attests **both**, so a verifier checking what Composer actually
downloaded finds a matching attestation — signed by your repository's own GitHub
Actions identity, recorded in Sigstore's public transparency log. No keys to manage.

Consumers then verify with [`k2gl/composer-attest`](/guides/verify-provenance-at-install).
See the [supply-chain overview](/supply-chain).

## Verify a real package dist

You can try the verification side on a published package before adopting the
Action. With curl, jq and an authenticated GitHub CLI, fetch the dist URL and
commit reference directly from Packagist for `k2gl/dsse` 1.4.0.

```sh
package=k2gl/dsse
version=1.4.0
metadata=$(curl -fsSL "https://repo.packagist.org/p2/$package.json")

dist_url=$(printf '%s' "$metadata" | jq -er --arg package "$package" --arg version "$version" \
  '.packages[$package][] | select(.version == $version) | .dist.url')
commit=$(printf '%s' "$metadata" | jq -er --arg package "$package" --arg version "$version" \
  '.packages[$package][] | select(.version == $version) | .dist.reference')

curl -fsSL "$dist_url" -o dsse.zip
gh attestation verify dsse.zip --repo "$package" \
  --source-ref "refs/tags/$version" --source-digest "$commit"
```

A successful command establishes that the downloaded bytes have an attestation
from the expected repository and release commit. CI runs this exact example
against the published dist. To require verification during installs, follow the
[Composer plugin guide](/guides/verify-provenance-at-install).
