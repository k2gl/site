<?php

declare(strict_types=1);

namespace App\Endpoint;

use App\Http\HttpProblem;
use JsonException;
use K2gl\Dsse\EcdsaP256Verifier;
use K2gl\Dsse\EcdsaP384Verifier;
use K2gl\Dsse\EcdsaP521Verifier;
use K2gl\Dsse\Ed25519Verifier;
use K2gl\Dsse\Exception\CryptoException;
use K2gl\Dsse\PublicKey;
use K2gl\Dsse\RsaVerifier;
use K2gl\Dsse\Verifier;
use K2gl\TokenStatusList\Exception\TokenStatusListException;
use K2gl\TokenStatusList\StatusList;
use K2gl\TokenStatusList\StatusListTokenVerifier;
use stdClass;

final class TokenStatusListInspect
{
    private const int MAX_LIST_BYTES = 262_144;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(array $input): array
    {
        $token = $input['token'] ?? null;
        $index = $input['index'] ?? null;
        $key = $input['publicKey'] ?? '';
        $uri = $input['expectedUri'] ?? '';

        if (! is_string($token) || strlen($token) > 524_288 || ! is_int($index) || $index < 0) {
            throw self::invalid('Supply a compact Status List JWT up to 512 KiB and a non-negative integer index.');
        }

        if (! is_string($key) || ! is_string($uri) || strlen($key) > 16_384 || strlen($uri) > 2048
            || (trim($key) === '') !== (trim($uri) === '')) {
            throw self::invalid('Supply both the status issuer public key and the expected list URI, or leave both empty for a preview.');
        }

        $token = trim($token);
        $key = trim($key);
        $uri = trim($uri);

        try {
            if ($key === '') {
                [$header, $claims] = $this->preview($token);
                $list = StatusList::fromArray($claims->status_list, maxBytes: self::MAX_LIST_BYTES);
            } else {
                [$verifier, $algorithm] = $this->publicKey($key);
                $verified = new StatusListTokenVerifier(
                    allowedAlgorithms: [$algorithm],
                    maxListBytes: self::MAX_LIST_BYTES,
                )->verify($token, $verifier, expectedUri: $uri);
                $header = $verified->header();
                $claims = $verified->payload();
                $list = $verified->statusList();
            }

            $status = $list->get($index);
        } catch (TokenStatusListException $e) {
            throw self::invalid($e->getMessage());
        }

        return ['result' => [
            'verified' => $key !== '',
            'index' => $index,
            'value' => $status->value,
            'name' => $status->name() ?? ($status->isApplicationSpecific() ? 'APPLICATION SPECIFIC' : 'UNASSIGNED'),
            'entries' => $list->count(),
            'bits' => $list->bits(),
            'aggregationUri' => $list->aggregationUri(),
            'typ' => $header->typ,
            'alg' => is_string($header->alg ?? null) ? $header->alg : null,
            'kid' => is_string($header->kid ?? null) ? $header->kid : null,
            'sub' => $claims->sub,
            'iat' => is_int($claims->iat ?? null) ? $claims->iat : null,
            'exp' => is_int($claims->exp ?? null) ? $claims->exp : null,
            'ttl' => is_numeric($claims->ttl ?? null) && is_finite((float) $claims->ttl) ? $claims->ttl : null,
        ]];
    }

    /** @return array{stdClass, stdClass} */
    private function preview(string $token): array
    {
        $parts = explode('.', $token, 4);

        if (count($parts) !== 3 || array_any($parts, static fn (string $part): bool => preg_match('/^[A-Za-z0-9_-]+$/D', $part) !== 1)) {
            throw self::invalid('Expected a compact JWT with three base64url segments.');
        }

        $header = $this->decodeObject($parts[0]);
        $claims = $this->decodeObject($parts[1]);

        if (! is_string($header->typ ?? null)
            || ! in_array(strtolower($header->typ), ['statuslist+jwt', 'application/statuslist+jwt'], true)
            || ! is_string($claims->sub ?? null) || $claims->sub === '' || ! ($claims->status_list ?? null) instanceof stdClass) {
            throw self::invalid('Expected a Status List JWT with a subject and status_list object.');
        }

        return [$header, $claims];
    }

    private function decodeObject(string $encoded): stdClass
    {
        $bytes = base64_decode(strtr($encoded, '-_', '+/'), strict: true);
        $value = is_string($bytes) ? json_decode($bytes, depth: 32) : null;

        if (! $value instanceof stdClass) {
            throw self::invalid('The JWT header and payload must decode to JSON objects.');
        }

        return $value;
    }

    /** @return array{Verifier, string} */
    private function publicKey(string $key): array
    {
        $error = self::invalid('Use a public PEM or JWK for P-256, P-384, P-521, Ed25519 or RSA.');
        $jwk = [];

        try {
            if (str_starts_with($key, '-----BEGIN PUBLIC KEY-----') && ! str_contains($key, 'PRIVATE KEY')) {
                $verifier = PublicKey::fromPem($key);
            } else {
                $jwk = json_decode($key, associative: true, depth: 8, flags: JSON_THROW_ON_ERROR);

                if (! is_array($jwk)
                    || (array_key_exists('use', $jwk) && $jwk['use'] !== 'sig')
                    || (array_key_exists('key_ops', $jwk) && (! is_array($jwk['key_ops']) || ! in_array('verify', $jwk['key_ops'], true)))
                    || array_intersect(['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'], array_keys($jwk)) !== []) {
                    throw $error;
                }

                $verifier = PublicKey::fromJwk($jwk);
            }
        } catch (CryptoException|JsonException|\ValueError $e) {
            throw $error;
        }

        $algorithm = match (true) {
            $verifier instanceof EcdsaP256Verifier => 'ES256',
            $verifier instanceof EcdsaP384Verifier => 'ES384',
            $verifier instanceof EcdsaP521Verifier => 'ES512',
            $verifier instanceof Ed25519Verifier => 'EdDSA',
            $verifier instanceof RsaVerifier => $jwk['alg'] ?? 'RS256',
            default => throw $error,
        };

        if (! in_array($algorithm, StatusListTokenVerifier::DEFAULT_ALGORITHMS, true)
            || (array_key_exists('alg', $jwk) && $jwk['alg'] !== $algorithm)) {
            throw $error;
        }

        return [$verifier, $algorithm];
    }

    private static function invalid(string $message): HttpProblem
    {
        return new HttpProblem(status: 422, code: 'invalid_input', message: $message);
    }
}
