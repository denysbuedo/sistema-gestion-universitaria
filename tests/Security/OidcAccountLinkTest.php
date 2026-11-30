<?php

namespace App\Tests\Security;

use App\Entity\Security\User;
use App\Security\OidcAuthenticator;
use App\Security\OidcClient;
use App\Security\UserSessionInitializer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;

final class OidcAccountLinkTest extends TestCase
{
    /** @dataProvider existingLinkProvider */
    public function testAnExistingLinkCannotBeReplaced(string $issuer, string $subject): void
    {
        $user = (new User())->setOidcIssuer($issuer)->setOidcSubject($subject);
        [$auth, $em] = $this->authenticator($user);
        $em->expects(self::never())->method('flush');
        try {
            $this->resolve($auth);
            self::fail('An existing identity was replaced');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('ya tiene una identidad vinculada', $error->getMessage());
            self::assertSame($issuer, $user->getOidcIssuer());
            self::assertSame($subject, $user->getOidcSubject());
        }
    }

    public function existingLinkProvider(): iterable
    {
        yield 'another account in the same realm' => ['https://identity.example.invalid/realm', 'existing-test-account'];
        yield 'another issuer' => ['https://other.example.invalid/realm', 'incoming-test-account'];
    }

    public function testAnUnusedLocalAccountCanBeLinked(): void
    {
        $user = new User();
        [$auth, $em] = $this->authenticator($user);
        $em->expects(self::once())->method('flush');
        self::assertSame($user, $this->resolve($auth));
        self::assertSame('https://identity.example.invalid/realm', $user->getOidcIssuer());
        self::assertSame('incoming-test-account', $user->getOidcSubject());
    }

    public function testLinkingTheSameIdentityAgainIsIdempotent(): void
    {
        $user = (new User())->setOidcIssuer('https://identity.example.invalid/realm')->setOidcSubject('incoming-test-account');
        [$auth] = $this->authenticator($user);
        self::assertSame($user, $this->resolve($auth));
    }

    private function authenticator(User $user): array
    {
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('find')->with(1)->willReturn($user);
        $repo->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(User::class)->willReturn($repo);
        $oidc = new OidcClient(new MockHttpClient(), true, 'https://identity.example.invalid/realm', 'test', 'test', 'https://sgu.example.invalid/oidc/check', 'https://sgu.example.invalid/', 'test', 'S256');
        $initializer = (new \ReflectionClass(UserSessionInitializer::class))->newInstanceWithoutConstructor();
        return [new OidcAuthenticator($oidc, $em, $initializer), $em];
    }

    private function resolve(OidcAuthenticator $auth): User
    {
        $method = new \ReflectionMethod(OidcAuthenticator::class, 'resolveUser');
        $method->setAccessible(true);
        return $method->invoke($auth, ['mode' => 'link', 'userId' => 1, 'issuer' => 'https://identity.example.invalid/realm', 'subject' => 'incoming-test-account']);
    }
}
