---
title: "Check whether a credential was revoked"
description: "Resolve the status claim of an SD-JWT VC against a Token Status List in PHP — and publish one for the credentials you issue."
order: 42
---

A credential that verifies can still have been revoked. SD-JWT VC leaves the
*how* to a separate mechanism, the **Token Status List**: the issuer publishes
one signed, compressed bit array for many credentials, each credential carries
an index into it, and a relying party fetches the list once and reads a couple
of bits. [`k2gl/token-status-list`](/packages/token-status-list) implements both
ends.

Try the [Token Status List inspector](/tools/token-status-list) with a signed
sample. Check indices 0, 1 and 2 to compare valid, revoked and suspended entries.

## Install

```bash
composer require k2gl/sd-jwt-vc:^3.2 k2gl/token-status-list:^2.1
```

## Relying party: enforce status during verification

Set up the trusted credential issuer and its authorized status list provider.
With SD-JWT VC 3.1, the status policy runs after the presentation has passed
signature, key binding and other credential checks.

```php
use K2gl\Dsse\PublicKey;
use K2gl\SdJwt\KeyBinding;
use K2gl\SdJwtVc\SdJwtVcVerifier;
use K2gl\SdJwtVc\StaticIssuerKeys;
use K2gl\SdJwtVc\StatusListPolicy;
use K2gl\TokenStatusList\StatusListResolver;
use K2gl\TokenStatusList\StatusListTokenVerifier;

$issuer = 'https://issuer.example.com';
$issuerKeys = (new StaticIssuerKeys)
    ->add($issuer, PublicKey::fromJwk($issuerJwk));

$resolver = new StatusListResolver(
    httpClient: $psr18Client,
    requestFactory: $psr17RequestFactory,
    key: PublicKey::fromJwk($statusIssuerJwk),
    allowedUris: ['https://example.com/statuslists/1'],
    verifier: new StatusListTokenVerifier(maxAgeSeconds: 86400),
    cache: $psr16Cache,
);

$verifier = new SdJwtVcVerifier(
    statusPolicy: new StatusListPolicy([$issuer => $resolver]),
);

$credential = $verifier->verifyPresentation(
    $presentation,
    $issuerKeys,
    KeyBinding::required(audience: 'https://you.example', nonce: $nonce),
);
```

The verifier returns a credential only when the required status is VALID.
A revoked or suspended credential, missing status, unknown list, or failed
lookup raises `CredentialStatusRejected`. Configure the status issuer key and
list URLs from local trust policy. Include approved redirect destinations, and
configure the HTTP client to verify TLS, disable automatic redirects, and
enforce download limits and timeouts. Select a maximum list age appropriate
to the issuer's publication interval.

For an application that handles status separately, call
`$resolver->check(StatusReference::fromClaim($credential->status()))` once
a status claim is present, then enforce the expected status. The resolver
checks the signature, subject, time claims and index. Cached copies must
still pass cryptographic verification and the original fetch-time TTL check.

Historical resolution via `$resolver->fetch($uri, at: $timestamp)` requires
a list valid at that timestamp, including its signed issuance and expiration
times. The current cache is bypassed.

## Issuer: publish a list

```php
use K2gl\Dsse\EcdsaP256Signer;
use K2gl\TokenStatusList\Status;
use K2gl\TokenStatusList\StatusList;
use K2gl\TokenStatusList\StatusListTokenIssuer;
use K2gl\TokenStatusList\StatusReference;

$list = StatusList::create(size: 100_000, bits: 1);
$list->set(42, Status::invalid());

$compact = new StatusListTokenIssuer(EcdsaP256Signer::fromPem($privateKeyPem))->issue(
    uri: 'https://example.com/statuslists/1',
    statusList: $list,
    expiresAt: time() + 7 * 86400,
    ttl: 43200,
);
// serve $compact at that URI as application/statuslist+jwt

// and in each credential you issue:
$claims['status'] = new StatusReference('https://example.com/statuslists/1', index: 42)->toClaim();
```

Use `bits: 2` when you need `SUSPENDED`; 4 or 8 bits for application-specific
statuses. The list is packed from the least significant bit, and the encoding
reproduces the draft's test vectors byte for byte.

## Prefetch for offline verification

Token Status List 2.1 supports the Status List Aggregation document
(`{"status_lists": ["https://example.com/statuslists/1"]}`). Put its HTTPS
URL, every permitted list URL and any approved redirect destination in
`allowedUris`. A scheduled job can call `$resolver->prefetch($aggregationUri)`
while connected and inspect the returned `failures`.

Set `cacheOnly: true` on `StatusListPolicy` to require a fresh, verified
cached list during presentation verification. A missing or stale list
rejects the presentation without an HTTP status lookup. Use locally
trusted keys and type metadata for a fully offline relying party.

Follow the [complete offline verification example](/guides/offline-credential-verification)
to issue a credential, verify a holder-bound presentation, and reject it
after revocation.

## Where it fits

[`k2gl/sd-jwt-vc`](/packages/sd-jwt-vc) can enforce status during verification. The draft requires
the Status List Token of an SD-JWT VC to be a JWT, which is the format this
package implements (CWT is out of scope). Context: the
[digital identity overview](/identity).
