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
final class IncorporationVerificationTest extends KernelTestCase
{
    private $db;private int $person;private IncorporationVerification $verification;private IncorporationStore $store;private string $keyFile;
    protected function setUp(): void
    {
        self::bootKernel();$this->db=self::getContainer()->get('doctrine')->getConnection();self::assertSame('gestion_universitaria_test',$this->db->fetchOne('SELECT current_database()'));
        $this->db->setNestTransactionsWithSavepoints(true);$this->db->beginTransaction();
        foreach(['20261206090000','20261218120000','20261218130000'] as $version) {
            $class='DoctrineMigrations\\Version'.$version;require_once dirname(__DIR__,3).'/migrations/Version'.$version.'.php';
            if (($version==='20261206090000' && $this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_institucional')")) || ($version==='20261218120000' && $this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')"))) continue;
            if ($version==='20261218130000' && $this->db->fetchOne("SELECT 1 FROM information_schema.columns WHERE table_schema='personal' AND table_name='tbd_incorporacion_institucional' AND column_name='contact_idempotency_key'")) continue;
            $m=new $class($this->db,new NullLogger());$m->up(new Schema());foreach($m->getSql() as $q)$this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        $this->person=(int)$this->db->fetchOne('SELECT id FROM personal.tbd_persona ORDER BY id LIMIT 1');
        $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$this->person]);$this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_verificacion WHERE persona_id=?',[$this->person]);
        $this->verification=new IncorporationVerification($this->db,'12','documento-aceptado');$this->store=new IncorporationStore($this->db);
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);openssl_pkey_export($key,$pem);$this->keyFile=tempnam(sys_get_temp_dir(),'sgu-inc-');file_put_contents($this->keyFile,$pem);chmod($this->keyFile,0600);
    }
    protected function tearDown(): void {if($this->db->isTransactionActive())$this->db->rollBack();if(isset($this->keyFile))unlink($this->keyFile);parent::tearDown();}
    public function testDocumentaryEvidenceIsScopedAndDoesNotAssertEmail(): void
    {
        $ref=$this->verification->begin($this->person,12,'Ana','Prueba','ana@example.invalid','registro-protegido-1');
        $values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid','organization_ref'=>null,'verified_attributes'=>['familyName','givenName']];
        self::assertSame($ref,$this->verification->approvedEvidence($this->person,12,$values));
        self::assertNull($this->verification->approvedEvidence($this->person,99,$values));
        self::assertNull($this->verification->approvedEvidence($this->person,12,array_replace($values,['email'=>'otra@example.invalid'])));
        $record=$this->store->prepare($this->person,12,'Ana Prueba',true,$values,$ref);
        self::assertSame($ref,$record['payload']['provenance']['evidence_ref']);self::assertNotContains('email',$record['payload']['account_evidence']['verified_attributes']);
        self::assertSame('registro-protegido-1',$this->verification->latest($this->person)['source_ref']);
    }
    public function testChallengeKeySurvivesTimeoutAndNoAutomaticResend(): void
    {
        $ref=$this->verification->begin($this->person,12,'Ana','Prueba','ana@example.invalid','doc-1');
        $values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid','organization_ref'=>null,'verified_attributes'=>['familyName','givenName']];
        $record=$this->store->prepare($this->person,12,'Ana Prueba',true,$values,$ref);$request=IncorporationJson::uuid();
        $this->store->apply($this->person,12,['requestId'=>$request,'status'=>'PENDING_ACCOUNT','correlationId'=>$record['correlation_id'],'updatedAt'=>'2026-12-18T12:00:00Z']);
        $calls=[];$challenge=IncorporationJson::uuid();
        $http=new MockHttpClient(function($method,$url,$options)use(&$calls,$challenge){$calls[]=$options;if(count($calls)===1)throw new TransportException('sensitive');return new MockResponse(json_encode(['challengeId'=>$challenge,'deliveryStatus'=>'DELIVERY_UNCERTAIN','expiresAt'=>'2026-12-18T12:10:00Z']),['http_code'=>202]);});
        $client=new InteroperabilityIncorporationClient($http,true,'https://interop.example','sgu','mes-incorporation-api','test',$this->keyFile);
        $service=new IncorporationService($this->store,$client,$this->verification);
        try {$service->requestContactChallenge($this->person,12);self::fail();}catch(IncorporationException $e){self::assertSame('TRANSPORT_OR_RESPONSE',$e->reason);}
        $saved=$this->store->find($this->person);self::assertNotEmpty($saved['contact_idempotency_key']);self::assertCount(1,$calls);
        $result=$service->requestContactChallenge($this->person,12);self::assertSame('DELIVERY_UNCERTAIN',$result['contact_delivery_status']);
        self::assertSame($calls[0]['normalized_headers']['idempotency-key'],$calls[1]['normalized_headers']['idempotency-key']);
        $service->requestContactChallenge($this->person,12);self::assertCount(2,$calls);
    }
}
