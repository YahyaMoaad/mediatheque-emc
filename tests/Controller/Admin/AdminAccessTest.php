<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Tests\Support\LoadsDemoFixtures;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Smoke tests of the back-office: every list page renders, and access follows the roles.
 */
final class AdminAccessTest extends WebTestCase
{
    use LoadsDemoFixtures;

    /** CRUD index pages open to librarians. */
    private const LIBRARIAN_PAGES = [
        'work', 'edition', 'contributor', 'contribution', 'publisher',
        'copy', 'transfer', 'copy-incident', 'site',
        'loan', 'reservation', 'fine',
        'member', 'subscription',
    ];

    /** CRUD index pages reserved to administrators. */
    private const ADMIN_PAGES = ['membership-plan', 'user'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::loadDemoFixtures(self::getContainer());
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testMemberIsForbidden(): void
    {
        $this->loginAs('adherent@mediatheque.test');
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianSeesDashboardWithoutAdministrationMenu(): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Prêts en retard');
        self::assertSelectorTextNotContains('nav', 'Utilisateurs');
        self::assertSelectorTextNotContains('nav', 'Formules');
    }

    /** @return iterable<string, array{string}> */
    public static function librarianPages(): iterable
    {
        foreach (self::LIBRARIAN_PAGES as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('librarianPages')]
    public function testLibrarianCanOpenEveryListPage(string $page): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $this->client->request('GET', '/admin/'.$page);

        self::assertResponseIsSuccessful();
    }

    /** @return iterable<string, array{string}> */
    public static function adminPages(): iterable
    {
        foreach (self::ADMIN_PAGES as $page) {
            yield $page => [$page];
        }
    }

    #[DataProvider('adminPages')]
    public function testLibrarianCannotOpenAdministrationPages(string $page): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $this->client->request('GET', '/admin/'.$page);

        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('adminPages')]
    public function testAdminCanOpenAdministrationPages(string $page): void
    {
        $this->loginAs('admin@mediatheque.test');
        $this->client->request('GET', '/admin/'.$page);

        self::assertResponseIsSuccessful();
    }

    public function testCopySearchAndStatusFilterWork(): void
    {
        $this->loginAs('biblio@mediatheque.test');

        $this->client->request('GET', '/admin/copy', ['query' => 'MED0000001']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'MED0000001');

        $this->client->request('GET', '/admin/copy', ['filters' => ['status' => ['comparison' => '=', 'value' => 'LOST']]]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->client->getCrawler()->filter('table tbody tr[data-id]'));
    }

    private function loginAs(string $email): void
    {
        $user = self::getContainer()->get(EntityManagerInterface::class)->getRepository(User::class)->findOneBy(['email' => $email]);
        $this->client->loginUser($user);
    }
}
