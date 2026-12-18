<?php
declare(strict_types=1);

namespace App\Integration\Incorporation;

use Firebase\JWT\JWT;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class InteroperabilityIncorporationClient
{
    public const STATES = ['PENDING_PERSON', 'PERSON_REVIEW', 'PENDING_ACCOUNT', 'ACCOUNT_REVIEW', 'PENDING_ACTIVATION', 'COMPLETED', 'RETRYABLE', 'REJECTED', 'FAILED'];

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly bool $incorporationEnabled,
        private readonly string $incorporationBaseUrl,
        private readonly string $incorporationIssuer,
        private readonly string $incorporationAudience,
        private readonly string $incorporationKeyId,
        private readonly string $incorporationPrivateKeyFile,
        private readonly string $incorporationPrivateKeyPassphrase = '',
    ) {}

    public function isEnabled(): bool { return $this->incorporationEnabled; }

    public function submit(array $payload, string $idempotencyKey, string $correlationId): array
    {
        if (!IncorporationJson::isUuid($idempotencyKey)) {
            throw new IncorporationException('INVALID_IDEMPOTENCY_KEY');
        }
        return $this->request('POST', '/v1/incorporaciones', IncorporationJson::encode($payload), $correlationId, $idempotencyKey);
    }

    public function status(string $requestId, string $correlationId): array
    {
        if (!IncorporationJson::isUuid($requestId)) {
            throw new IncorporationException('INVALID_REQUEST_ID');
        }
        // Do not follow a remote statusUrl: only this configured origin/path is allowed.
        return $this->request('GET', '/v1/incorporaciones/'.$requestId, '', $correlationId, null, $requestId);
    }

    public function contactChallenge(string $requestId, string $idempotencyKey, string $correlationId): array
    {
        if (!IncorporationJson::isUuid($requestId) || !IncorporationJson::isUuid($idempotencyKey)) throw new IncorporationException('INVALID_CHALLENGE_REQUEST');
        return $this->request('POST', '/v1/incorporaciones/'.$requestId.'/contacto/desafios', '', $correlationId, $idempotencyKey, null, true);
    }

    private function request(string $method, string $path, string $body, string $correlationId, ?string $idempotencyKey, ?string $expectedRequestId = null, bool $challenge = false): array
    {
        if (!$this->isEnabled()) {
            throw new IncorporationException('DISABLED');
        }
        $base = rtrim($this->incorporationBaseUrl, '/');
        $url = parse_url($base);
        if (!$url || ($url['scheme'] ?? '') !== 'https' || empty($url['host']) || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment']) || !empty($url['path']) || $this->incorporationIssuer === '' || $this->incorporationAudience === '' || $this->incorporationKeyId === '' || !IncorporationJson::isUuid($correlationId)) {
            throw new IncorporationException('CONFIGURATION');
        }
        try {
            if (!is_file($this->incorporationPrivateKeyFile) || !is_readable($this->incorporationPrivateKeyFile)) {
                throw new IncorporationException('SIGNING_KEY');
            }
            if (DIRECTORY_SEPARATOR !== '\\' && ((fileperms($this->incorporationPrivateKeyFile) & 0007) !== 0 || (fileperms($this->incorporationPrivateKeyFile) & 0020) !== 0)) {
                throw new IncorporationException('SIGNING_KEY_PERMISSIONS');
            }
            $pem = @file_get_contents($this->incorporationPrivateKeyFile);
            $key = is_string($pem) ? @openssl_pkey_get_private($pem, $this->incorporationPrivateKeyPassphrase) : false;
            $details = $key ? openssl_pkey_get_details($key) : false;
            if (!$details || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
                throw new IncorporationException('SIGNING_KEY');
            }
            $now = time();
            $assertion = JWT::encode([
                'iss' => $this->incorporationIssuer, 'sub' => $this->incorporationIssuer,
                'aud' => $this->incorporationAudience, 'iat' => $now, 'nbf' => $now, 'exp' => $now + 60,
                'jti' => IncorporationJson::uuid(), 'http_method' => $method,
                'http_path' => $path, 'body_sha256' => hash('sha256', $body),
            ], $key, 'RS256', $this->incorporationKeyId);
            $headers = ['Authorization' => 'Bearer '.$assertion, 'Accept' => 'application/json', 'X-Correlation-ID' => $correlationId];
            if ($idempotencyKey !== null) {
                $headers['Idempotency-Key'] = $idempotencyKey;
                $headers['Content-Type'] = 'application/json';
            }
            // A dedicated non-retrying, non-profiled client is injected in services.yaml.
            $response = $this->httpClient->request($method, $base.$path, [
                'headers' => $headers, 'body' => $body, 'max_redirects' => 0,
                'verify_peer' => true, 'verify_host' => true, 'timeout' => 10, 'max_duration' => 15,
            ]);
            $code = $response->getStatusCode();
            if ($code !== ($method === 'POST' ? 202 : 200)) {
                $response->cancel();
                throw new IncorporationException('HTTP_'.$code);
            }
            $content = '';
            foreach ($this->httpClient->stream($response) as $chunk) {
                $content .= $chunk->getContent();
                if (strlen($content) > 32768) {
                    $response->cancel();
                    throw new IncorporationException('INVALID_RESPONSE');
                }
            }
            $data = json_decode($content, true, 32, JSON_THROW_ON_ERROR);
            return $challenge ? $this->validateChallenge($data) : $this->validateStatus($data, $expectedRequestId);
        } catch (IncorporationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            throw new IncorporationException('TRANSPORT_OR_RESPONSE');
        }
    }

    private function validateChallenge(mixed $data): array
    {
        if (!is_array($data) || !IncorporationJson::isUuid($data['challengeId'] ?? null)
            || !in_array($data['deliveryStatus'] ?? null, ['ACCEPTED_BY_RELAY','DELIVERY_UNCERTAIN','DISPATCHING'], true)
            || !is_string($data['expiresAt'] ?? null) || !preg_match('/T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $data['expiresAt'])) throw new IncorporationException('INVALID_RESPONSE');
        try { new \DateTimeImmutable($data['expiresAt']); } catch (\Throwable) { throw new IncorporationException('INVALID_RESPONSE'); }
        return array_intersect_key($data,array_flip(['challengeId','deliveryStatus','expiresAt']));
    }

    private function validateStatus(mixed $data, ?string $expectedRequestId): array
    {
        if (!is_array($data) || !IncorporationJson::isUuid($data['requestId'] ?? null) || !IncorporationJson::isUuid($data['correlationId'] ?? null) || !in_array($data['status'] ?? null, self::STATES, true)
            || ($expectedRequestId !== null && $data['requestId'] !== $expectedRequestId)
            || ($data['statusUrl'] ?? null) !== '/v1/incorporaciones/'.$data['requestId']
            || !is_string($data['updatedAt'] ?? null) || !preg_match('/T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $data['updatedAt'])
            || (isset($data['person_id']) && !IncorporationJson::isUuid($data['person_id']))
            || (($data['status'] ?? null) === 'COMPLETED' && empty($data['person_id']))
            || (isset($data['account_ref']) && (!is_string($data['account_ref']) || strlen($data['account_ref']) > 200))
            || (isset($data['action']) && (!is_string($data['action']) || !preg_match('/^[A-Za-z0-9_.:-]{1,100}$/D', $data['action'])))) {
            throw new IncorporationException('INVALID_RESPONSE');
        }
        new \DateTimeImmutable($data['updatedAt']);
        // Do not persist arbitrary attributes, tokens, LDAP references or OIDC subjects.
        return array_intersect_key($data, array_flip(['requestId', 'status', 'statusUrl', 'correlationId', 'updatedAt', 'person_id', 'account_ref', 'action']));
    }
}
