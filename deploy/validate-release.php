<?php
// Comprobación de lectura; la sesión administrativa solo existe en memoria.
declare(strict_types=1);
$project = realpath($argv[1] ?? '');
if (!$project || !str_starts_with($project, '/var/www/akademos/releases/')) {
    throw new RuntimeException('Destino no autorizado');
}
require $project . '/vendor/autoload.php';
$kernel = new App\Kernel('prod', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$user = null;
foreach ($em->getRepository(App\Entity\Security\User::class)->findBy(['role' => 'ROLE_ADMIN', 'activo' => true]) as $candidate) {
    if ($em->getRepository(App\Entity\Personal\Persona::class)->findOneBy(['usuario' => $candidate])) {
        $user = $candidate;
        break;
    }
}
if (!$user) { throw new RuntimeException('No existe perfil administrador para verificar las lecturas'); }
$session = new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
$session->start();
$session->set('_security_main', serialize(new Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($user, 'main', $user->getRoles())));
$session->set('usuario_autenticado_role_admin', true);
$session->set('password_change_first_time', true);
foreach (['/dashboard', '/internacionalizacion', '/convenio/convenio/', '/convenio/convenio/registrar', '/rrhh/portada', '/pregrado/portada', '/postgrado/portada', '/informatizacion/portada', '/notificaciones/usuario'] as $path) {
    $request = Symfony\Component\HttpFoundation\Request::create('https://sgu.mes.gob.cu' . $path, 'GET', [], [$session->getName() => $session->getId()], [], ['HTTPS' => 'on', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $request->setSession($session);
    $response = $kernel->handle($request);
    if ($response->getStatusCode() !== 200) {
        // No imprimir HTML de errores, datos personales ni tokens.
        throw new RuntimeException('Comprobación fallida: ' . $path . ' HTTP ' . $response->getStatusCode());
    }
    echo $path . " OK\n";
    $kernel->terminate($request, $response);
}
$kernel->shutdown();
