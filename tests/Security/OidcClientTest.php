<?php

namespace App\Tests\Security;

use App\Security\OidcClient;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OidcClientTest extends TestCase
{
    private const ISSUER = 'https://identidad.example.test/realms/institucional';

    public function testAuthorizationUsesPkceAndCallbackValidatesSignedTokens(): void
    {
        [$privateKey, $jwk] = $this->keyPair();
        $metadata = $this->metadata();
        $beginClient = $this->client(new MockHttpClient([new MockResponse(json_encode($metadata))]));
        $start = $beginClient->begin('login');
        parse_str(parse_url($start['url'], PHP_URL_QUERY), $query);

        self::assertSame('S256', $query['code_challenge_method']);
        self::assertSame($start['attempt']['state'], $query['state']);
        self::assertSame($start['attempt']['nonce'], $query['nonce']);
        self::assertArrayNotHasKey('code_verifier', $query);
        self::assertSame('openid profile email acr', $query['scope']);

        $claims = [
            'iss' => self::ISSUER, 'sub' => 'stable-subject', 'aud' => 'sgu-dev',
            'iat' => time(), 'exp' => time() + 300, 'nonce' => $start['attempt']['nonce'],
            'roles' => ['ROLE_ADMIN'], 'typ' => 'Bearer',
        ];
        $token = JWT::encode($claims, $privateKey, 'RS256', 'test-key');
        $finishClient = $this->client(new MockHttpClient([
            new MockResponse(json_encode($metadata)),
            new MockResponse(json_encode(['id_token' => $token, 'access_token' => $token, 'refresh_token' => 'refresh-token'])),
            new MockResponse(json_encode(['keys' => [$jwk]])),
        ]));
        $identity = $finishClient->finish('authorization-code', $start['attempt']['state'], $start['attempt']);

        self::assertSame(self::ISSUER, $identity['issuer']);
        self::assertSame('stable-subject', $identity['subject']);
        self::assertArrayNotHasKey('roles', $identity);
        self::assertSame('refresh-token', $identity['refreshToken']);
    }

    public function testRejectsMismatchedStateBeforeTokenExchange(): void
    {
        $client = $this->client(new MockHttpClient([new MockResponse(json_encode($this->metadata()))]));
        $start = $client->begin('login');
        $this->expectException(\RuntimeException::class);
        $client->finish('code', 'attacker-state', $start['attempt']);
    }

    /** @dataProvider clockSkewProvider */
    public function testBoundedClockSkewDoesNotRelaxExpiryOrGlobalJwt(int $ahead, int $expiry, bool $accepted): void
    {
        [$privateKey, $jwk] = $this->keyPair();
        $attempt=['state'=>'state','nonce'=>'nonce','verifier'=>'verifier','createdAt'=>time()];
        $claims=['iss'=>self::ISSUER,'sub'=>'test-subject','aud'=>'sgu-dev','iat'=>time()+$ahead,
            'nbf'=>time()+$ahead,'exp'=>time()+$expiry,'nonce'=>'nonce','typ'=>'Bearer'];
        $token=JWT::encode($claims,$privateKey,'RS256','test-key');
        $client=$this->client(new MockHttpClient([
            new MockResponse(json_encode($this->metadata())),
            new MockResponse(json_encode(['id_token'=>$token,'access_token'=>$token,'refresh_token'=>'refresh'])),
            new MockResponse(json_encode(['keys'=>[$jwk]])),
        ]));
        $before=JWT::$leeway;
        try {
            if (!$accepted) { $this->expectException(\Throwable::class); }
            $identity=$client->finish('code','state',$attempt);
            self::assertTrue($accepted);
            self::assertSame('test-subject',$identity['subject']);
        } finally { self::assertSame($before,JWT::$leeway); }
    }

    public function clockSkewProvider(): iterable
    {
        yield 'within tolerance' => [35,300,true];
        yield 'excessive skew' => [120,300,false];
        yield 'expired stays rejected' => [0,-1,false];
    }

    public function testRejectsExpiredAuthorizationAttempt(): void
    {
        $attempt = ['state' => 'state', 'nonce' => 'nonce', 'verifier' => 'verifier', 'createdAt' => time() - 301];
        $this->expectException(\RuntimeException::class);
        $this->client(new MockHttpClient())->finish('code', 'state', $attempt);
    }

    /**
     * @dataProvider invalidClaimsProvider
     */
    public function testRejectsInvalidTokenClaims(array $changes): void
    {
        [$privateKey, $jwk] = $this->keyPair();
        $attempt = [
            'state' => 'expected-state', 'nonce' => 'expected-nonce', 'verifier' => 'verifier',
            'createdAt' => time(), 'mode' => 'login', 'userId' => null,
        ];
        $claims = array_replace([
            'iss' => self::ISSUER, 'sub' => 'stable-subject', 'aud' => 'sgu-dev',
            'iat' => time(), 'exp' => time() + 300, 'nonce' => 'expected-nonce',
            'typ' => 'Bearer',
        ], $changes);
        $token = JWT::encode($claims, $privateKey, 'RS256', 'test-key');
        $client = $this->client(new MockHttpClient([
            new MockResponse(json_encode($this->metadata())),
            new MockResponse(json_encode(['id_token' => $token, 'access_token' => $token, 'refresh_token' => 'refresh-token'])),
            new MockResponse(json_encode(['keys' => [$jwk]])),
        ]));

        $this->expectException(\Throwable::class);
        $client->finish('code', 'expected-state', $attempt);
    }

    public function invalidClaimsProvider(): iterable
    {
        yield 'wrong issuer' => [['iss' => 'https://attacker.example.test/realms/fake']];
        yield 'wrong audience' => [['aud' => 'another-client']];
        yield 'wrong nonce' => [['nonce' => 'attacker-nonce']];
        yield 'future issued-at' => [['iat' => time() + 120]];
        yield 'expired token' => [['exp' => time() - 60]];
    }

    public function testLogoutUsesTheApprovedPostLogoutAddress(): void
    {
        $client = $this->client(new MockHttpClient([new MockResponse(json_encode($this->metadata()))]));
        $url = $client->logoutUrl('opaque-id-token');
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        self::assertSame('opaque-id-token', $query['id_token_hint']);
        self::assertSame('sgu-dev', $query['client_id']);
        self::assertSame('http://127.0.0.1:8000/', $query['post_logout_redirect_uri']);
    }

    public function testRefreshRotatesTokenAndValidatesNewAccessToken(): void
    {
        [$privateKey, $jwk] = $this->keyPair();
        $claims = [
            'iss' => self::ISSUER, 'sub' => 'stable-subject', 'aud' => 'sgu-dev',
            'iat' => time(), 'exp' => time() + 300, 'typ' => 'Bearer',
        ];
        $accessToken = JWT::encode($claims, $privateKey, 'RS256', 'test-key');
        $client = $this->client(new MockHttpClient([
            new MockResponse(json_encode($this->metadata())),
            new MockResponse(json_encode([
                'access_token' => $accessToken, 'refresh_token' => 'rotated-refresh-token',
                'id_token' => 'renewed-id-token',
            ])),
            new MockResponse(json_encode(['keys' => [$jwk]])),
        ]));

        $renewed = $client->refresh('original-refresh-token');

        self::assertSame('rotated-refresh-token', $renewed['refreshToken']);
        self::assertSame('renewed-id-token', $renewed['idToken']);
        self::assertGreaterThan(time(), $renewed['accessExpiresAt']);
    }

    private function client(MockHttpClient $http): OidcClient
    {
        return new OidcClient($http, true, self::ISSUER, 'sgu-dev', 'secret',
            'http://127.0.0.1:8000/oidc/check', 'http://127.0.0.1:8000/', 'sgu-dev', 'S256');
    }

    private function metadata(): array
    {
        return [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER.'/protocol/openid-connect/auth',
            'token_endpoint' => self::ISSUER.'/protocol/openid-connect/token',
            'jwks_uri' => self::ISSUER.'/protocol/openid-connect/certs',
            'end_session_endpoint' => self::ISSUER.'/protocol/openid-connect/logout',
        ];
    }

    private function keyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $details = openssl_pkey_get_details($key);
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        return [$private, [
            'kty' => 'RSA', 'kid' => 'test-key', 'use' => 'sig', 'alg' => 'RS256',
            'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e']),
        ]];
    }
}
