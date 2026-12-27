#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

for f in \
  dist/index.html \
  dist/packages.html \
  dist/packages/sigstore-verify.html \
  dist/packages/composer-attest.html \
  dist/blog.html \
  dist/blog/verify-composer-provenance.html \
  dist/guides.html \
  dist/guides/pragmatic-franken.html \
  dist/guides/fluent-assertions-13.html \
  dist/identity.html \
  dist/supply-chain.html \
  dist/start.html \
  dist/compare.html \
  dist/packages/sigstore-verify.md \
  dist/packages/sigstore-verify.json \
  dist/llms.txt \
  dist/llms-full.txt \
  dist/sitemap-index.xml \
  dist/404.html \
  dist/robots.txt \
  dist/og.png \
  dist/.well-known/security.txt \
  dist/tools.html \
  dist/tools/dsse.html \
  dist/tools/sigstore-bundle.html \
  dist/tools/token-status-list.html \
  dist/tools/sd-jwt.html \
  dist/tools/composer-attestations.html \
  dist/tools/sshsig.html \
  dist/tools/sd-jwt-issue.html \
  dist/tools/provenance.html \
  dist/tools/pem-jwk.html
do
  test -s "$f" || { echo "MISSING: $f"; exit 1; }
done
grep -Fq 'https://github.com/k2gl/dsse/blob/main/docs/verifying-envelopes.md' dist/packages/dsse.html
grep -Fq 'https://github.com/k2gl/dsse/blob/main/docs/verifying-envelopes.md' dist/packages/dsse.md
grep -Fq 'id="usage"' dist/packages/dsse.html
grep -Fq 'href="/tools/token-status-list"' dist/packages/token-status-list.html
grep -Fq 'href="/tools/token-status-list"' dist/guides/check-credential-revocation.html
echo "all key routes present"
grep -Fq 'href="/guides/fluent-assertions-13"' dist/packages/phpunit-fluent-assertions.html
