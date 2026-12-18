<?php
declare(strict_types=1);

namespace App\Integration\Incorporation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class IncorporationStore
{
    private const TABLE = 'personal.tbd_incorporacion_institucional';

    public function __construct(private readonly Connection $db) {}

    public function find(int $personaId): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE persona_id = ?', [$personaId]);
        if (!$row) return null;
        $row['payload'] = json_decode($row['payload'], true, 32, JSON_THROW_ON_ERROR);
        return $row;
    }

    public function prepare(int $personaId, int $actorId, string $displayName, bool $requiresAccount, ?array $accountEvidence = null, ?string $verifiedEvidenceRef = null): array
    {
        // Serialize double clicks/parallel tabs on the existing person, before any network I/O.
        return $this->db->transactional(function () use ($personaId, $actorId, $displayName, $requiresAccount, $accountEvidence, $verifiedEvidenceRef): array {
            if (!$this->db->fetchOne('SELECT id FROM personal.tbd_persona WHERE id = ? FOR UPDATE', [$personaId])) {
                throw new IncorporationException('LOCAL_PERSON_NOT_FOUND');
            }
            if ($existing = $this->find($personaId)) {
                if ($existing['payload']['requires_account'] !== $requiresAccount) {
                    throw new IncorporationException('INTENT_ALREADY_EXISTS');
                }
                return $existing;
            }
            if (!$requiresAccount && $accountEvidence !== null) throw new IncorporationException('INVALID_ACCOUNT_EVIDENCE');
            if ($verifiedEvidenceRef !== null && (!$requiresAccount || $accountEvidence === null)) throw new IncorporationException('INVALID_ACCOUNT_EVIDENCE');
            if ($accountEvidence !== null) {
                $keys = array_keys($accountEvidence); sort($keys);
                $verified = $accountEvidence['verified_attributes'] ?? null;
                if ($keys !== ['email','family_name','given_name','organization_ref','verified_attributes']
                    || !is_string($accountEvidence['given_name']) || trim($accountEvidence['given_name']) === '' || mb_strlen($accountEvidence['given_name']) > 128
                    || !is_string($accountEvidence['family_name']) || trim($accountEvidence['family_name']) === '' || mb_strlen($accountEvidence['family_name']) > 255
                    || !is_string($accountEvidence['email']) || strlen($accountEvidence['email']) > 254 || filter_var($accountEvidence['email'], FILTER_VALIDATE_EMAIL) === false
                    || ($accountEvidence['organization_ref'] !== null && (!is_string($accountEvidence['organization_ref']) || mb_strlen($accountEvidence['organization_ref']) > 255))
                    || !is_array($verified) || !array_is_list($verified)
                    || count($verified) > 3 || count(array_filter($verified, 'is_string')) !== count($verified)
                    || count(array_unique($verified)) !== count($verified)
                    || array_diff($verified, ['givenName','familyName','email'])) {
                    throw new IncorporationException('INVALID_ACCOUNT_EVIDENCE');
                }
                // A self-declaration cannot satisfy the institutional verification standard.
                if ($verified !== []) {
                    if ($verified !== ['familyName','givenName'] || !$verifiedEvidenceRef || !$this->db->fetchOne('SELECT evidence_ref FROM personal.tbd_incorporacion_verificacion WHERE evidence_ref=? AND persona_id=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL FOR UPDATE',[$verifiedEvidenceRef,$personaId,$accountEvidence['given_name'],$accountEvidence['family_name'],$accountEvidence['email']])) throw new IncorporationException('ATTRIBUTE_VERIFICATION_UNAVAILABLE');
                } elseif ($verifiedEvidenceRef !== null) throw new IncorporationException('INVALID_ACCOUNT_EVIDENCE');
                $accountEvidence['given_name'] = trim($accountEvidence['given_name']);
                $accountEvidence['family_name'] = trim($accountEvidence['family_name']);
                sort($accountEvidence['verified_attributes']);
            }
            $reference = IncorporationJson::uuid();
            $evidence = $verifiedEvidenceRef ?? IncorporationJson::uuid();
            $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.uP');
            $payload = [
                'source' => ['system' => 'sgu', 'entity' => 'persona', 'external_id' => $reference],
                'display_name' => $displayName,
                'provenance' => ['system' => 'sgu', 'evidence_ref' => $evidence, 'observed_at' => $now],
                'purpose' => 'institutional_incorporation', 'requires_account' => $requiresAccount,
            ];
            if ($accountEvidence !== null) $payload['account_evidence'] = $accountEvidence;
            $this->db->insert(self::TABLE, [
                'persona_id' => $personaId, 'source_ref' => $reference,
                'idempotency_key' => IncorporationJson::uuid(), 'evidence_ref' => $evidence,
                'payload' => IncorporationJson::encode($payload), 'created_by' => $actorId,
                'created_at' => $now, 'correlation_id' => IncorporationJson::uuid(),
                'history' => json_encode([['at' => $now, 'actor' => $actorId, 'event' => 'PREPARED']], JSON_THROW_ON_ERROR),
            ]);
            return $this->find($personaId);
        });
    }

    public function attempt(int $personaId, int $actorId, string $operation): void
    {
        $this->db->transactional(function () use ($personaId, $actorId, $operation): void {
            $this->db->fetchOne('SELECT persona_id FROM '.self::TABLE.' WHERE persona_id=? FOR UPDATE', [$personaId]);
            $row = $this->find($personaId);
            if (!$row) throw new IncorporationException('LOCAL_REQUEST_NOT_FOUND');
            $this->db->executeStatement('UPDATE '.self::TABLE.' SET attempt_count=attempt_count+1, last_attempt_at=CURRENT_TIMESTAMP, history=? WHERE persona_id=?', [
                $this->history($row, $actorId, 'ATTEMPT', ['operation' => $operation]), $personaId,
            ]);
        });
    }

    public function prepareContactChallenge(int $personaId): array
    {
        return $this->db->transactional(function() use ($personaId): array {
            $this->db->fetchOne('SELECT persona_id FROM '.self::TABLE.' WHERE persona_id=? FOR UPDATE',[$personaId]);
            $row=$this->find($personaId);
            if (!$row || !$row['request_id'] || empty($row['payload']['requires_account']) || empty($row['payload']['account_evidence'])) throw new IncorporationException('CONTACT_CHALLENGE_NOT_AVAILABLE');
            if (in_array($row['status'],['COMPLETED','REJECTED','FAILED'],true)) throw new IncorporationException('CONTACT_CHALLENGE_NOT_AVAILABLE');
            if (empty($row['contact_idempotency_key'])) $this->db->update(self::TABLE,['contact_idempotency_key'=>IncorporationJson::uuid()],['persona_id'=>$personaId]);
            return $this->find($personaId);
        });
    }

    public function saveContactChallenge(int $personaId, array $result): void
    {
        $this->db->transactional(function() use ($personaId,$result): void {
            $row=$this->db->fetchAssociative('SELECT contact_challenge_id,contact_delivery_status FROM '.self::TABLE.' WHERE persona_id=? FOR UPDATE',[$personaId]);
            if (!$row || ($row['contact_challenge_id'] && $row['contact_challenge_id']!==$result['challengeId'])) throw new IncorporationException('RESULT_CONFLICT');
            if (in_array($row['contact_delivery_status'],['ACCEPTED_BY_RELAY','DELIVERY_UNCERTAIN'],true) && $result['deliveryStatus']==='DISPATCHING') return;
            $this->db->update(self::TABLE,['contact_challenge_id'=>$result['challengeId'],'contact_delivery_status'=>$result['deliveryStatus'],'contact_expires_at'=>$result['expiresAt'],'contact_last_error'=>null],['persona_id'=>$personaId]);
        });
    }

    public function contactChallengeError(int $personaId, string $reason): void
    {
        $this->db->executeStatement('UPDATE '.self::TABLE.' SET contact_last_error=? WHERE persona_id=? AND contact_challenge_id IS NULL',[$reason,$personaId]);
    }

    public function error(int $personaId, int $actorId, string $reason): void
    {
        $this->db->transactional(function () use ($personaId, $actorId, $reason): void {
            $this->db->fetchOne('SELECT persona_id FROM '.self::TABLE.' WHERE persona_id=? FOR UPDATE', [$personaId]);
            $row = $this->find($personaId);
            if (!$row) return;
            $this->db->update(self::TABLE, [
                'last_error' => $reason,
                'history' => $this->history($row, $actorId, 'ERROR', ['reason' => $reason]),
            ], ['persona_id' => $personaId]);
        });
    }

    public function apply(int $personaId, int $actorId, array $result): array
    {
        try {
            return $this->db->transactional(function () use ($personaId, $actorId, $result): array {
                $this->db->fetchOne('SELECT persona_id FROM '.self::TABLE.' WHERE persona_id=? FOR UPDATE', [$personaId]);
                $row = $this->find($personaId);
                if (!$row) throw new IncorporationException('LOCAL_REQUEST_NOT_FOUND');
                if (($row['request_id'] && $row['request_id'] !== $result['requestId'])
                    || ($row['person_id'] && isset($result['person_id']) && $row['person_id'] !== $result['person_id'])) {
                    throw new IncorporationException('RESULT_CONFLICT');
                }
                // A delayed parallel poll must not roll back a newer result or a resolved person_id.
                if ($row['remote_updated_at'] && new \DateTimeImmutable($row['remote_updated_at']) > new \DateTimeImmutable($result['updatedAt'])) return $row;
                if (in_array($row['status'], ['COMPLETED', 'REJECTED', 'FAILED'], true) && $row['status'] !== $result['status']) {
                    throw new IncorporationException('RESULT_CONFLICT');
                }
                $changes = [
                    'request_id' => $result['requestId'], 'status' => $result['status'],
                    'correlation_id' => $result['correlationId'], 'remote_updated_at' => $result['updatedAt'],
                    'person_id' => $result['person_id'] ?? $row['person_id'],
                    'account_ref' => $result['account_ref'] ?? $row['account_ref'],
                    'action' => $result['action'] ?? null, 'last_error' => null,
                ];
                if ($row['status'] !== $result['status'] || $row['person_id'] !== $changes['person_id']) {
                    $changes['history'] = $this->history($row, $actorId, 'STATUS', ['status' => $result['status']]);
                }
                $this->db->update(self::TABLE, $changes, ['persona_id' => $personaId]);
                return $this->find($personaId);
            });
        } catch (UniqueConstraintViolationException) {
            // Same registry identity cannot silently acquire a second local membership.
            throw new IncorporationException('LOCAL_IDENTITY_CONFLICT');
        }
    }

    private function history(array $row, int $actorId, string $event, array $extra): string
    {
        $history = json_decode($row['history'], true, 512, JSON_THROW_ON_ERROR);
        $history[] = ['at' => gmdate('c'), 'actor' => $actorId, 'event' => $event] + $extra;
        return json_encode($history, JSON_THROW_ON_ERROR);
    }
}
