<?php
declare(strict_types=1);
namespace App\Tests\Functional;

use App\Entity\Personal\Persona;
use App\Entity\Security\User;
use App\Integration\Incorporation\IncorporationJson;
use App\Integration\Incorporation\IncorporationStore;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class IncorporationAccessTest extends WebTestCase
{
    private ?Connection $db = null;

    protected function tearDown(): void
    {
        if ($this->db?->isTransactionActive()) $this->db->rollBack();
        unset($_ENV['INTEROP_INCORPORATION_ENABLED'],$_SERVER['INTEROP_INCORPORATION_ENABLED']);
        unset($_ENV['INCORPORATION_VERIFICATION_SOURCE'],$_SERVER['INCORPORATION_VERIFICATION_SOURCE']);
        putenv('INCORPORATION_VERIFICATION_SOURCE');
        putenv('INTEROP_INCORPORATION_ENABLED');
        parent::tearDown();
    }

    /** @dataProvider disabledPaths */
    public function testDisabledRoutesAreBlockedBeforeNewSchemaAccess(string $method,string $path): void
    {
        $client=$this->client(false);
        $client->loginUser($this->admin(),'main');
        $client->request($method,$path);
        self::assertResponseStatusCodeSame(404);
    }

    public function disabledPaths(): iterable
    {
        yield ['GET','/personal/persona/1/incorporacion'];
        yield ['POST','/personal/persona/1/incorporacion'];
        yield ['POST','/personal/persona/1/incorporacion/estado'];
        yield ['POST','/personal/persona/1/incorporacion/reintentar'];
        yield ['POST','/personal/persona/1/incorporacion/desafio'];
    }

    public function testDirectoryDoesNotAdvertiseDisabledIntegration(): void
    {
        $client=$this->client(false);$client->loginUser($this->admin(),'main');
        $client->request('GET','/personal/persona/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href$="/incorporacion"]');
    }

    public function testEnabledFormAndCsrfCannotSendOrPersistAnUnconfirmedIntent(): void
    {
        $client=$this->client(true);$this->createTestTable();
        $client->loginUser($this->admin(),'main');
        $person=self::getContainer()->get(EntityManagerInterface::class)->getRepository(Persona::class)->findOneBy(['activo'=>true]);
        $path='/personal/persona/'.$person->getId().'/incorporacion';
        $client->request('GET',$path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="incorporation[confirmEvidence]"]');
        self::assertSelectorExists('input[name="incorporation[_token]"]');
        self::assertSelectorNotExists('input[name^="incorporation[verifiedAttributes]"]');
        $form=$client->getCrawler()->selectButton('Incorporar persona')->form();
        $form['incorporation[requiresAccount]']->tick();
        $form['incorporation[confirmEvidence]']->tick();
        $client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Indique el correo de activación.', $client->getResponse()->getContent());
        self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM personal.tbd_incorporacion_institucional'));
        $client->request('POST',$path,['incorporation'=>['confirmEvidence'=>'1','_token'=>'invalid']]);
        self::assertResponseIsSuccessful();
        self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM personal.tbd_incorporacion_institucional'));
        $client->request('POST',$path.'/reintentar',['_token'=>'invalid']);
        self::assertResponseStatusCodeSame(403);
        $store=new IncorporationStore($this->db);
        $store->prepare((int)$person->getId(),(int)$this->admin()->getId(),'Persona de prueba',true);
        $client->request('GET',$path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action$="/reintentar"]');
        self::assertSelectorNotExists('form[action$="/estado"]');
        $requestId=IncorporationJson::uuid();$personId=IncorporationJson::uuid();
        $store->apply((int)$person->getId(),(int)$this->admin()->getId(),[
            'requestId'=>$requestId,'status'=>'COMPLETED','person_id'=>$personId,
            'correlationId'=>IncorporationJson::uuid(),'updatedAt'=>'2026-12-06T12:00:00Z',
        ]);
        $client->request('GET',$path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action$="/estado"]');
        self::assertSelectorNotExists('form[action$="/reintentar"]');
        self::assertStringContainsString($personId,$client->getResponse()->getContent());
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
    }

    public function testPermissionAndInstitutionChecksCannotBeBypassedWithAUrl(): void
    {
        $client=$this->client(true);
        $this->db->beginTransaction();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $user=new User();$user->setEmail('inc-access@example.invalid');$user->setPassword('unused');$user->setRole('ROLE_USER');$user->setPasswordChangeFirstTime(false);
        $em->persist($user);$em->flush();
        $client->loginUser($user,'main');$client->request('GET','/personal/persona/1/incorporacion');
        self::assertResponseStatusCodeSame(403);
        $user->setRole('ROLE_GEST_PERSON');$em->flush();
        $person=$em->getRepository(Persona::class)->findOneBy(['activo'=>true]);
        $client->loginUser($user,'main');$client->request('GET','/personal/persona/'.$person->getId().'/incorporacion');
        self::assertResponseStatusCodeSame(403,'A person manager without an institutional membership must be denied.');
    }

    public function testAuthorizedOperatorCanSelectAndRecordAnApprovedDocument(): void
    {
        $_ENV['INCORPORATION_VERIFICATION_SOURCE']=$_SERVER['INCORPORATION_VERIFICATION_SOURCE']='CARNET_IDENTIDAD,PASAPORTE';
        putenv('INCORPORATION_VERIFICATION_SOURCE=CARNET_IDENTIDAD,PASAPORTE');
        $client=$this->client(true);$this->createTestTable();
        if (!$this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_verificacion')")) {
            require_once dirname(__DIR__,2).'/migrations/Version20261218120000.php';
            $m=new \DoctrineMigrations\Version20261218120000($this->db,new NullLogger());$m->up(new Schema());
            foreach($m->getSql() as $q)$this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        if (!$this->db->fetchOne("SELECT 1 FROM information_schema.columns WHERE table_schema='personal' AND table_name='tbd_incorporacion_institucional' AND column_name='contact_idempotency_key'")) {
            require_once dirname(__DIR__,2).'/migrations/Version20261218130000.php';
            $m=new \DoctrineMigrations\Version20261218130000($this->db,new NullLogger());$m->up(new Schema());
            foreach($m->getSql() as $q)$this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        }
        if (!$this->db->fetchOne("SELECT id FROM seguridad.tbd_modulo WHERE module_key='MODULE_PERSON'")) $this->db->executeStatement("INSERT INTO seguridad.tbd_modulo (id,nombre,module_key,activo,creado,actualizado) VALUES (nextval('seguridad.tbd_modulo_id_seq'),'Personal de prueba','MODULE_PERSON',true,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)");
        require_once dirname(__DIR__,2).'/migrations/Version20261218140000.php';
        $m=new \DoctrineMigrations\Version20261218140000($this->db,new NullLogger());$m->up(new Schema());
        foreach($m->getSql() as $q)$this->db->executeStatement($q->getStatement(),$q->getParameters(),$q->getTypes());
        $admin=$this->admin();$actor=(int)$admin->getId();$entity=(int)$this->db->fetchOne('SELECT id FROM estructura.tbd_estructura ORDER BY id LIMIT 1');
        $this->db->executeStatement('UPDATE estructura.tbd_estructura SET activo=true,es_entidad=true WHERE id=?',[$entity]);
        $person=(int)$this->db->fetchOne('SELECT id FROM personal.tbd_persona WHERE usuario_id=?',[$actor]);
        $this->db->executeStatement('UPDATE personal.tbd_persona SET activo=true,entidad_id=? WHERE id=?',[$entity,$person]);
        $role=(int)$this->db->fetchOne("SELECT id FROM seguridad.tbd_rol WHERE role_key='ROL_COTEJO_IDENTIDAD'");
        $this->db->executeStatement("UPDATE seguridad.tbd_usuario SET role='ROLE_USER' WHERE id=?",[$actor]);
        $this->db->executeStatement('DELETE FROM seguridad.tbr_user_rol WHERE user_id=?',[$actor]);
        $this->db->insert('seguridad.tbr_user_rol',['user_id'=>$actor,'rol_id'=>$role]);
        $isolated=$this->db->fetchAssociative('SELECT * FROM seguridad.tbd_usuario WHERE id=?',[$actor]);
        $isolated['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM seguridad.tbd_usuario');$isolated['email']='cotejo-sin-persona@example.invalid';$isolated['oidc_issuer']=null;$isolated['oidc_subject']=null;
        foreach($isolated as &$value) if(is_bool($value)) $value=$value?'true':'false'; unset($value);
        $this->db->insert('seguridad.tbd_usuario',$isolated);$this->db->insert('seguridad.tbr_user_rol',['user_id'=>$isolated['id'],'rol_id'=>$role]);
        $otherEntity=$this->db->fetchAssociative('SELECT * FROM estructura.tbd_estructura WHERE id=?',[$entity]);
        $otherEntity['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM estructura.tbd_estructura');$otherEntity['nombre']='Entidad aislada de prueba';$otherEntity['siglas']=null;
        foreach($otherEntity as &$value) if(is_bool($value)) $value=$value?'true':'false';unset($value);$this->db->insert('estructura.tbd_estructura',$otherEntity);
        $child=$otherEntity;$child['id']++;$child['nombre']='Departamento ficticio de prueba';$child['es_entidad']='false';$child['estructura_id']=$entity;
        $this->db->insert('estructura.tbd_estructura',$child);
        $this->db->executeStatement('UPDATE personal.tbd_persona SET entidad_id=NULL,estructura_id=? WHERE id=?',[$child['id'],$person]);
        $otherUser=$isolated;$otherUser['id']++;$otherUser['email']='otra-entidad@example.invalid';$this->db->insert('seguridad.tbd_usuario',$otherUser);
        $otherPerson=$this->db->fetchAssociative('SELECT * FROM personal.tbd_persona WHERE id=?',[$person]);
        $otherPerson['id']=(int)$this->db->fetchOne('SELECT MAX(id)+1 FROM personal.tbd_persona');$otherPerson['usuario_id']=$otherUser['id'];$otherPerson['entidad_id']=$otherEntity['id'];$otherPerson['estructura_id']=$entity;$otherPerson['carnet_identidad']='99888877766';$otherPerson['numero_serie_carnet_identidad']=null;$otherPerson['primer_nombre']='Ajenoficticio';
        foreach($otherPerson as &$value) if(is_bool($value)) $value=$value?'true':'false';unset($value);$this->db->insert('personal.tbd_persona',$otherPerson);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->find($isolated['id']),'main');
        $client->request('GET','/personal/cotejo-personas');self::assertResponseIsSuccessful();
        self::assertStringContainsString('Su cuenta no tiene una persona activa vinculada',$client->getResponse()->getContent());
        self::assertSelectorNotExists('a[href$="/incorporacion"]');
        self::getContainer()->get(EntityManagerInterface::class)->clear();$client->loginUser($this->admin(),'main');
        $client->request('GET','/dashboard');self::assertResponseIsSuccessful();self::assertSelectorExists('a[href="/personal/cotejo-personas"]');
        $client->request('GET','/personal/persona/');self::assertResponseStatusCodeSame(403);
        $client->request('GET','/personal/cotejo-personas');self::assertResponseIsSuccessful();self::assertSelectorExists('a[href$="/incorporacion"]');
        self::assertSelectorNotExists('a[href$="/modificar"]');
        self::assertStringNotContainsString('Ajenoficticio',$client->getResponse()->getContent());
        $client->request('GET','/personal/persona/'.$otherPerson['id'].'/incorporacion');self::assertResponseStatusCodeSame(403);
        $crawler=$client->request('GET','/personal/persona/'.$person.'/incorporacion');self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/personal/cotejo-personas"]');
        self::assertSelectorExists('select[name="source_type"] option[value="CARNET_IDENTIDAD"]');
        self::assertSelectorExists('select[name="source_type"] option[value="PASAPORTE"]');
        $form=$crawler->filter('form[action$="/verificar"]')->form();$form['source_type']='PASAPORTE';$form['source_ref']='referencia-protegida';$form['email']='synthetic@example.invalid';$form['identity_confirmed']->tick();$form['contact_authorized']->tick();
        $client->submit($form);self::assertResponseRedirects();
        self::assertSame('PASAPORTE',$this->db->fetchOne('SELECT source_type FROM personal.tbd_incorporacion_verificacion WHERE persona_id=?',[$person]));
    }

    private function client(bool $enabled): KernelBrowser
    {
        $_ENV['INTEROP_INCORPORATION_ENABLED']=$_SERVER['INTEROP_INCORPORATION_ENABLED']=$enabled?'1':'0';
        putenv('INTEROP_INCORPORATION_ENABLED='.($enabled?'1':'0'));
        $client=static::createClient();$client->disableReboot();
        $this->db=self::getContainer()->get('doctrine')->getConnection();
        self::assertSame('gestion_universitaria_test',$this->db->fetchOne('SELECT current_database()'));
        return $client;
    }

    private function admin(): User
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email'=>$_ENV['FIXTURE_ADMIN_EMAIL']??$_SERVER['FIXTURE_ADMIN_EMAIL']]);
    }

    private function createTestTable(): void
    {
        $this->db->beginTransaction();
        require_once dirname(__DIR__,2).'/migrations/Version20261206090000.php';
        if ($this->db->fetchOne("SELECT to_regclass('personal.tbd_incorporacion_institucional')")) {
            $this->db->executeStatement('DELETE FROM personal.tbd_incorporacion_institucional');
        } else {
            $migration=new \DoctrineMigrations\Version20261206090000($this->db,new NullLogger());$migration->up(new Schema());
            foreach($migration->getSql()as$query)$this->db->executeStatement($query->getStatement(),$query->getParameters(),$query->getTypes());
        }
    }
}
