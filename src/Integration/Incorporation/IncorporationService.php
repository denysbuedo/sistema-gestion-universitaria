<?php
declare(strict_types=1);

namespace App\Integration\Incorporation;

use App\Entity\Personal\Persona;

final class IncorporationService
{
    public function __construct(private readonly IncorporationStore $store, private readonly InteroperabilityIncorporationClient $client, private readonly ?IncorporationVerification $verification = null) {}

    public function isEnabled(): bool { return $this->client->isEnabled(); }

    public function find(int $personaId): ?array
    {
        $this->requireEnabled();
        return $this->store->find($personaId);
    }

    public function incorporate(Persona $persona, int $actorId, bool $requiresAccount, ?array $accountEvidence = null): array
    {
        $this->requireEnabled();
        $name = trim(implode(' ', array_filter([$persona->getPrimerNombre(), $persona->getSegundoNombre(), $persona->getPrimerApellido(), $persona->getSegundoApellido()], static fn ($part) => $part !== null && $part !== '')));
        if (!$persona->getActivo() || $name === '' || mb_strlen($name) > 200) throw new IncorporationException('LOCAL_PERSON_INVALID');
        $reference=null;
        if ($accountEvidence !== null && $this->verification !== null) {
            $given=trim(implode(' ',array_filter([$persona->getPrimerNombre(),$persona->getSegundoNombre()])));
            $family=trim(implode(' ',array_filter([$persona->getPrimerApellido(),$persona->getSegundoApellido()])));
            if (($accountEvidence['given_name']??null)===$given && ($accountEvidence['family_name']??null)===$family) {
                $reference=$this->verification->approvedEvidence((int)$persona->getId(),$actorId,$accountEvidence);
                if ($reference !== null) $accountEvidence['verified_attributes']=['familyName','givenName'];
            }
        }
        $record = $this->store->prepare((int) $persona->getId(), $actorId, $name, $requiresAccount, $accountEvidence, $reference);
        return $this->send($record, $actorId, false);
    }

    public function refresh(int $personaId, int $actorId): array
    {
        $this->requireEnabled();
        $record = $this->store->find($personaId);
        if (!$record || !$record['request_id']) throw new IncorporationException('STATUS_NOT_AVAILABLE');
        return $this->send($record, $actorId, true);
    }

    public function retry(int $personaId, int $actorId): array
    {
        $this->requireEnabled();
        $record = $this->store->find($personaId);
        if (!$record) throw new IncorporationException('LOCAL_REQUEST_NOT_FOUND');
        return $this->send($record, $actorId, false);
    }

    public function requestContactChallenge(int $personaId, int $actorId): array
    {
        $this->requireEnabled();
        $record=$this->store->find($personaId);
        $account=$record['payload']['account_evidence'] ?? null;
        if (!$record || !$account || ($account['verified_attributes'] ?? null)!==['familyName','givenName'] || !$this->verification || !$this->verification->availableForPerson($actorId,$personaId) || !$this->verification->proves($record['evidence_ref'],$personaId,$account)) throw new IncorporationException('CONTACT_CHALLENGE_NOT_AVAILABLE');
        $record=$this->store->prepareContactChallenge($personaId);
        if (!empty($record['contact_challenge_id']) && ($record['contact_delivery_status'] ?? null)!=='DISPATCHING') return $record;
        try {
            $result=$this->client->contactChallenge($record['request_id'],$record['contact_idempotency_key'],$record['correlation_id']);
            $this->store->saveContactChallenge($personaId,$result);
        } catch (IncorporationException $e) {
            $this->store->contactChallengeError($personaId,$e->reason);
            throw $e;
        }
        return $this->store->find($personaId);
    }

    private function send(array $record, int $actorId, bool $poll): array
    {
        if (!$poll && in_array($record['status'], ['COMPLETED', 'REJECTED', 'FAILED'], true)) return $record;
        // Preserve historical requests, but do not submit assertions unsupported by recoverable verification.
        if (!$poll && !empty($record['payload']['account_evidence']['verified_attributes']) && (($record['payload']['account_evidence']['verified_attributes'] !== ['familyName','givenName']) || !$this->verification || !$this->verification->proves($record['evidence_ref'],(int)$record['persona_id'],$record['payload']['account_evidence']))) throw new IncorporationException('ATTRIBUTE_VERIFICATION_UNAVAILABLE');
        $id = (int) $record['persona_id'];
        $this->store->attempt($id, $actorId, $poll ? 'STATUS' : 'SUBMIT');
        try {
            $result = $poll
                ? $this->client->status($record['request_id'], $record['correlation_id'])
                : $this->client->submit($record['payload'], $record['idempotency_key'], $record['correlation_id']);
            return $this->store->apply($id, $actorId, $result);
        } catch (IncorporationException $exception) {
            $this->store->error($id, $actorId, $exception->reason);
            throw $exception;
        }
    }

    private function requireEnabled(): void
    {
        if (!$this->isEnabled()) throw new IncorporationException('DISABLED');
    }
}
