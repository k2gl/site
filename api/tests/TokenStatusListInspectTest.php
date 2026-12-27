<?php

declare(strict_types=1);

namespace App\Tests;

use App\Endpoint\TokenStatusListInspect;
use App\Http\HttpProblem;
use App\Tests\Support\ApiTestCase;
use K2gl\Dsse\EcdsaP256Signer;
use K2gl\TokenStatusList\StatusList;
use K2gl\TokenStatusList\StatusListTokenIssuer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function K2gl\PHPUnitFluentAssertions\fact;

#[CoversClass(TokenStatusListInspect::class)]
final class TokenStatusListInspectTest extends ApiTestCase
{
    private static function example(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../src/fixtures/status-list.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    #[DataProvider('statuses')]
    public function testVerifiesOneEntryWithThePublishedExample(int $index, string $name): void
    {
        $input = ['index' => $index] + self::example();
        $result = new TokenStatusListInspect()->handle($input)['result'];

        fact($result['verified'])->true();
        fact($result['value'])->is($index < 4 ? $index : 8);
        fact($result['name'])->is($name);
        fact($result['sub'])->is($input['expectedUri']);
        fact($result['entries'])->is(128);
        fact($result['bits'])->is(4);
        fact($result['aggregationUri'])->is('https://issuer.example/status/aggregation');
        fact($result)->arrayNotHasKey('token');
    }

    public static function statuses(): array
    {
        return [
            [0, 'VALID'],
            [1, 'INVALID'],
            [2, 'SUSPENDED'],
            [3, 'APPLICATION SPECIFIC'],
            [4, 'UNASSIGNED'],
        ];
    }

    public function testPreviewIsAlwaysUnverified(): void
    {
        $input = self::example();
        $response = new TokenStatusListInspect()->handle(['token' => $input['token'], 'index' => 2]);
        fact($response['result']['verified'])->false();
        fact($response['result']['name'])->is('SUSPENDED');
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsBadInputAndPartialVerification(array $overrides): void
    {
        $input = $overrides + self::example();
        fact(fn () => new TokenStatusListInspect()->handle($input))->throws(HttpProblem::class);
    }

    public static function invalidInputs(): array
    {
        return [
            'negative' => [['index' => -1]],
            'outside' => [['index' => 128]],
            'numeric string' => [['index' => '2']],
            'fraction' => [['index' => 0.1]],
            'missing key' => [['publicKey' => '']],
            'missing URI' => [['expectedUri' => '']],
            'different URI' => [['expectedUri' => 'https://another.example/status/1']],
            'encryption-only JWK' => [['publicKey' => json_encode(['use' => 'enc'] + json_decode(self::example()['publicKey'], true))]],
            'sign-only JWK' => [['publicKey' => json_encode(['key_ops' => ['sign']] + json_decode(self::example()['publicKey'], true))]],
            'private PEM' => [['publicKey' => '-----BEGIN PRIVATE KEY-----']],
            'private JWK' => [['publicKey' => '{"kty":"OKP","d":"private"}']],
            'inconsistent algorithm' => [['publicKey' => json_encode(['alg' => 'RS256'] + json_decode(self::example()['publicKey'], true))]],
            'malformed JWT' => [['token' => 'not.a.token', 'publicKey' => '', 'expectedUri' => '']],
            'invalid base64url' => [['token' => 'a.%!.b', 'publicKey' => '', 'expectedUri' => '']],
            'oversized' => [['token' => str_repeat('A', 524_289)]],
        ];
    }

    public function testRejectsTamperedListAndWrongKey(): void
    {
        [$header, $payload, $signature] = explode('.', self::example()['token']);
        $signature[0] = $signature[0] === 'A' ? 'B' : 'A';
        $tampered = ['token' => "$header.$payload.$signature"] + self::example();
        $wrongKey = ['publicKey' => self::signedList()['publicKey']] + self::example();

        fact(fn () => new TokenStatusListInspect()->handle($tampered))->throws(HttpProblem::class);
        fact(fn () => new TokenStatusListInspect()->handle($wrongKey))->throws(HttpProblem::class);
    }

    public function testChecksSignatureUriAndTimeWithPem(): void
    {
        $input = self::signedList();
        $result = new TokenStatusListInspect()->handle($input)['result'];
        fact($result['verified'])->true();
        fact($result['alg'])->is('ES256');
        fact($result['name'])->is('VALID');
        fact($result['ttl'])->is(120);
        fact($result['exp'])->notNull();

        $expired = self::signedList(expired: true);
        fact(fn () => new TokenStatusListInspect()->handle($expired))->throws(HttpProblem::class, 'expired');
    }

    public function testDoesNotAcceptAnAlgorithmThatDisagreesWithTheKey(): void
    {
        $input = self::signedList(algorithm: 'ES384');
        fact(fn () => new TokenStatusListInspect()->handle($input))->throws(HttpProblem::class, 'algorithm');
    }

    public function testSupportsPartialInspectionWithoutDisclosingCredentialsOrKeys(): void
    {
        $sample = self::example();
        $response = new TokenStatusListInspect()->handle($sample);
        $body = json_encode($response, JSON_THROW_ON_ERROR);

        fact(str_contains($body, $sample['token']))->false();
        fact(str_contains($body, json_decode($sample['publicKey'], true)['x']))->false();
    }

    public function testLimitsInflationInBothModes(): void
    {
        $input = self::signedList(bytes: 262_145);
        fact(fn () => new TokenStatusListInspect()->handle($input))->throws(HttpProblem::class, '262144');
        unset($input['publicKey'], $input['expectedUri']);
        fact(fn () => new TokenStatusListInspect()->handle($input))->throws(HttpProblem::class, '262144');
    }

    private static function signedList(bool $expired = false, int $bytes = 16, ?string $algorithm = null): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);
        $uri = 'https://issuer.example/lists/2';
        $list = StatusList::create(size: $bytes * 8);
        $compact = new StatusListTokenIssuer(EcdsaP256Signer::fromPem($pem), algorithm: $algorithm)->issue(
            uri: $uri,
            statusList: $list,
            issuedAt: time() - 60,
            expiresAt: time() + ($expired ? -1 : 120),
            ttl: 120,
        );

        return ['token' => $compact, 'index' => 0, 'expectedUri' => $uri, 'publicKey' => openssl_pkey_get_details($key)['key']];
    }
}
