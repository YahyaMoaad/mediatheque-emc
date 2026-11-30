<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\DataFixtures\UserFixtures;
use App\Entity\User;
use App\Tests\Support\LoadsDemoFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SecurityControllerTest extends WebTestCase
{
    use LoadsDemoFixtures;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadDemoFixtures(self::getContainer());
    }

    public function testLoginPageIsDisplayed(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Connexion');
    }

    public function testLibrarianCanLogInAndOut(): void
    {
        $this->submitLogin('biblio@mediatheque.test', UserFixtures::DEMO_PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('header', 'biblio@mediatheque.test');
        self::assertSelectorExists('a[href="/admin"]');

        $this->client->request('GET', '/logout');
        $this->client->followRedirect();
        self::assertSelectorTextContains('header', 'Se connecter');
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->submitLogin('biblio@mediatheque.test', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorExists('.alert');
    }

    public function testInactiveAccountCannotLogIn(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'admin@mediatheque.test']);
        $user->setActive(false);
        $em->flush();

        try {
            $this->submitLogin('admin@mediatheque.test', UserFixtures::DEMO_PASSWORD);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert', 'désactivé');
        } finally {
            $user->setActive(true);
            $em->flush();
        }
    }

    private function submitLogin(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        // No JavaScript in the test browser: stateless CSRF falls back to the Origin header check.
        $this->client->submit($form, [], ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
