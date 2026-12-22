---
title: "Verify an SD-JWT VC presentation"
description: "Accept a dc+sd-jwt credential as a relying party: check the issuer signature, the disclosures, and the holder's key binding — in PHP."
order: 40
---

A wallet hands your service a **presentation**: the issuer-signed SD-JWT, the
disclosures the holder chose to reveal, and a Key Binding JWT proving the holder
controls the credential. [`k2gl/sd-jwt-vc`](/packages/sd-jwt-vc) verifies all
three.

## Install

```bash
composer require 'k2gl/sd-jwt-vc:^3.0'
```

## Verify

```php
use K2gl\Dsse\PublicKey;
use K2gl\SdJwt\KeyBinding;
use K2gl\SdJwtVc\SdJwtVcVerifier;

$verified = (new SdJwtVcVerifier)->verifyPresentation(
    presentation: $presentation,
    issuerKeys: PublicKey::fromJwk($issuerJwk),
    keyBinding: KeyBinding::required(
        audience: 'https://verifier.example.com',
        nonce: $nonceYouIssued,
        maxAgeSeconds: 300,
    ),
);

$verified->vct();      // the credential type
$verified->claims();   // only the claims the holder disclosed
```

The verifier recomputes every disclosure digest against the signed payload —
a disclosure the issuer never committed to is rejected, not silently accepted.
Key binding ties the presentation to *your* audience and nonce, so a credential
lifted from another verifier replays nowhere.

## Establish issuer trust before verification

Choose the key discovery mechanism according to your relying-party policy.
For `x5c`, use locally configured trust anchors and bind any `iss` claim to the
expected end-entity certificate. Version 3.0 checks the certificate path with
OpenSSL and rejects an issuer claim without a corresponding binding.

```php
use K2gl\SdJwtVc\X5cIssuerKeys;

$keys = new X5cIssuerKeys(
    trustedCertificates: [$trustedRootPem],
    issuerCertificates: [
        'https://issuer.example.com' => [$trustedIssuerPem],
    ],
);

$verified = (new SdJwtVcVerifier)->verifyPresentation(
    presentation: $presentation,
    issuerKeys: $keys,
    keyBinding: KeyBinding::required(
        audience: 'https://verifier.example.com',
        nonce: $nonceYouIssued,
    ),
);

$certificate = $verified->issuerCertificate();
```

The trusted certificates in this example come from your relying-party
configuration. `issuerCertificate()` exposes the validated certificate; when
present, `issuer()` returns the bound `iss` claim. During certificate rotation,
configure both authorized end-entity certificates in the same list. For
certificate-only credentials, the end-entity certificate establishes identity.

For web-based discovery, restrict the `JwtVcIssuerMetadata` resolver to the
issuer identifiers permitted by your application:

```php
use K2gl\SdJwtVc\JwtVcIssuerMetadata;

$keys = new JwtVcIssuerMetadata(
    httpClient: $httpClient,
    requestFactory: $requestFactory,
    allowedIssuers: ['https://issuer.example.com'],
);
```

The resolver checks the allowlist before making a metadata request. Check the
verified credential type, required disclosures, credential status, certificate
revocation and any ecosystem-specific certificate policy before authorization.
See the [package documentation](/packages/sd-jwt-vc) and the
[SD-JWT VC draft, Section 2.5](https://datatracker.ietf.org/doc/html/draft-ietf-oauth-sd-jwt-vc-28#section-2.5).

## Poke at one first

Generate a demo credential with the [SD-JWT generator](/tools/sd-jwt-issue), then
take it apart in the [debugger](/tools/sd-jwt) — or start from the
[digital identity overview](/identity).
