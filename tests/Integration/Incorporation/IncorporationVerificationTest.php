<?php
declare(strict_types=1);
namespace App\Tests\Integration\Incorporation;
use App\Integration\Incorporation\{IncorporationJson,IncorporationException,IncorporationService,IncorporationStore,IncorporationVerification,InteroperabilityIncorporationClient};
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpClient\Exception\TransportException;
use App\Entity\Personal\Persona;
use App\Services\PersonaInstitutionResolver;
use Doctrine\ORM\EntityManagerInterface;
use App\Repository\Personal\PersonaRepository;
final class IncorporationVerificationTest extends KernelTestCase
{
    private $db;private int $person;private int $actor;private IncorporationVerification $verification;private IncorporationStore $store;private string $keyFile;
    protected function setUp(): void
    {
        self::bootKernel();$this->db=self::getContainer()->get('doctrine')->getConnection();self::assertSame('gestion_universitaria_test',$this->db->fetchOne('SELECT current_database()'));
        $this->db->setNestTransactionsWithSavepoints(true);$this->db->beginTransaction();
        if (!$this->db->fetchOne("SELECT id FROM seguridad.tbd_modulo WHERE module_key='MODULE_PERSON'")) $this->db->executeStatement("INSERT INTO seguridad.tbd_modulo (id,nombre,module_key,activo,creado,actualizado) VALUES (nextval('seguridad.tbd_modulo_id_seq'),'Personal de prueba','MODULE_PERSON',true,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)");
        if (!$this->db->fetchOne("SELECT id FROM seguridad.tbd_funcionalidad WHERE role_key='ROLE_GEST_PERSON'")) $this->db->executeStatement("INSERT INTO seguridad.tbd_funcionalidad (id,modulo_id,nombre,role_key,activo,creado,actualizado) SELECT nextval('seguridad.tbd_funcionalidad_id_seq'),id,'Directorio de prueba','ROLE_GEST_PERSON',true,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP FROM seguridad.tbd_modulo WHERE module_key='MODULE_PERSON'");
        foreach(['20261206090000','20261218120000','20261218130000','20261218140000'] as $version) {
            $class='DoctrineMigrations\\Version'.$version;require_once dirname(__DIR__,3).'/migrations/Version'.$version.'.php';
            if (($version==='20261206090000' && $this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_institucional')")) || ($version==='20261218120000' && $this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')"))) continue;
            if ($version==='20261218130000' && $this->db->fetchOne("SELECT 1 FROM information_schema.columns WHERE table_schema='personal' AND table_name='tbd_incorporacion_institucional' AND column_name='contact_idempotency_key'")) continue;
            $m=new $class($this->db,new NullLogger());$m->up(new Schema());foreach($m->getSql() as $q)$this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        $entityId=(int)$this->db->fetchOne('SELECT id FROM estructura.tbd_estructura ORDER BY id LIMIT 1');
        $this->db->executeStatement('UPDATE estructura.tbd_estructura SET activo=true,es_entidad=true WHERE id=?',[$entityId]);
        $this->db->executeStatement('UPDATE personal.tbd_persona SET activo=true,entidad_id=? WHERE id=(SELECT id FROM personal.tbd_persona WHERE usuario_id IS NOT NULL ORDER BY id LIMIT 1)',[$entityId]);
        $em=self::getContainer()->get(EntityManagerInterface::class);$people=self::getContainer()->get(PersonaRepository::class);$resolver=new PersonaInstitutionResolver();
        $this->person=0;$this->actor=0;
        foreach($people->findBy(['activo'=>true]) as $person) {
            $user=$person->getUsuario();$entity=$resolver->resolve($person);
            if ($user && $user->getActivo() && $entity && $entity->getActivo()) {$this->person=(int)$person->getId();$this->actor=(int)$user->getId();break;}
        }
        self::assertGreaterThan(0,$this->actor,'Se requiere una persona activa vinculada a una entidad de prueba.');
        $role=(int)$this->db->fetchOne("SELECT id FROM seguridad.tbd_rol WHERE role_key='ROL_COTEJO_IDENTIDAD'");
        $this->db->executeStatement('DELETE FROM seguridad.tbr_user_rol WHERE user_id=? AND rol_id=?',[$this->actor,$role]);
        $this->db->insert('seguridad.tbr_user_rol',['user_id'=>$this->actor,'rol_id'=>$role]);
        $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$this->person]);$this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_verificacion WHERE persona_id=?',[$this->person]);
        $this->verification=new IncorporationVerification($this->db,$people,$resolver,'CARNET_IDENTIDAD,PASAPORTE');$this->store=new IncorporationStore($this->db);
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);openssl_pkey_export($key,$pem);$this->keyFile=tempnam(sys_get_temp_dir(),'sgu-inc-');file_put_contents($this->keyFile,$pem);chmod($this->keyFile,0600);
    }
    protected function tearDown(): void {if($this->db->isTransactionActive())$this->db->rollBack();if(isset($this->keyFile))unlink($this->keyFile);parent::tearDown();}
    public function testOnlyApprovedDocumentTypesCanBeRecorded(): void
    {
        self::assertSame(['CARNET_IDENTIDAD','PASAPORTE'],array_keys($this->verification->documentTypes()));
        try {$this->verification->begin($this->person,$this->actor,'Ana','Prueba','ana@example.invalid','doc','OTRO');self::fail();}
        catch(IncorporationException $e){self::assertSame('VERIFICATION_INVALID_DATA',$e->reason);}
        self::assertNull($this->verification->latest($this->person));
        $ref=$this->verification->begin($this->person,$this->actor,'Ana','Prueba','ana@example.invalid','doc','PASAPORTE');
        self::assertSame('PASAPORTE',$this->verification->latest($this->person)['source_type']);
        self::assertSame($ref,$this->verification->latest($this->person)['evidence_ref']);
    }
    public function testAdministratorNeedsExplicitCotejoRole(): void
    {
        $role=(int)$this->db->fetchOne("SELECT id FROM seguridad.tbd_rol WHERE role_key='ROL_COTEJO_IDENTIDAD'");
        self::assertSame(['ROLE_COTEJAR_IDENTIDAD'],$this->db->fetchFirstColumn('SELECT f.role_key FROM seguridad.tbr_rol_funcionalidad rf JOIN seguridad.tbd_funcionalidad f ON f.id=rf.funcionalidad_id WHERE rf.rol_id=?',[$role]));
        $this->db->executeStatement("UPDATE seguridad.tbd_usuario SET role='ROLE_ADMIN' WHERE id=?",[$this->actor]);
        $this->db->executeStatement('DELETE FROM seguridad.tbr_user_rol WHERE user_id=? AND rol_id=?',[$this->actor,$role]);
        self::assertFalse($this->verification->availableForPerson($this->actor,$this->person));
        $this->db->insert('seguridad.tbr_user_rol',['user_id'=>$this->actor,'rol_id'=>$role]);
        self::assertTrue($this->verification->availableForPerson($this->actor,$this->person));
        $this->db->executeStatement('UPDATE seguridad.tbd_rol SET activo=false WHERE id=?',[$role]);
        self::assertFalse($this->verification->availableForPerson($this->actor,$this->person));
    }
    public function testRoleCannotVerifyAnotherInstitution(): void
    {
        $entity=$this->db->fetchAssociative('SELECT * FROM estructura.tbd_estructura ORDER BY id LIMIT 1');
        $entity['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM estructura.tbd_estructura');$entity['nombre']='Entidad ficticia para cotejo';$entity['siglas']=null;$entity['activo']=true;$entity['es_entidad']=true;
        foreach($entity as &$value) if(is_bool($value)) $value=$value?'true':'false'; unset($value);
        $this->db->insert('estructura.tbd_estructura',$entity);
        $user=$this->db->fetchAssociative('SELECT * FROM seguridad.tbd_usuario WHERE id=?',[$this->actor]);
        $user['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM seguridad.tbd_usuario');$user['email']='otra-institucion@example.invalid';$user['oidc_issuer']=null;$user['oidc_subject']=null;
        foreach($user as &$value) if(is_bool($value)) $value=$value?'true':'false'; unset($value);$this->db->insert('seguridad.tbd_usuario',$user);
        $person=$this->db->fetchAssociative('SELECT * FROM personal.tbd_persona WHERE id=?',[$this->person]);
        $person['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM personal.tbd_persona');$person['usuario_id']=$user['id'];$person['entidad_id']=$entity['id'];$person['carnet_identidad']='99977733355';$person['numero_serie_carnet_identidad']=null;
        foreach($person as &$value) if(is_bool($value)) $value=$value?'true':'false'; unset($value);
        $this->db->insert('personal.tbd_persona',$person);
        self::assertFalse($this->verification->availableForPerson($this->actor,$person['id']));
        $this->expectException(IncorporationException::class);
        $this->verification->begin($person['id'],$this->actor,'Ana','Prueba','ana@example.invalid','doc','CARNET_IDENTIDAD');
    }
    public function testDocumentaryEvidenceIsScopedAndDoesNotAssertEmail(): void
    {
        $ref=$this->verification->begin($this->person,$this->actor,'Ana','Prueba','ana@example.invalid','registro-protegido-1','CARNET_IDENTIDAD');
        $values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid','organization_ref'=>null,'verified_attributes'=>['familyName','givenName']];
        self::assertSame($ref,$this->verification->approvedEvidence($this->person,$this->actor,$values));
        self::assertNull($this->verification->approvedEvidence($this->person,0,$values));
        self::assertNull($this->verification->approvedEvidence($this->person,$this->actor,array_replace($values,['email'=>'otra@example.invalid'])));
        $record=$this->store->prepare($this->person,$this->actor,'Ana Prueba',true,$values,$ref);
        self::assertSame($ref,$record['payload']['provenance']['evidence_ref']);self::assertNotContains('email',$record['payload']['account_evidence']['verified_attributes']);
        self::assertSame('registro-protegido-1',$this->verification->latest($this->person)['source_ref']);
        self::assertSame('CARNET_IDENTIDAD',$this->verification->latest($this->person)['source_type']);
    }
    public function testChallengeKeySurvivesTimeoutAndNoAutomaticResend(): void
    {
        $ref=$this->verification->begin($this->person,$this->actor,'Ana','Prueba','ana@example.invalid','doc-1','PASAPORTE');
        $values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid','organization_ref'=>null,'verified_attributes'=>['familyName','givenName']];
        $record=$this->store->prepare($this->person,$this->actor,'Ana Prueba',true,$values,$ref);$request=IncorporationJson::uuid();
        $this->store->apply($this->person,$this->actor,['requestId'=>$request,'status'=>'PENDING_ACCOUNT','correlationId'=>$record['correlation_id'],'updatedAt'=>'2026-12-18T12:00:00Z']);
        $calls=[];$challenge=IncorporationJson::uuid();
        $http=new MockHttpClient(function($method,$url,$options)use(&$calls,$challenge){$calls[]=$options;if(count($calls)===1)throw new TransportException('sensitive');return new MockResponse(json_encode(['challengeId'=>$challenge,'deliveryStatus'=>'DELIVERY_UNCERTAIN','expiresAt'=>'2026-12-18T12:10:00Z']),['http_code'=>202]);});
        $client=new InteroperabilityIncorporationClient($http,true,'https://interop.example','sgu','mes-incorporation-api','test',$this->keyFile);
        $service=new IncorporationService($this->store,$client,$this->verification);
        try {$service->requestContactChallenge($this->person,$this->actor);self::fail();}catch(IncorporationException $e){self::assertSame('TRANSPORT_OR_RESPONSE',$e->reason);}
        $saved=$this->store->find($this->person);self::assertNotEmpty($saved['contact_idempotency_key']);self::assertCount(1,$calls);
        $result=$service->requestContactChallenge($this->person,$this->actor);self::assertSame('DELIVERY_UNCERTAIN',$result['contact_delivery_status']);
        self::assertSame($calls[0]['normalized_headers']['idempotency-key'],$calls[1]['normalized_headers']['idempotency-key']);
        $service->requestContactChallenge($this->person,$this->actor);self::assertCount(2,$calls);
    }
}
