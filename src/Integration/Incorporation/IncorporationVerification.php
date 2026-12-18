<?php
declare(strict_types=1);
namespace App\Integration\Incorporation;

use App\Integration\Notifications\InteroperabilityNotificationClient;
use Doctrine\DBAL\Connection;

/** Evidence remains in SGU; challenge values never enter the evidence or application logs. */
final class IncorporationVerification
{
    private const TABLE = 'personal.tbd_incorporacion_verificacion';
    public function __construct(private readonly Connection $db, private readonly InteroperabilityNotificationClient $notifications,
        private readonly string $verificationOperators, private readonly string $verificationSource,
        private readonly string $verificationBaseUrl, private readonly string $verificationSecret) {}

    public function availableFor(int $actor): bool
    {
        return $actor > 0 && in_array((string)$actor, array_map('trim', explode(',', $this->verificationOperators)), true)
            && trim($this->verificationSource) !== '' && $this->validBaseUrl() && strlen($this->verificationSecret) >= 32;
    }

    public function begin(int $person, int $actor, string $given, string $family, string $email, string $sourceRef): string
    {
        if (!$this->availableFor($actor)) throw new IncorporationException('VERIFICATION_NOT_AUTHORIZED');
        $given=trim($given); $family=trim($family); $email=trim($email); $sourceRef=trim($sourceRef);
        if ($person <= 0 || $given === '' || mb_strlen($given)>128 || $family === '' || mb_strlen($family)>255 || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $sourceRef === '' || mb_strlen($sourceRef)>255) throw new IncorporationException('VERIFICATION_INVALID_DATA');
        $evidence=IncorporationJson::uuid(); $challenge=IncorporationJson::uuid();
        $code=str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT);
        $this->db->transactional(function() use($person,$actor,$given,$family,$email,$sourceRef,$evidence,$challenge,$code) {
            if (!$this->db->fetchOne('SELECT id FROM personal.tbd_persona WHERE id=? FOR UPDATE',[$person])) throw new IncorporationException('LOCAL_PERSON_NOT_FOUND');
            if ($this->db->fetchOne('SELECT 1 FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$person])) throw new IncorporationException('INTENT_ALREADY_EXISTS');
            $this->db->executeStatement('UPDATE '.self::TABLE.' SET revoked_at=CURRENT_TIMESTAMP, challenge_hash=NULL WHERE persona_id=? AND revoked_at IS NULL',[$person]);
            $this->db->executeStatement('INSERT INTO '.self::TABLE.' (evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at,challenge_id,challenge_hash,challenge_expires_at) VALUES (?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,?,?,CURRENT_TIMESTAMP + INTERVAL \'10 minutes\')',[$evidence,$person,$actor,$this->verificationSource,$sourceRef,$given,$family,$email,$challenge,$this->codeHash($challenge,$code)]);
        });
        try {
            $this->notifications->sendEmail($email,'Verificación de correo para SGU',"Para confirmar que controla este correo, abra ".$this->verificationBaseUrl."/incorporacion/verificar-correo/".$challenge." e introduzca este código de un solo uso: ".$code.". Caduca en 10 minutos. Si no solicitó la verificación, ignore este mensaje.");
        } catch (\Throwable) {
            // A timeout may mean the message was sent. Never retry automatically or expose its contents.
            throw new IncorporationException('VERIFICATION_DELIVERY_UNCONFIRMED');
        }
        return $evidence;
    }

    public function consume(string $challenge, string $code): bool
    {
        if (!IncorporationJson::isUuid($challenge) || !preg_match('/^[0-9]{8}$/D',$code)) return false;
        return $this->db->transactional(function() use($challenge,$code): bool {
            $row=$this->db->fetchAssociative('SELECT challenge_hash,challenge_attempts,revoked_at,email_verified_at,(challenge_expires_at > CURRENT_TIMESTAMP) AS current FROM '.self::TABLE.' WHERE challenge_id=? FOR UPDATE',[$challenge]);
            if (!$row || $row['revoked_at'] || $row['email_verified_at'] || !$row['challenge_hash'] || !in_array($row['current'],[true,1,'1','t'],true) || (int)$row['challenge_attempts']>=5) return false;
            if (!hash_equals($row['challenge_hash'],$this->codeHash($challenge,$code))) {
                $this->db->executeStatement('UPDATE '.self::TABLE.' SET challenge_attempts=challenge_attempts+1 WHERE challenge_id=?',[$challenge]);
                return false;
            }
            $this->db->executeStatement('UPDATE '.self::TABLE.' SET email_verified_at=CURRENT_TIMESTAMP, challenge_hash=NULL WHERE challenge_id=?',[$challenge]);
            return true;
        });
    }

    public function latest(int $person): ?array
    {
        $row=$this->db->fetchAssociative('SELECT evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at,email_verified_at,revoked_at FROM '.self::TABLE.' WHERE persona_id=? ORDER BY created_at DESC LIMIT 1',[$person]);
        return $row ?: null;
    }

    public function approvedEvidence(int $person, int $actor, array $values): ?string
    {
        if (!$this->availableFor($actor)) return null;
        $row=$this->db->fetchAssociative('SELECT evidence_ref,actor_id FROM '.self::TABLE.' WHERE persona_id=? AND source_type=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL AND email_verified_at IS NOT NULL AND email_verified_at >= CURRENT_TIMESTAMP - INTERVAL \'30 days\' ORDER BY created_at DESC LIMIT 1',[$person,$this->verificationSource,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && $this->availableFor((int)$row['actor_id']) ? $row['evidence_ref'] : null;
    }

    public function proves(string $reference, int $person, array $values): bool
    {
        if (!IncorporationJson::isUuid($reference) || !$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')")) return false;
        $row=$this->db->fetchAssociative('SELECT actor_id FROM '.self::TABLE.' WHERE evidence_ref=? AND persona_id=? AND source_type=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL AND email_verified_at IS NOT NULL AND email_verified_at >= CURRENT_TIMESTAMP - INTERVAL \'30 days\'',[$reference,$person,$this->verificationSource,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && $this->availableFor((int)$row['actor_id']);
    }

    private function codeHash(string $id,string $code): string { return hash_hmac('sha256',$id.':'.$code,$this->verificationSecret); }
    private function validBaseUrl(): bool { $url=parse_url($this->verificationBaseUrl); return is_array($url) && ($url['scheme']??'')==='https' && !empty($url['host']) && !isset($url['user']) && !isset($url['pass']) && empty($url['query']) && empty($url['fragment']) && empty($url['path']); }
}
