<?php

namespace App\Tests\Functional;

use App\Entity\Security\User;
use App\Entity\Personal\Persona;
use App\Entity\Traza\ConfiguracionTraza;
use App\Entity\Traza\Traza;
use App\Repository\Personal\PersonaRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class SecuritySmokeTest extends WebTestCase
{
    private const TEST_DATABASE = 'gestion_universitaria_test';
    private const BASIC_USER_EMAIL = 'basic-user@example.invalid';
    private const BASIC_USER_PASSWORD = 'basic-user-test-password';
    private const INACTIVE_USER_EMAIL = 'inactive-user@example.invalid';
    private const INACTIVE_USER_PASSWORD = 'inactive-user-test-password';

    protected function setUp(): void
    {
        parent::setUp();

        $client = static::createClient();
        $database = $client->getContainer()
            ->get(EntityManagerInterface::class)
            ->getConnection()
            ->fetchOne('SELECT current_database()');

        self::assertSame(
            self::TEST_DATABASE,
            $database,
            'La suite se negó a continuar porque no está conectada a la base de pruebas.'
        );

        static::ensureKernelShutdown();
    }

    public function testKernelAndLoginPageStartSuccessfully(): void
    {
        $client = static::createClient();
        $client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form#login-form');
        self::assertSelectorExists('input[name="_csrf_token"]');
        self::assertSelectorExists('input[name="email"]');
        self::assertSelectorExists('input[name="password"]');
    }

    /** @dataProvider pilotDisabledRouteProvider */
    public function testPilotBlocksNewRrhhRoutesBeforeSchemaAccess(string $method, string $path): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $client->request($method, $path);
        self::assertResponseStatusCodeSame(404);
    }

    public function pilotDisabledRouteProvider(): iterable
    {
        yield ['GET', '/rrhh/preparacion-estructura/'];
        yield ['POST', '/rrhh/preparacion-estructura/'];
        yield ['GET', '/rrhh/gestion-categorias-docentes/tribunales'];
        yield ['GET', '/rrhh/gestion-categorias-docentes/tribunales/nuevo'];
        yield ['POST', '/rrhh/gestion-categorias-docentes/tribunales/nuevo'];
        yield ['POST', '/rrhh/gestion-categorias-docentes/expedientes/1/tribunal'];
    }

    public function testPilotHidesNewRrhhMenu(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $client->request('GET', '/rrhh/gestion-categorias-docentes/');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('a[href="/rrhh/preparacion-estructura/"]');
        self::assertSelectorNotExists('a[href="/rrhh/gestion-categorias-docentes/tribunales"]');
    }

    public function testAnonymousWebAccessIsRedirectedToLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/dashboard');

        self::assertResponseRedirects('/login');
    }

    public function testInvalidWebCredentialsAreRejected(): void
    {
        $client = static::createClient();
        $csrfToken = $this->getLoginCsrfToken($client);

        $client->request('POST', '/login', [
            'email' => $this->fixtureAdminEmail(),
            'password' => 'incorrect-password',
            '_csrf_token' => $csrfToken,
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        $token = $client->getContainer()->get('security.token_storage')->getToken();
        self::assertNull($token);
    }

    public function testInactiveUserCannotLoginThroughTheWebForm(): void
    {
        $client = static::createClient();
        $this->getOrCreateInactiveUser($client);
        $csrfToken = $this->getLoginCsrfToken($client);

        $client->request('POST', '/login', [
            'email' => self::INACTIVE_USER_EMAIL,
            'password' => self::INACTIVE_USER_PASSWORD,
            '_csrf_token' => $csrfToken,
        ]);

        self::assertResponseRedirects('/login');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertNull($client->getContainer()->get('security.token_storage')->getToken());
    }

    public function testValidWebCredentialsCreateSessionAndReachDashboard(): void
    {
        $client = static::createClient();
        $this->loginThroughForm($client);

        self::assertNotNull($client->getContainer()->get('security.token_storage')->getToken());
        self::assertTrue($client->getRequest()->getSession()->get('usuario_autenticado_role_admin'));

        $client->followRedirect();
        self::assertResponseRedirects('/dashboard');
        $client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('/dashboard', $client->getRequest()->getUri());
    }

    public function testDashboardProvidesTheInstitutionalProcessPortal(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', '/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Gestión universitaria');
        self::assertSelectorTextContains('.section__title', 'Procesos Universitarios');
        self::assertSelectorTextContains('.section__description', 'formación, la investigación, la extensión y la graduación');
        self::assertSelectorExists('#module-search');
        self::assertSelectorExists('[data-module="pregrado formación académica carreras"]');
        self::assertSelectorExists('a[href="/administracion/portada"]');
        self::assertSelectorCount(1, 'a.process-card[href="/internacionalizacion"]');
        self::assertSelectorNotExists('a.process-card[href="/tramite/portada"]');
        self::assertSelectorNotExists('a.process-card[href="/convenio/portada"]');
        self::assertSelectorNotExists('a.process-card[href="/economia/portada"]');
        self::assertSelectorNotExists('link[href*="fonts.googleapis.com"]');
    }

    public function testAdministratorCanOpenTeachingCategoryManagement(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', '/rrhh/gestion-categorias-docentes/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h3', 'Expedientes para aprobación del MES');
        self::assertSelectorExists('a[href="/rrhh/gestion-categorias-docentes/expedientes/nuevo"]');

        $client->request('GET', '/rrhh/gestion-categorias-docentes/expedientes/nuevo');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/rrhh/gestion-categorias-docentes/catalogo');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h3', 'Catálogo de categorías docentes');
    }

    public function testLogoutInvalidatesTheAuthenticatedSession(): void
    {
        $client = static::createClient();
        $this->loginThroughForm($client);

        $client->request('GET', '/logout');
        self::assertResponseRedirects('http://localhost/');

        $client->request('GET', '/dashboard');
        self::assertResponseRedirects('/login');
    }

    public function testAnonymousApiAccessIsRejected(): void
    {
        $client = static::createClient();
        $client->jsonRequest('POST', '/api/listar_categorias_estructuras', []);

        self::assertResponseStatusCodeSame(401);
    }

    public function testInvalidJwtCredentialsAreRejected(): void
    {
        $client = static::createClient();
        $client->jsonRequest('POST', '/api/login_check', [
            'email' => $this->fixtureAdminEmail(),
            'password' => 'incorrect-password',
        ]);

        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('content-type', 'application/json');
    }

    public function testValidJwtCanReadAProtectedEndpoint(): void
    {
        $client = static::createClient();
        $client->jsonRequest('POST', '/api/login_check', [
            'email' => $this->fixtureAdminEmail(),
            'password' => $this->fixtureAdminPassword(),
        ]);

        self::assertResponseIsSuccessful();
        $payload = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('token', $payload);
        self::assertNotEmpty($payload['token']);

        $client->jsonRequest(
            'POST',
            '/api/listar_categorias_estructuras',
            [],
            ['HTTP_AUTHORIZATION' => 'Bearer ' . $payload['token']]
        );

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/json');
        self::assertIsArray(json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testBasicUserCannotAccessAnAdministratorController(): void
    {
        $client = static::createClient();
        $user = $this->getOrCreateBasicUser($client);
        $client->loginUser($user, 'main');

        $client->request('GET', '/administracion/usuario/');

        self::assertResponseStatusCodeSame(403);
    }

    public function testBasicUserCannotOpenEvaluationWithoutItsPermissions(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateBasicUser($client), 'main');
        foreach (['/evaluacion/portada', '/evaluacion/solicitud/'] as $path) {
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(403);
        }
    }

    public function testBasicUserCannotAccessInternationalization(): void
    {
        $client = static::createClient();
        $client->loginUser($this->getOrCreateBasicUser($client), 'main');
        $client->request('GET', '/internacionalizacion');
        self::assertResponseStatusCodeSame(403);
    }

    public function testInternationalizationGroupsTheThreeAreas(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $client->request('GET', '/internacionalizacion');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#international-title', 'Internacionalización');
        self::assertSelectorCount(5, '.international-indicator');
        self::assertSelectorNotExists('a.international-area');
        self::assertSelectorCount(3, '[data-international-subprocess]');
        self::assertSelectorExists('[data-international-subprocess="convenio"] a[href="/convenio/convenio/"]');
        self::assertSelectorNotExists('nav[aria-label="Internacionalización"] a[href="/internacionalizacion"]');
        self::assertSelectorExists('[data-international-config] a[href="/convenio/region/"]');
        self::assertSelectorNotExists('[data-international-subprocess="convenio"] a[href="/convenio/region/"]');
        self::assertSelectorCount(3, '.international-chart');
        self::assertSelectorExists('#international-trend');
    }

    public function testAgreementListProvidesExactSelectFiltersAndSeparateActions(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $client->request('GET', '/convenio/convenio/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select.no-select2[name="pais"]');
        self::assertSelectorExists('select.no-select2[name="institucion"]');
        self::assertSelectorExists('div.convenio-header-actions > a[title="Adicionar"]');
        self::assertSelectorCount(2, '.convenio-table thead .institution-column');

        $client->request('GET', '/convenio/convenio/?pais=2147483647&institucion=2147483647');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.convenio-table tbody tr');
    }

    public function testAgreementRegistrationRendersEnabledFieldOnlyOnce(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $crawler = $client->request('GET', '/convenio/convenio/registrar');
        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'input[name="convenio[activo]"]');
        self::assertSelectorCount(1, '#convenio_descripcion');
        self::assertSelectorTextContains('.section-divider:nth-of-type(1)', 'Información General');
        $html = $client->getResponse()->getContent();
        self::assertLessThan(strpos($html, 'Instituciones participantes'), strpos($html, 'id="convenio_descripcion"'));
        self::assertLessThan(strpos($html, 'id="convenio_institucionesExtranjeras"'), strpos($html, 'id="convenio_pais"'));
        self::assertSelectorExists('select[multiple][name="convenio[institucionesCubanas][]"]');
        self::assertSelectorExists('select[multiple][name="convenio[institucionesExtranjeras][]"]');
    }

    public function testAgreementKeepsMultipleParticipantsAcrossSaveEditAndFilters(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $db = $em->getConnection();
        $reference = $em->getRepository(\App\Entity\Estructura\Estructura::class)->findOneBy([]);
        $prefix = 'QA multilateral ' . bin2hex(random_bytes(4));
        $countries = [];
        for ($i = 0; $i < 2; ++$i) {
            $country = new \App\Entity\Estructura\Pais();
            $country->setNombre($prefix . ' pais ' . $i);
            $country->setIso2('Q' . $i);
            $country->setIso3('QA' . $i);
            $country->setCodigoTelefonico('000');
            $em->persist($country);
            $countries[] = $country;
        }
        $classifiers = [];
        foreach ([\App\Entity\Convenio\Modalidad::class, \App\Entity\Convenio\Region::class, \App\Entity\Convenio\Tipo::class] as $class) {
            $classifier = new $class();
            $classifier->setNombre($prefix);
            $em->persist($classifier);
            $classifiers[] = $classifier;
        }
        $locals = $foreign = [];
        for ($i = 0; $i < 2; ++$i) {
            $entity = new \App\Entity\Estructura\Estructura();
            $entity->setNombre($prefix . ' cubana ' . $i);
            $entity->setEsEntidad(true);
            $entity->setMunicipio($reference->getMunicipio());
            $entity->setProvincia($reference->getProvincia());
            $entity->setDireccion('Direccion QA');
            $em->persist($entity);
            $locals[] = $entity;
        }
        for ($i = 0; $i < 3; ++$i) {
            $entity = new \App\Entity\Tramite\InstitucionExtranjera();
            $entity->setNombre($prefix . ' extranjera ' . $i);
            $entity->setPais($countries[$i === 2 ? 1 : 0]);
            $em->persist($entity);
            $foreign[] = $entity;
        }
        $em->flush();
        $localIds = array_map(static fn ($i) => $i->getId(), $locals);
        $foreignIds = array_map(static fn ($i) => $i->getId(), $foreign);
        $countryIds = array_map(static fn ($p) => $p->getId(), $countries);
        $agreementId = null;
        try {
            $crawler = $client->request('GET', '/convenio/convenio/registrar');
            $form = $crawler->selectButton('Aceptar')->form([
                'convenio[nombre]' => $prefix,
                'convenio[institucionesCubanas]' => array_map('strval', $localIds),
                'convenio[institucionesExtranjeras]' => array_map('strval', $foreignIds),
                'convenio[pais]' => (string) $countryIds[0],
                'convenio[fechaSuscribe]' => '01/12/2026',
                'convenio[fechaCaducidad]' => '01/12/2027',
            ]);
            foreach (['modalidad','tipo','region'] as $field) {
                $value = $crawler->filter('#convenio_' . $field . ' option')->reduce(static fn ($n) => $n->attr('value') !== '')->first()->attr('value');
                $form['convenio[' . $field . ']'] = $value;
            }
            $client->submit($form);
            self::assertResponseRedirects('/convenio/convenio/', 303, implode(' ', $client->getRequest()->getSession()->getFlashBag()->peek('error')));
            $em = $client->getContainer()->get(EntityManagerInterface::class);
            $saved = $em->getRepository(\App\Entity\Convenio\Convenio::class)->findOneBy(['nombre' => $prefix]);
            self::assertNotNull($saved);
            $agreementId = $saved->getId();
            self::assertCount(2, $saved->getInstitucionesCubanas());
            self::assertCount(3, $saved->getInstitucionesExtranjeras());
            self::assertCount(2, $saved->getPaisesParticipantes());
            $actionUrl = '/convenio/convenio/' . $agreementId . '/acciones';
            $crawler = $client->request('GET', $actionUrl);
            self::assertSelectorExists('select[multiple][name="convenio_acciones[responsablesSeleccionados][]"]');
            self::assertSelectorCount(0, '#convenio_acciones_responsablesSeleccionados option[selected]');
            $csrf = $crawler->selectButton('btn_submit')->form()['convenio_acciones[_token]']->getValue();
            $client->request('POST', $actionUrl, ['convenio_acciones' => [
                '_token' => $csrf, 'nombre' => 'Accion fuera del convenio',
                'responsablesSeleccionados' => ['cubana:' . $reference->getId()],
            ]]);
            self::assertResponseIsSuccessful();
            self::assertSame(0, $client->getContainer()->get(EntityManagerInterface::class)->getRepository(\App\Entity\Convenio\ConvenioAccion::class)->count(['convenio' => $agreementId]));
            $crawler = $client->request('GET', $actionUrl);
            $client->submit($crawler->selectButton('btn_submit')->form([
                'convenio_acciones[nombre]' => 'Accion con responsables concretos',
                'convenio_acciones[responsablesSeleccionados]' => ['cubana:' . $localIds[1], 'extranjera:' . $foreignIds[2]],
            ]));
            self::assertResponseRedirects($actionUrl, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('table tbody', $prefix . ' cubana 1');
            self::assertSelectorTextContains('table tbody', $prefix . ' extranjera 2');
            self::assertStringNotContainsString($prefix . ' extranjera 0', $client->getCrawler()->filter('table tbody')->text());
            $actionRecord = $client->getContainer()->get(EntityManagerInterface::class)->getRepository(\App\Entity\Convenio\ConvenioAccion::class)->findOneBy(['convenio' => $agreementId]);
            self::assertCount(2, $actionRecord->getResponsablesSeleccionados());
            $editActionUrl = '/convenio/convenio/' . $actionRecord->getId() . '/modificar_accion';
            $crawler = $client->request('GET', $editActionUrl);
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(2, '#convenio_acciones_responsablesSeleccionados option[selected]');
            $client->submit($crawler->selectButton('btn_submit')->form([
                'convenio_acciones[responsablesSeleccionados]' => ['extranjera:' . $foreignIds[0]],
            ]));
            self::assertResponseRedirects($actionUrl, 303);
            $client->followRedirect();
            self::assertSelectorTextContains('table tbody', $prefix . ' extranjera 0');
            self::assertStringNotContainsString($prefix . ' cubana 1', $client->getCrawler()->filter('table tbody')->text());
            $repo = $client->getContainer()->get(\App\Repository\Convenio\ConvenioRepository::class);
            self::assertContains($agreementId, array_map(static fn ($c) => $c->getId(), $repo->getByIdEntidad($localIds[1])));
            self::assertNotEmpty($repo->getConveniosPorInstitucionCubana());
            self::assertNotEmpty($repo->getConveniosPorInstitucionExtranjera());
            $countryStatistics = array_column($repo->getConveniosPorPais(), 'y', 'name');
            self::assertSame(1, $countryStatistics[$countries[0]->getNombre()]);
            self::assertSame(1, $countryStatistics[$countries[1]->getNombre()]);
            $client->request('GET', '/convenio/convenio/?institucion=' . $localIds[1] . '&pais=' . $countryIds[1]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('.convenio-table tbody', $prefix);
            foreach (['detail','acciones'] as $action) {
                $client->request('GET', '/convenio/convenio/' . $agreementId . '/' . $action);
                self::assertResponseIsSuccessful();
                self::assertSelectorTextContains('body', $prefix . ' extranjera 2');
            }
            $crawler = $client->request('GET', '/convenio/convenio/' . $agreementId . '/modificar');
            self::assertResponseIsSuccessful();
            self::assertSelectorCount(2, '#convenio_institucionesCubanas option[selected]');
            self::assertSelectorCount(3, '#convenio_institucionesExtranjeras option[selected]');
            $empty = $crawler->selectButton('Aceptar')->form([
                'convenio[institucionesCubanas]' => [],
                'convenio[institucionesExtranjeras]' => [],
                'convenio[fechaSuscribe]' => '01/12/2026',
                'convenio[fechaCaducidad]' => '01/12/2027',
            ]);
            $client->submit($empty);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('body', 'Seleccione al menos una institución cubana.');
            self::assertSelectorTextContains('body', 'Seleccione al menos una institución extranjera.');
            $crawler = $client->request('GET', '/convenio/convenio/' . $agreementId . '/modificar');
            self::assertSelectorCount(2, '#convenio_institucionesCubanas option[selected]');
            self::assertSelectorCount(3, '#convenio_institucionesExtranjeras option[selected]');
            $form = $crawler->selectButton('Aceptar')->form([
                'convenio[institucionesCubanas]' => [(string) $localIds[1]],
                'convenio[institucionesExtranjeras]' => [(string) $foreignIds[2]],
                'convenio[fechaSuscribe]' => '01/12/2026',
                'convenio[fechaCaducidad]' => '01/12/2027',
            ]);
            $client->submit($form);
            self::assertResponseRedirects('/convenio/convenio/', 303, implode(' ', $client->getRequest()->getSession()->getFlashBag()->peek('error')));
            $em = $client->getContainer()->get(EntityManagerInterface::class);
            $saved = $em->getRepository(\App\Entity\Convenio\Convenio::class)->find($agreementId);
            self::assertSame([$localIds[1]], $saved->getInstitucionesCubanas()->map(static fn ($i) => $i->getId())->toArray());
            self::assertSame([$foreignIds[2]], $saved->getInstitucionesExtranjeras()->map(static fn ($i) => $i->getId())->toArray());
            self::assertSame($localIds[1], $saved->getInstitucionCubana()->getId());
            self::assertSame($foreignIds[2], $saved->getInstitucionExtranjera()->getId());
            self::assertSame([$countryIds[1]], array_map(static fn ($p) => $p->getId(), $saved->getPaisesParticipantes()));
        } finally {
            $db = $client->getContainer()->get(EntityManagerInterface::class)->getConnection();
            $db->executeStatement('DELETE FROM convenio.tbd_convenio WHERE nombre = ?', [$prefix]);
            foreach ($foreignIds as $id) { $db->executeStatement('DELETE FROM tramite.tbd_institucion_extranjera WHERE id = ?', [$id]); }
            foreach ($localIds as $id) { $db->executeStatement('DELETE FROM estructura.tbd_estructura WHERE id = ?', [$id]); }
            foreach ($countryIds as $id) { $db->executeStatement('DELETE FROM estructura.tbn_pais WHERE id = ?', [$id]); }
            foreach ($classifiers as $classifier) {
                $metadata = $em->getClassMetadata($classifier::class);
                $db->executeStatement('DELETE FROM ' . $metadata->getSchemaName() . '.' . $metadata->getTableName() . ' WHERE id = ?', [$classifier->getId()]);
            }
        }
    }

    public function testAgreementUploadValidationAndActionResponsibility(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $factory = $client->getContainer()->get('form.factory');
        $form = $factory->create(\App\Form\Convenio\ConvenioType::class);
        $validator = $client->getContainer()->get('validator');
        self::assertCount(1, $validator->validate(str_repeat('a', 2001), $form->get('descripcion')->getConfig()->getOption('constraints')));
        self::assertCount(0, $validator->validate(str_repeat('a', 2000), $form->get('descripcion')->getConfig()->getOption('constraints')));

        $path = tempnam(sys_get_temp_dir(), 'sgu-pdf-');
        try {
            file_put_contents($path, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
            $constraints = $form->get('documento')->getConfig()->getOption('constraints');
            $pdf = new \Symfony\Component\HttpFoundation\File\UploadedFile($path, 'convenio.pdf', 'application/pdf', null, true);
            self::assertCount(0, $validator->validate($pdf, $constraints));
            file_put_contents($path, 'contenido de texto, no PDF');
            self::assertGreaterThan(0, count($validator->validate($pdf, $constraints)));
            $handle = fopen($path, 'wb');
            fwrite($handle, "%PDF-1.4\n");
            ftruncate($handle, 10_485_761);
            fclose($handle);
            clearstatcache(true, $path);
            self::assertGreaterThan(0, count($validator->validate($pdf, $constraints)));
        } finally {
            unlink($path);
        }

        $action = $factory->create(\App\Form\Convenio\ConvenioAccionesType::class);
        $action->get('responsablesSeleccionados')->submit(['arbitraria']);
        self::assertFalse($action->get('responsablesSeleccionados')->isValid());
        $action = $factory->create(\App\Form\Convenio\ConvenioAccionesType::class);
        self::assertCount(1, $validator->validate([], $action->get('responsablesSeleccionados')->getConfig()->getOption('constraints')));
    }

    public function testAgreementActionIsSavedToItsOwnInstrumentWithoutEditingIt(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $agreement = new \App\Entity\Convenio\Convenio();
        $agreement->setNombre('Instrumento prueba de acciones ' . bin2hex(random_bytes(5)));
        $agreement->setActivo(false);
        $participant = $em->getRepository(\App\Entity\Estructura\Estructura::class)->findOneBy([]);
        $agreement->setInstitucionesCubanas([$participant]);
        $participantId = $participant->getId();
        $participantName = $participant->getNombre();
        $em->persist($agreement);
        $em->flush();
        $id = $agreement->getId();
        $name = $agreement->getNombre();
        $em->clear();
        $url = '/convenio/convenio/' . $id . '/acciones';
        try {
            $crawler = $client->request('GET', $url);
            self::assertSame(200, $client->getResponse()->getStatusCode(), implode(' ', $client->getRequest()->getSession()->getFlashBag()->peek('error')));
            self::assertSelectorExists('form[name="convenio_acciones"][action="' . $url . '"]');
            $form = $crawler->selectButton('btn_submit')->form([
                'convenio_acciones[nombre]' => 'Coordinar intercambio academico',
                'convenio_acciones[responsablesSeleccionados]' => ['cubana:' . $participantId],
            ]);
            $client->submit($form);
            self::assertResponseRedirects($url, 303);
            $client->followRedirect();
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('table tbody', 'Coordinar intercambio academico');
            self::assertSelectorTextContains('table tbody', $participantName);
            $em = $client->getContainer()->get(EntityManagerInterface::class);
            $saved = $em->getRepository(\App\Entity\Convenio\Convenio::class)->find($id);
            self::assertSame($name, $saved->getNombre());
            self::assertFalse($saved->getActivo());
            self::assertSame(1, $em->getRepository(\App\Entity\Convenio\ConvenioAccion::class)->count(['convenio' => $id, 'responsable' => 'cubana']));
        } finally {
            $db = $client->getContainer()->get(EntityManagerInterface::class)->getConnection();
            $db->executeStatement('DELETE FROM convenio.tbr_convenio_accion WHERE convenio_id = ?', [$id]);
            $db->executeStatement('DELETE FROM convenio.tbd_convenio WHERE id = ?', [$id]);
        }
    }

    /** @dataProvider internationalProcedurePageProvider */
    public function testInternationalProcedurePagesUseSharedDesign(string $path): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('body.module-tramites');
        self::assertSelectorExists('link[href*="tramites-internacionales.css"]');
        self::assertSelectorExists('script[src*="tramites-internacionales.js"]');
        self::assertSelectorNotExists('.card-header > a.ml-auto');
    }

    public function internationalProcedurePageProvider(): iterable
    {
        yield 'institucion_extranjera' => ['/convenio/institucion_extranjera/'];
        yield 'institucion_extranjera_registrar' => ['/convenio/institucion_extranjera/registrar'];
        foreach (['ficha_salida', 'documento_salida', 'pasaporte', 'plan_mision', 'plan_mision_detalles', 'tramite', 'concepto_salida', 'tipo_pasaporte', 'estado_ficha_salida'] as $section) {
            yield $section => ['/tramite/' . $section . '/'];
        }
        foreach (['ficha_salida', 'pasaporte', 'plan_mision', 'tramite', 'concepto_salida', 'tipo_pasaporte', 'estado_ficha_salida'] as $section) {
            yield $section . '_registrar' => ['/tramite/' . $section . '/registrar'];
        }
    }

    public function testTravelFormDefaultsToTheSelectedPersonsEntityAndShowsItsParent(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');
        $basic = $this->getOrCreateBasicUser($client);
        $em = $client->getContainer()->get(EntityManagerInterface::class);
        $institution = new \App\Entity\Estructura\Estructura();
        $institution->setNombre('Entidad QA de movilidad');
        $institution->setSiglas('OCQA');
        $institution->setEsEntidad(true);
        $department = new \App\Entity\Estructura\Estructura();
        $department->setNombre('Direccion QA de movilidad');
        $department->setEsEntidad(false);
        $department->setEstructura($institution);
        $reference = $em->getRepository(\App\Entity\Estructura\Estructura::class)->findOneBy([]);
        foreach ([$institution, $department] as $structure) {
            $structure->setMunicipio($reference->getMunicipio());
            $structure->setProvincia($reference->getProvincia());
            $structure->setDireccion('Direccion de prueba');
        }
        $person = new Persona();
        $person->setPrimerNombre('Piloto');
        $person->setCarnetIdentidad('TRAVELQA001');
        $person->setFechaNacimiento(new \DateTime('2000-01-01'));
        $person->setUsuario($basic);
        $person->setEntidad($institution);
        $person->setEstructura($department);
        foreach ([$institution, $department, $person] as $record) { $em->persist($record); }
        $em->flush();
        $personId = $person->getId();
        $institutionId = $institution->getId();
        $departmentId = $department->getId();
        $em->clear();
        try {
            $client->request('GET', '/tramite/ficha_salida/' . $personId . '/registrar-v2');
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('select[name="ficha_salida[institucionCubana]"] option[selected][value="' . $institutionId . '"]');
            self::assertSelectorTextContains('.fs-persona-meta', '(OCQA) Direccion QA de movilidad');
            self::assertSelectorTextContains('.fs-persona-meta', 'Estructura superior: Entidad QA de movilidad');
        } finally {
            $db = $client->getContainer()->get(EntityManagerInterface::class)->getConnection();
            $db->executeStatement('DELETE FROM personal.tbd_persona WHERE id = ?', [$personId]);
            $db->executeStatement('DELETE FROM estructura.tbd_estructura WHERE id IN (?, ?)', [$departmentId, $institutionId]);
        }
    }

    public function testLocalAdministratorRoleRemainsAuthoritativeAfterUserRefresh(): void
    {
        $client = static::createClient();
        $user = $this->fixtureAdminUser($client);
        self::assertSame('ROLE_ADMIN', $user->getRole());
        $client->loginUser($user, 'main');

        $client->request('GET', '/');
        self::assertResponseRedirects('/dashboard');
        $client->request('GET', '/administracion/usuario/');

        self::assertResponseIsSuccessful();
        self::assertContains('ROLE_ADMIN', $client->getContainer()->get('security.token_storage')->getToken()->getRoleNames());
        $client->getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame('ROLE_ADMIN', $this->fixtureAdminUser($client)->getRole());
    }

    public function testLocalBasicRoleRemainsDeniedAfterUserRefresh(): void
    {
        $client = static::createClient();
        $user = $this->getOrCreateBasicUser($client);
        $client->loginUser($user, 'main');

        $client->request('GET', '/');
        self::assertResponseRedirects('/dashboard');
        $client->request('GET', '/administracion/usuario/');

        self::assertResponseStatusCodeSame(403);
        self::assertNotContains('ROLE_ADMIN', $client->getContainer()->get('security.token_storage')->getToken()->getRoleNames());
    }

    /**
     * @dataProvider moduleLandingPageProvider
     */
    public function testAdministratorCanOpenModuleLandingPages(string $path): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
    }

    /**
     * @dataProvider criticalPregradoReadPageProvider
     */
    public function testAdministratorCanOpenCriticalPregradoReadPages(string $path): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
    }

    public function testAdministratorCanOpenTheirPersonEditForm(): void
    {
        $client = static::createClient();
        $user = $this->fixtureAdminUser($client);
        $persona = $client->getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Persona::class)
            ->findOneBy(['usuario' => $user]);
        self::assertInstanceOf(Persona::class, $persona);
        $repository = $client->getContainer()->get(PersonaRepository::class);
        self::assertSame($persona, $repository->edit($persona, false));
        $client->loginUser($user, 'main');

        $client->request('GET', '/personal/persona/' . $persona->getId() . '/modificar');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h3', 'Modificar Registro de Persona');
    }

    public function testNotificationFragmentAndFullPageUseTheirExpectedLayouts(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', '/notificaciones/usuario');
        self::assertResponseRedirects('/notificaciones/usuario/todas');

        $client->request('POST', '/notificaciones/usuario', server: [
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.dropdown-header');

        $client->request('GET', '/notificaciones/usuario/todas');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('link[rel="stylesheet"]');
        self::assertSelectorExists('.content-wrapper');
    }

    public function testLoginAndLogoutCreateSessionTracesWithoutSensitiveData(): void
    {
        $client = static::createClient();
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $user = $this->fixtureAdminUser($client);
        $persona = $entityManager->getRepository(Persona::class)->findOneBy(['usuario' => $user->getId()]);
        self::assertInstanceOf(Persona::class, $persona);

        $configuration = $entityManager->getRepository(ConfiguracionTraza::class)->findOneBy(['persona' => $persona]);
        if (!$configuration instanceof ConfiguracionTraza) {
            $configuration = (new ConfiguracionTraza())->setPersona($persona);
        }
        $configuration->setActivo(true);
        $entityManager->persist($configuration);
        $entityManager->flush();

        $before = $entityManager->getRepository(Traza::class)->count(['persona' => $persona]);
        $this->loginThroughForm($client);
        $client->request('GET', '/logout');

        $entityManager->clear();
        $traces = $entityManager->getRepository(Traza::class)->findBy(
            ['persona' => $persona->getId()],
            ['id' => 'DESC'],
            2
        );
        self::assertCount(2, $traces);
        self::assertSame($before + 2, $entityManager->getRepository(Traza::class)->count(['persona' => $persona->getId()]));
        self::assertEqualsCanonicalizing(['Inicio de sesión', 'Cierre de sesión'], array_map(
            static fn (Traza $trace): string => $trace->getAccion()->getNombre(),
            $traces
        ));
        foreach ($traces as $trace) {
            $serialized = $trace->getData() . $trace->getDataAnterior();
            self::assertStringNotContainsString($this->fixtureAdminPassword(), $serialized);
            self::assertStringNotContainsString('token', strtolower($serialized));
        }
    }

    public function testAdministratorCanToggleTheirTraceConfiguration(): void
    {
        $client = static::createClient();
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $user = $this->fixtureAdminUser($client);
        $persona = $entityManager->getRepository(Persona::class)->findOneBy(['usuario' => $user->getId()]);
        self::assertInstanceOf(Persona::class, $persona);

        $configuration = $entityManager->getRepository(ConfiguracionTraza::class)->findOneBy(['persona' => $persona]);
        if (!$configuration instanceof ConfiguracionTraza) {
            $configuration = (new ConfiguracionTraza())->setPersona($persona)->setActivo(true);
            $entityManager->persist($configuration);
            $entityManager->flush();
        }

        $initialState = $configuration->getActivo();
        $client->loginUser($user, 'main');
        $client->request('POST', '/traza/traza/configurar_traza');

        self::assertResponseIsSuccessful();
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(!$initialState, $response['enabled']);
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $configuration = $entityManager->getRepository(ConfiguracionTraza::class)->find($configuration->getId());
        self::assertInstanceOf(ConfiguracionTraza::class, $configuration);
        self::assertSame(!$initialState, $configuration->getActivo());

        $client->request('POST', '/traza/traza/configurar_traza');
        self::assertResponseIsSuccessful();
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($initialState, $response['enabled']);
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $configuration = $entityManager->getRepository(ConfiguracionTraza::class)->find($configuration->getId());
        self::assertInstanceOf(ConfiguracionTraza::class, $configuration);
        self::assertSame($initialState, $configuration->getActivo());
    }

    public function testAdministratorCanExportSessionTracesToPdf(): void
    {
        $client = static::createClient();
        $client->loginUser($this->fixtureAdminUser($client), 'main');

        $client->request('GET', '/traza/traza/exportar_pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $client->getResponse()->getContent());
    }

    public function moduleLandingPageProvider(): iterable
    {
        yield "Internacionalización" => ["/internacionalizacion"];
        yield 'administracion' => ['/administracion/portada'];
        yield 'convenio' => ['/convenio/portada'];
        yield 'cooperacion' => ['/cooperacion/portada'];
        yield 'economia' => ['/economia/portada'];
        yield 'estructura' => ['/estructura/portada'];
        yield 'evaluacion' => ['/evaluacion/portada'];
        yield 'informatizacion' => ['/informatizacion/portada'];
        yield 'institucion' => ['/institucion/portada'];
        yield 'personal' => ['/personal/portada'];
        yield 'postgrado' => ['/postgrado/portada'];
        yield 'pregrado' => ['/pregrado/portada'];
        yield 'rrhh' => ['/rrhh/portada'];
        yield 'reporte' => ['/reporte/portada'];
        yield 'tramite' => ['/tramite/portada'];
        yield 'traza' => ['/traza/portada'];
        yield 'visita' => ['/visita/portada'];
    }

    public function criticalPregradoReadPageProvider(): iterable
    {
        yield 'programas aprobados' => ['/pregrado/solicitud_programa_academico_aprobado/'];
        yield 'mis programas asignados en CUM' => ['/pregrado/mis_programas/asignados_en_cum'];
        yield 'programas por CUM' => ['/pregrado/solicitud_programa_academico_aprobado/programas-por-cum'];
    }

    private function getLoginCsrfToken(KernelBrowser $client): string
    {
        $crawler = $client->request('GET', '/login');
        self::assertResponseIsSuccessful();

        return (string) $crawler->filter('input[name="_csrf_token"]')->attr('value');
    }

    private function loginThroughForm(KernelBrowser $client): void
    {
        $csrfToken = $this->getLoginCsrfToken($client);

        $client->request('POST', '/login', [
            'email' => $this->fixtureAdminEmail(),
            'password' => $this->fixtureAdminPassword(),
            '_csrf_token' => $csrfToken,
        ]);

        self::assertResponseRedirects('/');
    }

    private function getOrCreateBasicUser(KernelBrowser $client): User
    {
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy([
            'email' => self::BASIC_USER_EMAIL,
        ]);

        if ($user instanceof User) {
            return $user;
        }

        $user = new User();
        $user->setEmail(self::BASIC_USER_EMAIL);
        $user->setRole('ROLE_USER');
        $user->setActivo(true);
        $user->setPasswordChangeFirstTime(false);

        $encoder = $client->getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($encoder->hashPassword($user, self::BASIC_USER_PASSWORD));

        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function getOrCreateInactiveUser(KernelBrowser $client): User
    {
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $user = $entityManager->getRepository(User::class)->findOneBy([
            'email' => self::INACTIVE_USER_EMAIL,
        ]);

        if (!$user instanceof User) {
            $user = new User();
            $user->setEmail(self::INACTIVE_USER_EMAIL);
            $user->setRole('ROLE_USER');
            $user->setPasswordChangeFirstTime(false);
        }

        $user->setActivo(false);
        $hasher = $client->getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::INACTIVE_USER_PASSWORD));
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    private function fixtureAdminUser(KernelBrowser $client): User
    {
        $user = $client->getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)
            ->findOneBy(['email' => $this->fixtureAdminEmail()]);

        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function fixtureAdminEmail(): string
    {
        return (string) ($_ENV['FIXTURE_ADMIN_EMAIL'] ?? $_SERVER['FIXTURE_ADMIN_EMAIL']);
    }

    private function fixtureAdminPassword(): string
    {
        return (string) ($_ENV['FIXTURE_ADMIN_PASSWORD'] ?? $_SERVER['FIXTURE_ADMIN_PASSWORD']);
    }
}
