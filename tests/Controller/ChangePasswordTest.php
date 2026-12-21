<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

class ChangePasswordTest extends WebTestCase
{
    public function testPasswordFormUsesEasyAdminStyles(): void
    {
        $client = self::createClient();
        $user = (new User())->setEmail('admin@example.test')->setPassword('unused')->setRoles(['ROLE_ADMIN']);

        $provider = $this->createStub(UserProviderInterface::class);
        $provider->method('supportsClass')->willReturn(true);
        $provider->method('refreshUser')->willReturn($user);
        self::getContainer()->set('security.user.provider.concrete.app_user_provider', $provider);

        $repository = $this->createStub(UserRepository::class);
        $repository->method('find')->willReturn($user);
        self::getContainer()->set(UserRepository::class, $repository);

        $client->loginUser($user);
        $client->request('GET', self::getContainer()->get('router')->generate('admin_user_change_password', ['id' => 42]));

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(2, '.form-group .form-widget input.form-control[type="password"]');
        self::assertSelectorTextContains('form button.btn.btn-primary[type="submit"]', 'Modifier');
        self::assertSelectorExists('input[name="change_password[_token]"]');
    }
}
