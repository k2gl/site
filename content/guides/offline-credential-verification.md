---
title: "Verify a credential offline with fresh status lists"
description: "Issue an SD-JWT VC, prefetch its status list, verify a holder-bound presentation offline and reject it after revocation."
order: 43
---

An issuer can publish an aggregation of status list URLs for relying parties
that check credentials without access to the issuer at presentation time.
Token Status List 2.1 can prefetch the permitted, signed lists into a PSR-16
cache. SD-JWT VC 3.2 can require a verified, fresh cached list.

This example uses local signing keys, an in-memory cache and a simulated
HTTP server. It performs real issuance, cryptographic verification, selective
disclosure and key binding. Save the PHP file as `example.php` and run it
with PHP 8.4 or later and the sodium extension enabled.

```bash
composer require k2gl/sd-jwt-vc:^3.2 k2gl/token-status-list:^2.1 nyholm/psr7:^1.8 symfony/cache:^7.4
php example.php
```

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use K2gl\Dsse\Ed25519Signer;
use K2gl\Dsse\PublicKey;
use K2gl\SdJwt\Jws\JwsSigner;
use K2gl\SdJwt\KeyBinding;
use K2gl\SdJwt\Presentation;
use K2gl\SdJwt\Sd;
use K2gl\SdJwtVc\Exception\CredentialStatusRejected;
use K2gl\SdJwtVc\SdJwtVcIssuer;
use K2gl\SdJwtVc\SdJwtVcVerifier;
use K2gl\SdJwtVc\StaticIssuerKeys;
use K2gl\SdJwtVc\StatusListPolicy;
use K2gl\TokenStatusList\Status;
use K2gl\TokenStatusList\StatusList;
use K2gl\TokenStatusList\StatusListResolver;
use K2gl\TokenStatusList\StatusListTokenIssuer;
use K2gl\TokenStatusList\StatusReference;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;

function publicJwk(string $keyPair): array
{
    return [
        'kty' => 'OKP',
        'crv' => 'Ed25519',
        'x' => sodium_bin2base64(
            sodium_crypto_sign_publickey($keyPair),
            SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING,
        ),
    ];
}

$issuer = 'https://issuer.example.com';
$listUri = $issuer . '/status/1';
$aggregationUri = $issuer . '/status/aggregation';
$audience = 'https://verifier.example.org';
$issuerPair = sodium_crypto_sign_keypair();
$holderPair = sodium_crypto_sign_keypair();
$statusPair = sodium_crypto_sign_keypair();

// Issue the credential and publish a signed status list.
$list = StatusList::create(size: 128, bits: 1);
$statusIssuer = new StatusListTokenIssuer(
    new Ed25519Signer(sodium_crypto_sign_secretkey($statusPair)),
);
$publish = fn () => $statusIssuer->issue(
    $listUri, $list, expiresAt: time() + 3600, ttl: 300,
);

$credential = (new SdJwtVcIssuer(
    JwsSigner::ed25519(sodium_crypto_sign_secretkey($issuerPair)),
))->issue([
    'iss' => $issuer,
    'vct' => 'urn:example:membership',
    'exp' => time() + 3600,
    'cnf' => ['jwk' => publicJwk($holderPair)],
    'status' => (new StatusReference($listUri, 42))->toClaim(),
    'name' => Sd::hide('Alex'),
    'member_id' => Sd::hide('12345'),
]);

// Simulate the issuer's two HTTPS endpoints. Disable access during verification.
$http = new class implements ClientInterface {
    public bool $connected = true;
    public int $offlineRequests = 0;
    public array $documents = [];

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        if (!$this->connected) {
            $this->offlineRequests++;
            throw new LogicException('Unexpected HTTP request while offline');
        }

        [$mediaType, $body] = $this->documents[(string) $request->getUri()];

        return new Response(200, ['Content-Type' => $mediaType], $body);
    }
};
$http->documents = [
    $aggregationUri => ['application/json', json_encode(['status_lists' => [$listUri]], JSON_THROW_ON_ERROR)],
    $listUri => [StatusListResolver::MEDIA_TYPE, $publish()],
];

$cache = new Psr16Cache(new ArrayAdapter());
$resolver = new StatusListResolver(
    httpClient: $http,
    requestFactory: new Psr17Factory(),
    key: PublicKey::fromJwk(publicJwk($statusPair)),
    allowedUris: [$aggregationUri, $listUri],
    cache: $cache,
);
$issuerKeys = (new StaticIssuerKeys())->add(
    $issuer, PublicKey::fromJwk(publicJwk($issuerPair)),
);
$verifier = new SdJwtVcVerifier(
    statusPolicy: new StatusListPolicy([$issuer => $resolver], cacheOnly: true),
);
$holderSigner = JwsSigner::ed25519(sodium_crypto_sign_secretkey($holderPair));

// A verifier issues a fresh challenge for each presentation.
$verify = function () use ($credential, $holderSigner, $audience, $verifier, $issuerKeys) {
    $nonce = bin2hex(random_bytes(16));
    $presentation = Presentation::of($credential)
        ->disclose('/name')
        ->withKeyBinding($holderSigner, audience: $audience, nonce: $nonce);

    return $verifier->verifyPresentation(
        $presentation,
        $issuerKeys,
        KeyBinding::required(audience: $audience, nonce: $nonce),
    );
};

if (!$resolver->prefetch($aggregationUri)->isComplete()) {
    throw new RuntimeException('Initial status prefetch failed');
}
$http->connected = false;
$claims = $verify()->claims();
if ($claims['name'] !== 'Alex' || array_key_exists('member_id', $claims)) {
    throw new RuntimeException('Unexpected disclosure');
}
echo "Valid presentation accepted offline\n";

// Revoke the credential and publish the replacement list.
$list->set(42, Status::invalid());
$http->documents[$listUri][1] = $publish();

// Simulate a scheduled refresh after the old cache entry expires.
$cache->clear();
try {
    $verify();
    throw new RuntimeException('Missing cached status was accepted');
} catch (CredentialStatusRejected) {
    echo "Missing cached status rejected offline\n";
}

$http->connected = true;
if (!$resolver->prefetch($aggregationUri)->isComplete()) {
    throw new RuntimeException('Status refresh failed');
}
$http->connected = false;
try {
    $verify();
    throw new RuntimeException('Revoked credential was accepted');
} catch (CredentialStatusRejected $error) {
    if (!str_contains($error->getMessage(), 'INVALID')) {
        throw $error;
    }
    echo "Revoked credential rejected offline\n";
}
if ($http->offlineRequests !== 0) {
    throw new RuntimeException('HTTP was attempted during offline verification');
}
```

The output is:

```text
Valid presentation accepted offline
Missing cached status rejected offline
Revoked credential rejected offline
```

## Deploying the verifier

Use a persistent PSR-16 cache shared by the prefetch job and the verifier.
Schedule refreshes within your status freshness policy and examine
`StatusListPrefetchResult::failures`. Standard cache semantics allow a fresh
list to be reused until its signed TTL or expiration. Choose a TTL suited to
the maximum acceptable delay before revocation takes effect. A revocation
published after the last successful fetch becomes visible at the next
refresh.

Configure the permitted aggregation and list URLs and public keys through
trusted issuer configuration. Use locally provisioned credential issuer keys
and any required type metadata. Configure a real PSR-18 client to verify TLS,
disable automatic redirects and set network timeouts. The verifier rejects
unavailable or stale status locally. The online job should report failed
refreshes and retry according to the publication policy.

See [credential revocation](/guides/check-credential-revocation) and
[SD-JWT VC presentation verification](/guides/verify-sd-jwt-vc-presentation).
