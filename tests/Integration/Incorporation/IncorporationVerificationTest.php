<?php
declare(strict_types=1);
namespace App\Tests\Integration\Incorporation;
use App\Integration\Incorporation\IncorporationJson;
use App\Integration\Incorporation\IncorporationVerification;
use App\Integration\Incorporation\IncorporationStore;
use App\Integration\Notifications\InteroperabilityNotificationClient;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IncorporationVerificationTest extends KernelTestCase
{
    private $db; private IncorporationVerification $service; private string $secret; private int $person;
    protected function setUp(): void
    {
        self::bootKernel(); $this->db=self::getContainer()->get('doctrine')->getConnection();
        self::assertSame('gestion_universitaria_test',$this->db->fetchOne('SELECT current_database()'));
        $this->db->setNestTransactionsWithSavepoints(true);$this->db->beginTransaction();
        require_once dirname(__DIR__,3).'/migrations/Version20261218120000.php';
        if (!$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')")) {
            $m=new \DoctrineMigrations\Version20261218120000($this->db,new NullLogger());$m->up(new Schema());
            foreach($m->getSql() as $q) $this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        $this->person=(int)$this->db->fetchOne('SELECT id FROM personal.tbd_persona ORDER BY id LIMIT 1');
        require_once dirname(__DIR__,3).'/migrations/Version20261206090000.php';
        if (!$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_institucional')")) {
            $m=new \DoctrineMigrations\Version20261206090000($this->db,new NullLogger());$m->up(new Schema());
            foreach($m->getSql() as $q) $this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_institucional WHERE persona_id=?',[$this->person]);
        $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_verificacion WHERE persona_id=?',[$this->person]);
        $notifications=new InteroperabilityNotificationClient(new MockHttpClient(),false,'','','','','','');
        $this->secret=str_repeat('x',40);
        $this->service=new IncorporationVerification($this->db,$notifications,'12','documento-aceptado','https://sgu.example.invalid',$this->secret);
    }
    protected function tearDown(): void { if ($this->db->isTransactionActive()) $this->db->rollBack();parent::tearDown(); }
    public function testSingleUseExpiryAttemptsAndExactValues(): void
    {
        [$ref,$challenge]=$this->fixture();$values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid'];
        self::assertFalse($this->service->consume($challenge,'00000000'));
        self::assertNull($this->service->approvedEvidence($this->person,12,$values));
        self::assertTrue($this->service->consume($challenge,'12345678'));
        self::assertFalse($this->service->consume($challenge,'12345678'));
        self::assertSame($ref,$this->service->approvedEvidence($this->person,12,$values));
        self::assertNull($this->service->approvedEvidence($this->person,99,$values));
        self::assertNull($this->service->approvedEvidence($this->person,12,array_replace($values,['email'=>'otra@example.invalid'])));
        self::assertTrue($this->service->proves($ref,$this->person,$values));
        $this->db->executeStatement("UPDATE personal.tbd_incorporacion_verificacion SET email_verified_at=CURRENT_TIMESTAMP - INTERVAL '31 days' WHERE evidence_ref=?",[$ref]);
        self::assertNull($this->service->approvedEvidence($this->person,12,$values));
    }
    public function testExpiredAndLockedCodesNeverVerify(): void
    {
        [$ref,$challenge]=$this->fixture();
        for($i=0;$i<5;$i++) self::assertFalse($this->service->consume($challenge,'00000000'));
        self::assertFalse($this->service->consume($challenge,'12345678'));
        $this->db->executeStatement("UPDATE personal.tbd_incorporacion_verificacion SET challenge_attempts=0,challenge_expires_at=CURRENT_TIMESTAMP - INTERVAL '1 second' WHERE evidence_ref=?",[$ref]);
        self::assertFalse($this->service->consume($challenge,'12345678'));
    }
    public function testSendAndConfirmWithAuthorizedOperator(): void
    {
        $message=null;$token='e30.'.rtrim(strtr(base64_encode(json_encode(['aud'=>'mes-api','realm_access'=>['roles'=>['notification-sender']]])),'+/','-_'),'=').'.signature';
        $http=new MockHttpClient(function($method,$url,$options)use(&$message,$token){
            if (str_contains($url,'/token')) return new MockResponse(json_encode(['access_token'=>$token,'expires_in'=>60]),['http_code'=>200]);
            $message=json_decode($options['body'],true,512,JSON_THROW_ON_ERROR);
            return new MockResponse('{"status":"accepted_by_relay"}',['http_code'=>202]);
        });
        $notifier=new InteroperabilityNotificationClient($http,true,'https://example.invalid/token','sgu','secret','https://example.invalid/email','mes-api','notification-sender');
        $service=new IncorporationVerification($this->db,$notifier,'12','documento-aceptado','https://sgu.example.invalid',$this->secret);
        $ref=$service->begin($this->person,12,'Ana','Prueba','ana@example.invalid','registro-protegido-1');
        self::assertSame('ana@example.invalid',$message['recipient']);
        self::assertSame(1,preg_match('~/incorporacion/verificar-correo/([a-f0-9-]+).*código de un solo uso: ([0-9]{8})~u',$message['text_body'],$matches));
        self::assertTrue($service->consume($matches[1],$matches[2]));
        $evidence=$service->latest($this->person);
        self::assertSame($ref,$evidence['evidence_ref']);self::assertSame('registro-protegido-1',$evidence['source_ref']);
        self::assertNotEmpty($evidence['email_verified_at']);
        self::assertArrayNotHasKey('challenge_hash',$evidence);
        $values=['given_name'=>'Ana','family_name'=>'Prueba','email'=>'ana@example.invalid','organization_ref'=>null,'verified_attributes'=>['email','familyName','givenName']];
        $record=(new IncorporationStore($this->db))->prepare($this->person,12,'Ana Prueba',true,$values,$ref);
        self::assertSame($ref,$record['payload']['provenance']['evidence_ref']);
        self::assertEquals($values,$record['payload']['account_evidence']);
    }
    private function fixture(): array
    {
        $ref=IncorporationJson::uuid();$challenge=IncorporationJson::uuid();
        $this->db->executeStatement("INSERT INTO personal.tbd_incorporacion_verificacion (evidence_ref,persona_id,actor_id,source_type,source_ref,given_name,family_name,email,identity_checked_at,contact_authorized_at,challenge_id,challenge_hash,challenge_expires_at) VALUES (?,?,12,'documento-aceptado','referencia-protegida','Ana','Prueba','ana@example.invalid',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,?,?,CURRENT_TIMESTAMP + INTERVAL '10 minutes')",[$ref,$this->person,$challenge,hash_hmac('sha256',$challenge.':12345678',$this->secret)]);
        return [$ref,$challenge];
    }
}
