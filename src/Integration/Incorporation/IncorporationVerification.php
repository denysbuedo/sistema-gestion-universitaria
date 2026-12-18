<?php
declare(strict_types=1);
namespace App\Integration\Incorporation;
use Doctrine\DBAL\Connection;

/** Cotejo documental protegido; Plataforma es responsable de verificar el correo. */
final class IncorporationVerification
{
    private const TABLE='personal.tbd_incorporacion_verificacion';
    public function __construct(private readonly Connection $db, private readonly string $verificationOperators, private readonly string $verificationSource) {}
    public function availableFor(int $actor): bool
    {
        return $actor>0 && in_array((string)$actor,array_map('trim',explode(',',$this->verificationOperators)),true) && trim($this->verificationSource)!=='';
    }
    public function begin(int $person,int $actor,string $given,string $family,string $email,string $sourceRef): string
    {
        if (!$this->availableFor($actor)) throw new IncorporationException('VERIFICATION_NOT_AUTHORIZED');
        $given=trim($given);$family=trim($family);$email=trim($email);$sourceRef=trim($sourceRef);
        if ($person<=0 || $given==='' || mb_strlen($given)>128 || $family==='' || mb_strlen($family)>255 || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $sourceRef==='' || mb_strlen($sourceRef)>255 || mb_strlen($this->verificationSource)>128) throw new IncorporationException('VERIFICATION_INVALID_DATA');
        $evidence=IncorporationJson::uuid();
        return $this->db->transactional(function() use($person,$actor,$given,$family,$email,$sourceRef,$evidence): string {
            if (!$this->db->fetchOne('SELECT id FROM personal.tbd_persona WHERE id=? FOR UPDATE',[$person])) throw new IncorporationException('LOCAL_PERSON_NOT_FOUND');
            if ($this->db->fetchOne('SELECT 1 FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$person])) throw new IncorporationException('INTENT_ALREADY_EXISTS');
            $this->db->executeStatement('UPDATE '.self::TABLE.' SET revoked_at=CURRENT_TIMESTAMP,challenge_hash=NULL WHERE persona_id=? AND revoked_at IS NULL',[$person]);
            $this->db->executeStatement('INSERT INTO '.self::TABLE.' (evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at) VALUES (?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)',[$evidence,$person,$actor,$this->verificationSource,$sourceRef,$given,$family,$email]);
            return $evidence;
        });
    }
    public function latest(int $person): ?array
    {
        $row=$this->db->fetchAssociative('SELECT evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at,revoked_at FROM '.self::TABLE.' WHERE persona_id=? ORDER BY created_at DESC LIMIT 1',[$person]);
        return $row ?: null;
    }
    public function approvedEvidence(int $person,int $actor,array $values): ?string
    {
        if (!$this->availableFor($actor)) return null;
        $row=$this->db->fetchAssociative('SELECT evidence_ref,actor_id FROM '.self::TABLE.' WHERE persona_id=? AND source_type=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 1',[$person,$this->verificationSource,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && $this->availableFor((int)$row['actor_id']) ? $row['evidence_ref'] : null;
    }
    public function proves(string $reference,int $person,array $values): bool
    {
        if (!IncorporationJson::isUuid($reference) || !$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')")) return false;
        $row=$this->db->fetchAssociative('SELECT actor_id FROM '.self::TABLE.' WHERE evidence_ref=? AND persona_id=? AND source_type=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL',[$reference,$person,$this->verificationSource,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && $this->availableFor((int)$row['actor_id']);
    }
}
