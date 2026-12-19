<?php
declare(strict_types=1);
namespace App\Integration\Incorporation;
use Doctrine\DBAL\Connection;
use App\Repository\Personal\PersonaRepository;
use App\Services\PersonaInstitutionResolver;

/** Cotejo documental protegido; Plataforma es responsable de verificar el correo. */
final class IncorporationVerification
{
    private const TABLE='personal.tbd_incorporacion_verificacion';
    private const DOCUMENT_TYPES=['CARNET_IDENTIDAD'=>'Carné de identidad vigente (personas cubanas)','PASAPORTE'=>'Pasaporte vigente (personas extranjeras)'];
    public function __construct(private readonly Connection $db, private readonly PersonaRepository $people, private readonly PersonaInstitutionResolver $institutions, private readonly string $verificationSource) {}
    public function availableFor(int $actor): bool
    {
        if ($actor<=0 || $this->documentTypes()===[]) return false;
        return (bool)$this->db->fetchOne("SELECT 1 FROM seguridad.tbd_usuario u JOIN seguridad.tbr_user_rol ur ON ur.user_id=u.id JOIN seguridad.tbd_rol r ON r.id=ur.rol_id JOIN seguridad.tbr_rol_funcionalidad rf ON rf.rol_id=r.id JOIN seguridad.tbd_funcionalidad f ON f.id=rf.funcionalidad_id WHERE u.id=? AND u.activo=true AND r.activo=true AND r.role_key='ROL_COTEJO_IDENTIDAD' AND f.activo=true AND f.role_key='ROLE_COTEJAR_IDENTIDAD' LIMIT 1",[$actor]);
    }
    public function documentTypes(): array
    {
        $codes=array_values(array_unique(array_filter(array_map('trim',explode(',',$this->verificationSource)),static fn(string $value): bool => $value!=='')));
        if (!$codes || array_diff($codes,array_keys(self::DOCUMENT_TYPES))) return [];
        return array_intersect_key(self::DOCUMENT_TYPES,array_flip($codes));
    }
    public function availableForPerson(int $actor,int $person): bool
    {
        if (!$this->availableFor($actor)) return false;
        $operator=$this->people->findOneBy(['usuario'=>$actor]);$target=$this->people->find($person);
        if (!$operator || !$operator->getActivo() || !$target || !$target->getActivo()) return false;
        $own=$this->institutions->resolve($operator);$other=$this->institutions->resolve($target);
        return $own !== null && $other !== null && $own->getActivo() && $other->getActivo() && $own->getId()===$other->getId();
    }
    public function begin(int $person,int $actor,string $given,string $family,string $email,string $sourceRef,string $sourceType): string
    {
        if (!$this->availableForPerson($actor,$person)) throw new IncorporationException('VERIFICATION_NOT_AUTHORIZED');
        $given=trim($given);$family=trim($family);$email=trim($email);$sourceRef=trim($sourceRef);
        if (!array_key_exists($sourceType,$this->documentTypes()) || $person<=0 || $given==='' || mb_strlen($given)>128 || $family==='' || mb_strlen($family)>255 || strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL) || $sourceRef==='' || mb_strlen($sourceRef)>255) throw new IncorporationException('VERIFICATION_INVALID_DATA');
        $evidence=IncorporationJson::uuid();
        return $this->db->transactional(function() use($person,$actor,$given,$family,$email,$sourceRef,$sourceType,$evidence): string {
            if (!$this->db->fetchOne('SELECT id FROM personal.tbd_persona WHERE id=? FOR UPDATE',[$person])) throw new IncorporationException('LOCAL_PERSON_NOT_FOUND');
            if ($this->db->fetchOne('SELECT 1 FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$person])) throw new IncorporationException('INTENT_ALREADY_EXISTS');
            $this->db->executeStatement('UPDATE '.self::TABLE.' SET revoked_at=CURRENT_TIMESTAMP,challenge_hash=NULL WHERE persona_id=? AND revoked_at IS NULL',[$person]);
            $this->db->executeStatement('INSERT INTO '.self::TABLE.' (evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at) VALUES (?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)',[$evidence,$person,$actor,$sourceType,$sourceRef,$given,$family,$email]);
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
        if (!$this->availableForPerson($actor,$person)) return null;
        $row=$this->db->fetchAssociative('SELECT evidence_ref,actor_id,source_type FROM '.self::TABLE.' WHERE persona_id=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL ORDER BY created_at DESC LIMIT 1',[$person,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && array_key_exists($row['source_type'],$this->documentTypes()) && $this->availableFor((int)$row['actor_id']) ? $row['evidence_ref'] : null;
    }
    public function proves(string $reference,int $person,array $values): bool
    {
        if (!IncorporationJson::isUuid($reference) || !$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')")) return false;
        $row=$this->db->fetchAssociative('SELECT actor_id,source_type FROM '.self::TABLE.' WHERE evidence_ref=? AND persona_id=? AND given_name=? AND family_name=? AND email=? AND revoked_at IS NULL',[$reference,$person,$values['given_name'],$values['family_name'],$values['email']]);
        return $row && array_key_exists($row['source_type'],$this->documentTypes()) && $this->availableFor((int)$row['actor_id']);
    }
}
