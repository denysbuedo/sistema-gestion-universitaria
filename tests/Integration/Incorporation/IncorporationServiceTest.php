<?php
declare(strict_types=1);

namespace App\Tests\Integration\Incorporation;

use App\Entity\Personal\Persona;
use App\Integration\Incorporation\IncorporationException;
use App\Integration\Incorporation\IncorporationJson;
use App\Integration\Incorporation\IncorporationService;
use App\Integration\Incorporation\IncorporationStore;
use App\Integration\Incorporation\InteroperabilityIncorporationClient;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IncorporationServiceTest extends KernelTestCase
{
    private Connection $db;
    private IncorporationStore $store;
    private string $keyFile;
    private array $personIds;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->db = self::getContainer()->get('doctrine')->getConnection();
        self::assertSame('gestion_universitaria_test',$this->db->fetchOne('SELECT current_database()'));
        $this->db->setNestTransactionsWithSavepoints(true);
        $this->db->beginTransaction();
        require_once dirname(__DIR__,3).'/migrations/Version20261206090000.php';
        if ($this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_institucional')")) {
            $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_institucional');
        } else {
            $migration = new \DoctrineMigrations\Version20261206090000($this->db,new NullLogger());
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) $this->db->executeStatement($query->getStatement(),$query->getParameters(),$query->getTypes());
        }
        $this->store = new IncorporationStore($this->db);
        $sample=$this->db->fetchAssociative('SELECT * FROM personal.tbd_persona ORDER BY id LIMIT 1');
        self::assertIsArray($sample);
        $next=(int)$this->db->fetchOne('SELECT COALESCE(MAX(id),0)+1 FROM personal.tbd_persona');
        $sampleUser=$this->db->fetchAssociative('SELECT * FROM seguridad.tbd_usuario WHERE id=?',[$sample['usuario_id']]);
        $nextUser=(int)$this->db->fetchOne('SELECT COALESCE(MAX(id),0)+1 FROM seguridad.tbd_usuario');
        $this->personIds=[];
        for($i=0;$i<2;++$i){
            $user=$sampleUser;$user['id']=$nextUser+$i;$user['email']='incorporation-test-'.($nextUser+$i).'@example.invalid';$user['role']='ROLE_USER';$user['oidc_issuer']=null;$user['oidc_subject']=null;
            $this->db->insert('seguridad.tbd_usuario',$user);
            $fixture=$sample;$fixture['usuario_id']=$user['id'];$fixture['id']=$next+$i;$fixture['carnet_identidad']='99900000'.str_pad((string)($i+1),3,'0',STR_PAD_LEFT);
            $fixture['numero_serie_carnet_identidad']=null;$fixture['primer_nombre']='Persona sintética';
            $this->db->insert('personal.tbd_persona',$fixture);$this->personIds[]=$next+$i;
        }
        $key=openssl_pkey_new(['private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key,$pem);$this->keyFile=tempnam(sys_get_temp_dir(),'sgu-inc-store-');file_put_contents($this->keyFile,$pem);chmod($this->keyFile,0600);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) $this->db->rollBack();
        if (isset($this->keyFile)) unlink($this->keyFile);
        parent::tearDown();
    }

    public function testPersistsBeforeTimeoutAndReusesIntentEvenIfPersonNameChanges(): void
    {
        $calls=[];$id=$this->personIds[0];
        $http=new MockHttpClient(function($method,$url,$options)use(&$calls,$id){
            self::assertNotNull($this->store->find($id),'Intent must exist before I/O');
            $calls[]=$options;
            if(count($calls)===1)throw new TransportException('ambiguous delivery');
            return new MockResponse(json_encode($this->result()),['http_code'=>202]);
        });
        $service=$this->service($http);$person=$this->person($id,'Nombre original');
        try{$service->incorporate($person,10,true);self::fail();}catch(IncorporationException $exception){self::assertSame('TRANSPORT_OR_RESPONSE',$exception->reason);}
        $prepared=$this->store->find($id);
        self::assertNotNull($prepared);self::assertNull($prepared['request_id']);
        self::assertSame(10,(int)$prepared['created_by']);
        $person->setPrimerNombre('Nombre corregido');
        $service->incorporate($person,11,true);
        $saved=$this->store->find($id);
        self::assertSame($prepared['payload'],$saved['payload']);
        self::assertSame($prepared['idempotency_key'],$saved['idempotency_key']);
        self::assertSame($calls[0]['body'],$calls[1]['body']);
        self::assertNotSame($calls[0]['normalized_headers']['authorization'],$calls[1]['normalized_headers']['authorization']);
        self::assertSame($prepared['payload']['provenance']['evidence_ref'],$prepared['evidence_ref']);
        self::assertSame('PENDING_PERSON',$saved['status']);self::assertNull($saved['last_error']);
        self::assertSame(1,(int)$this->db->fetchOne('SELECT COUNT(*) FROM personal.tbd_incorporacion_institucional'));
        self::assertSame(2,(int)$saved['attempt_count']);
    }

    public function testSavesResolvedPersonBeforeCompletionAndDoesNotGrantMembershipOrOidc(): void
    {
        $id=$this->personIds[0];$identity=IncorporationJson::uuid();
        $users=$this->db->fetchAllAssociative('SELECT id,role,oidc_issuer,oidc_subject FROM seguridad.tbd_usuario ORDER BY id');
        $http=new MockHttpClient([
            new MockResponse(json_encode($this->result(['status'=>'PENDING_ACCOUNT','person_id'=>$identity])),['http_code'=>202]),
            new MockResponse(json_encode($this->result(['status'=>'COMPLETED','person_id'=>$identity,'account_ref'=>'opaque-account','updatedAt'=>'2026-12-06T12:00:00Z'])),['http_code'=>200]),
        ]);
        $service=$this->service($http);
        self::assertSame($identity,$service->incorporate($this->person($id),10,true)['person_id']);
        self::assertSame('COMPLETED',$service->refresh($id,11)['status']);
        self::assertSame($users,$this->db->fetchAllAssociative('SELECT id,role,oidc_issuer,oidc_subject FROM seguridad.tbd_usuario ORDER BY id'));
        $this->store->apply($id,11,$this->result(['updatedAt'=>'2026-12-06T09:00:00Z']));
        self::assertSame('COMPLETED',$this->store->find($id)['status']);
        self::assertSame($identity,$this->store->find($id)['person_id']);
    }

    public function testDoesNotChangeAnExistingIntentOrOverwriteAConflictingPerson(): void
    {
        $id=$this->personIds[0];$this->store->prepare($id,10,'Persona sintética',false);
        try{$this->store->prepare($id,10,'Otra',true);self::fail();}catch(IncorporationException $e){self::assertSame('INTENT_ALREADY_EXISTS',$e->reason);}
        $identity=IncorporationJson::uuid();
        $this->store->apply($id,10,$this->result(['person_id'=>$identity]));
        try{$this->store->apply($id,10,$this->result(['person_id'=>IncorporationJson::uuid()]));self::fail();}catch(IncorporationException $e){self::assertSame('RESULT_CONFLICT',$e->reason);}
        self::assertSame($identity,$this->store->find($id)['person_id']);
    }

    public function testDuplicateRegistryIdentityDoesNotCreateASecondLocalMembership(): void
    {
        $identity=IncorporationJson::uuid();
        foreach($this->personIds as $id)$this->store->prepare($id,10,'Persona sintética',false);
        $this->store->apply($this->personIds[0],10,$this->result(['person_id'=>$identity]));
        // Savepoint isolates the expected SQL constraint error inside the test transaction.
        try{$this->store->apply($this->personIds[1],10,$this->result(['requestId'=>IncorporationJson::uuid(),'person_id'=>$identity]));self::fail();}
        catch(IncorporationException $e){self::assertSame('LOCAL_IDENTITY_CONFLICT',$e->reason);}
        self::assertNull($this->store->find($this->personIds[1])['person_id']);
    }

    public function testDisabledServiceCannotPrepareOrReadNewTables(): void
    {
        $http=new MockHttpClient(static function(){self::fail('Unexpected I/O');});
        $this->expectExceptionMessage('DISABLED');
        $this->service($http,false)->incorporate($this->person($this->personIds[0]),10,false);
    }

    public function testEvidenceIsSnapshottedBeforeSendAndRetryNeverChangesIt(): void
    {
        $calls=[]; $id=$this->personIds[0];
        $evidence=['given_name'=>'José','family_name'=>'Pérez','email'=>'synthetic@example.org','organization_ref'=>'urn:example:university','verified_attributes'=>[]];
        $http=new MockHttpClient(function($method,$url,$options)use(&$calls,$id,$evidence){
            $stored=$this->store->find($id);
            self::assertSame('synthetic@example.org',$stored['payload']['account_evidence']['email']);
            self::assertSame([],$stored['payload']['account_evidence']['verified_attributes']);
            $calls[]=$options;
            if(count($calls)===1)throw new TransportException('timeout');
            return new MockResponse(json_encode($this->result()),['http_code'=>202]);
        });
        $service=$this->service($http);
        try {$service->incorporate($this->person($id),10,true,$evidence);self::fail();} catch(IncorporationException $e){self::assertSame('TRANSPORT_OR_RESPONSE',$e->reason);}
        $saved=$this->store->find($id);
        $service->retry($id,11);
        self::assertSame($calls[0]['body'],$calls[1]['body']);
        self::assertSame($calls[0]['normalized_headers']['idempotency-key'],$calls[1]['normalized_headers']['idempotency-key']);
        self::assertNotSame($calls[0]['normalized_headers']['authorization'],$calls[1]['normalized_headers']['authorization']);
        self::assertSame($saved['payload'],$this->store->find($id)['payload']);
    }

    public function testRejectsInvalidEvidenceAndDoesNotAddItWithoutAccount(): void
    {
        $id=$this->personIds[0];$valid=['given_name'=>'Nombre','family_name'=>'Apellido','email'=>'synthetic@example.org','organization_ref'=>null,'verified_attributes'=>['email']];
        foreach ([[$valid,false], [array_replace($valid,['email'=>'not-email']),true], [array_replace($valid,['verified_attributes'=>['email','email']]),true], [array_replace($valid,['verified_attributes'=>['email','unknown']]),true]] as [$evidence,$requires]) {
            try {$this->store->prepare($id,10,'Persona',$requires,$evidence);self::fail();}catch(IncorporationException $e){self::assertSame('INVALID_ACCOUNT_EVIDENCE',$e->reason);}
            self::assertNull($this->store->find($id));
        }
        try {$this->store->prepare($id,10,'Persona',true,$valid);self::fail();} catch(IncorporationException $e){self::assertSame('ATTRIBUTE_VERIFICATION_UNAVAILABLE',$e->reason);}
        self::assertNull($this->store->find($id));
        $record=$this->store->prepare($id,10,'Persona',false);
        self::assertArrayNotHasKey('account_evidence',$record['payload']);
    }

    public function testHistoricalRequestWithoutEvidenceIsNeverRetroactivelyChanged(): void
    {
        $id=$this->personIds[0];$old=$this->store->prepare($id,10,'Persona',true);
        $new=$this->store->prepare($id,10,'Persona',true,['given_name'=>'Nombre','family_name'=>'Apellido','email'=>'synthetic@example.org','organization_ref'=>null,'verified_attributes'=>['email']]);
        self::assertArrayNotHasKey('account_evidence',$new['payload']);
        self::assertSame($old['idempotency_key'],$new['idempotency_key']);
        self::assertSame($old['payload'],$new['payload']);
    }

    public function testHistoricalUnsubstantiatedClaimsAreNotResent(): void
    {
        $id=$this->personIds[0];
        $record=$this->store->prepare($id,10,'Persona',true,['given_name'=>'Nombre','family_name'=>'Apellido','email'=>'synthetic@example.org','organization_ref'=>null,'verified_attributes'=>[]]);
        $record['payload']['account_evidence']['verified_attributes']=['email'];
        $this->db->update('personal.tbd_incorporacion_institucional',['payload'=>json_encode($record['payload'], JSON_THROW_ON_ERROR)],['persona_id'=>$id]);
        $http=new MockHttpClient(static function(){self::fail('Unsubstantiated claims must not be sent');});
        try {$this->service($http)->retry($id,10);self::fail();} catch(IncorporationException $e){self::assertSame('ATTRIBUTE_VERIFICATION_UNAVAILABLE',$e->reason);}
        self::assertSame(['email'],$this->store->find($id)['payload']['account_evidence']['verified_attributes']);
    }

    private function service(MockHttpClient $http,bool $enabled=true): IncorporationService
    {
        return new IncorporationService($this->store,new InteroperabilityIncorporationClient($http,$enabled,'https://interop.example','sgu-test-incorporation','mes-incorporation-api','key-test',$this->keyFile));
    }

    private function person(int $id,string $name='Persona sintética'): Persona
    {
        $person=new Persona();$property=new \ReflectionProperty($person,'id');$property->setValue($person,$id);
        $person->setPrimerNombre($name);return $person;
    }

    private function result(array $extra=[]): array
    {
        return array_replace(['requestId'=>'11111111-1111-4111-8111-111111111111','status'=>'PENDING_PERSON','statusUrl'=>'/v1/incorporaciones/11111111-1111-4111-8111-111111111111','correlationId'=>'33333333-3333-4333-8333-333333333333','updatedAt'=>'2026-12-06T10:00:00+00:00'],$extra);
    }
}
