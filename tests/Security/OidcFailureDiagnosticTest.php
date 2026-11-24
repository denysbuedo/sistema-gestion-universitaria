<?php
namespace App\Tests\Security;

use App\Security\OidcAuthenticator;
use App\Security\OidcClient;
use App\Security\UserSessionInitializer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

final class OidcFailureDiagnosticTest extends TestCase
{
    public function testInvalidCallbackPersistsOnlySafeStageAndClass(): void
    {
        $oidc = new OidcClient(new MockHttpClient(), true, 'https://id.example.invalid', 'test', 'test',
            'https://sgu.example.invalid/oidc/check', 'https://sgu.example.invalid/', 'test', 'S256');
        $initializer = (new \ReflectionClass(UserSessionInitializer::class))->newInstanceWithoutConstructor();
        $auth = new OidcAuthenticator($oidc, $this->createMock(EntityManagerInterface::class), $initializer);
        $request = Request::create('/oidc/check', 'GET', ['code'=>'test-code-must-not-be-recorded','state'=>'test-state-must-not-be-recorded']);
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $session->set('oidc_failure_diagnostic', ['stage'=>'local_user_resolution']);
        try { $auth->authenticate($request); self::fail('Invalid callback accepted'); }
        catch (AuthenticationException $error) {
            self::assertSame(['stage'=>'oidc_callback_processing','exception_class'=>\RuntimeException::class], $session->get('oidc_failure_diagnostic'));
            self::assertFalse($session->has('oidc_attempt'));
            $response = $auth->onAuthenticationFailure($request, $error);
            self::assertSame('/login', $response->headers->get('Location'));
            self::assertStringContainsString('OIDC_CALLBACK', implode(' ', $session->getFlashBag()->get('error')));
        }
    }
}
