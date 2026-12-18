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
