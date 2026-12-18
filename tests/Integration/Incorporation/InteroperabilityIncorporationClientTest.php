<?php
declare(strict_types=1);
namespace App\Tests\Integration\Incorporation;

use App\Integration\Incorporation\IncorporationException;
use App\Integration\Incorporation\IncorporationJson;
use App\Integration\Incorporation\InteroperabilityIncorporationClient;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class InteroperabilityIncorporationClientTest extends TestCase
{
    private string $keyFile;
    private string $publicKey;

    protected function setUp(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        $this->keyFile = tempnam(sys_get_temp_dir(), 'sgu-inc-test-');
        file_put_contents($this->keyFile, $pem);
        chmod($this->keyFile, 0600);
    }

    protected function tearDown(): void { unlink($this->keyFile); }

    public function testSignsEachAttemptAndKeepsTheSameIdempotencyAndBody(): void
    {
        $calls = [];
        $http = new MockHttpClient(function ($method, $url, $options) use (&$calls) {
            $calls[] = compact('method', 'url', 'options');
            return new MockResponse(json_encode($this->result(), JSON_THROW_ON_ERROR), ['http_code' => 202]);
        });
        $client = $this->client($http);
        $key = IncorporationJson::uuid(); $correlation = IncorporationJson::uuid();
        $payload = ['source' => ['external_id' => 'synthetic-1', 'entity' => 'persona', 'system' => 'sgu'], 'display_name' => 'Persona sintética / José', 'requires_account' => true, 'account_evidence' => ['given_name' => 'José', 'family_name' => 'Prueba', 'email' => 'test@example.invalid', 'organization_ref' => null, 'verified_attributes' => ['givenName', 'email']]];
        $client->submit($payload, $key, $correlation);
        $client->submit($payload, $key, $correlation);
        self::assertCount(2, $calls);
        $tokens = [];
        foreach ($calls as $call) {
            self::assertSame('POST', $call['method']);
            self::assertSame('https://interop.example/v1/incorporaciones', $call['url']);
            $options = $call['options'];
            self::assertEquals($payload, json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR));
            self::assertSame(['Idempotency-Key: '.$key], $options['normalized_headers']['idempotency-key']);
            self::assertTrue($options['verify_peer']); self::assertTrue($options['verify_host']);
            self::assertSame(0, $options['max_redirects']);
            $token = substr($options['normalized_headers']['authorization'][0], strlen('Authorization: Bearer '));
            $claims = JWT::decode($token, new Key($this->publicKey, 'RS256'));
            self::assertSame('sgu-test-incorporation', $claims->iss);
            self::assertSame($claims->iss, $claims->sub);
            self::assertSame('mes-incorporation-api', $claims->aud);
            self::assertSame(60, $claims->exp - $claims->iat);
            self::assertSame($claims->iat, $claims->nbf);
            self::assertSame('POST', $claims->http_method);
            self::assertSame('/v1/incorporaciones', $claims->http_path);
            self::assertSame(hash('sha256', $options['body']), $claims->body_sha256);
            self::assertTrue(IncorporationJson::isUuid($claims->jti));
            $tokens[] = $claims->jti;
        }
        self::assertNotSame($tokens[0], $tokens[1]);
        self::assertSame($calls[0]['options']['body'], $calls[1]['options']['body']);
    }

    public function testSignsStatusWithEmptyBodyAndNeverFollowsRemoteUrls(): void
    {
        $result = $this->result();
        $http = new MockHttpClient(function ($method, $url, $options) use ($result) {
            self::assertSame('GET', $method);
            self::assertSame('https://interop.example/v1/incorporaciones/'.$result['requestId'], $url);
            self::assertArrayNotHasKey('idempotency-key', $options['normalized_headers']);
            $jwt = substr($options['normalized_headers']['authorization'][0], strlen('Authorization: Bearer '));
            $claims = JWT::decode($jwt, new Key($this->publicKey, 'RS256'));
            self::assertSame(hash('sha256', ''), $claims->body_sha256);
            self::assertSame('/v1/incorporaciones/'.$result['requestId'], $claims->http_path);
            return new MockResponse(json_encode($result), ['http_code' => 200]);
        });
        self::assertSame($result, $this->client($http)->status($result['requestId'], IncorporationJson::uuid()));
    }

    public function testSignsContactChallengeWithEmptyBodyAndFreshAssertion(): void
    {
        $request=IncorporationJson::uuid();$key=IncorporationJson::uuid();$correlation=IncorporationJson::uuid();$challenge=IncorporationJson::uuid();$jtis=[];
        $http=new MockHttpClient(function($method,$url,$options)use($request,$key,$challenge,&$jtis){
            self::assertSame('POST',$method);self::assertSame('https://interop.example/v1/incorporaciones/'.$request.'/contacto/desafios',$url);
            self::assertSame('',$options['body']);self::assertSame(['Idempotency-Key: '.$key],$options['normalized_headers']['idempotency-key']);
            $jwt=substr($options['normalized_headers']['authorization'][0],strlen('Authorization: Bearer '));
            $claims=JWT::decode($jwt,new Key($this->publicKey,'RS256'));
            self::assertSame(hash('sha256',''),$claims->body_sha256);self::assertSame('/v1/incorporaciones/'.$request.'/contacto/desafios',$claims->http_path);
            $jtis[]=$claims->jti;
            return new MockResponse(json_encode(['challengeId'=>$challenge,'deliveryStatus'=>'DELIVERY_UNCERTAIN','expiresAt'=>'2026-12-18T12:10:00+00:00']),['http_code'=>202]);
        });
        $client=$this->client($http);
        self::assertSame('DELIVERY_UNCERTAIN',$client->contactChallenge($request,$key,$correlation)['deliveryStatus']);
        $client->contactChallenge($request,$key,$correlation);self::assertNotSame($jtis[0],$jtis[1]);
    }

    public function testDisabledClientMakesNoRequest(): void
    {
        $http = new MockHttpClient(static function () { self::fail('Network while disabled'); });
        $this->expectExceptionMessage('DISABLED');
        $this->client($http, false)->submit([], IncorporationJson::uuid(), IncorporationJson::uuid());
    }

    /** @dataProvider errors */
    public function testRejectsHttpErrorsWithoutExposingResponseOrRetrying(int $code): void
    {
        $calls = 0;
        $http = new MockHttpClient(function () use ($code, &$calls) { ++$calls; return new MockResponse('SENSITIVE upstream details', ['http_code' => $code]); });
        try {
            $this->client($http)->submit([], IncorporationJson::uuid(), IncorporationJson::uuid());
            self::fail('Expected sanitized error');
        } catch (IncorporationException $exception) {
            self::assertSame('HTTP_'.$code, $exception->reason);
            self::assertNull($exception->getPrevious());
            self::assertStringNotContainsString('SENSITIVE', $exception->getMessage());
            self::assertSame(1, $calls);
        }
    }

    public function errors(): iterable { foreach ([401,403,404,409,422,429,500,502,503,302] as $code) yield (string)$code => [$code]; }

    public function testTimeoutHasNoImplicitSecondAttemptOrSensitiveExceptionChain(): void
    {
        $calls = 0;
        $http = new MockHttpClient(function () use (&$calls) { ++$calls; throw new TransportException('SENSITIVE bearer value'); });
        try { $this->client($http)->submit([], IncorporationJson::uuid(), IncorporationJson::uuid()); self::fail(); }
        catch (IncorporationException $exception) {
            self::assertSame('TRANSPORT_OR_RESPONSE', $exception->reason);
            self::assertNull($exception->getPrevious()); self::assertSame(1,$calls);
        }
    }

    /** @dataProvider invalidResults */
    public function testRejectsInvalidOrInconsistentResults(array $changes): void
    {
        $result = array_replace($this->result(), $changes);
        $http = new MockHttpClient(new MockResponse(json_encode($result), ['http_code'=>200]));
        $this->expectExceptionMessage('INVALID_RESPONSE');
        $this->client($http)->status('11111111-1111-4111-8111-111111111111', IncorporationJson::uuid());
    }

    public function invalidResults(): iterable
    {
        yield 'wrong request' => [['requestId'=>'22222222-2222-4222-8222-222222222222']];
        yield 'external status URL' => [['statusUrl'=>'https://attacker.invalid/steal']];
        yield 'unknown state' => [['status'=>'UNKNOWN']];
        yield 'completion without person' => [['status'=>'COMPLETED']];
        yield 'invalid person id' => [['person_id'=>'not-a-uuid']];
        yield 'sensitive free text action' => [['action'=>'Untrusted description with private data']];
        yield 'timezone missing' => [['updatedAt'=>'2026-12-06T10:00:00']];
    }

    private function client(MockHttpClient $http, bool $enabled=true): InteroperabilityIncorporationClient
    {
        return new InteroperabilityIncorporationClient($http,$enabled,'https://interop.example','sgu-test-incorporation','mes-incorporation-api','sgu-test-key',$this->keyFile);
    }

    private function result(): array
    {
        return ['requestId'=>'11111111-1111-4111-8111-111111111111','status'=>'PENDING_PERSON','statusUrl'=>'/v1/incorporaciones/11111111-1111-4111-8111-111111111111','correlationId'=>'33333333-3333-4333-8333-333333333333','updatedAt'=>'2026-12-06T10:00:00+00:00'];
    }
}
