<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Service\StatisticsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Statistics page of the back-office: access by role, and the figures shown are those of the demo data.
 */
final class StatisticsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/admin/statistiques');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testMemberIsForbidden(): void
    {
        $this->loginAs('adherent@mediatheque.test');
        $this->client->request('GET', '/admin/statistiques');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLibrarianSeesFiguresConsistentWithTheData(): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $crawler = $this->client->request('GET', '/admin/statistiques');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#turnover h2', 'Taux de rotation');

        $loans = (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM loan WHERE loaned_at >= ? AND loaned_at < ?',
            [(new \DateTimeImmutable('today -12 months +1 day'))->format('Y-m-d'), (new \DateTimeImmutable('tomorrow'))->format('Y-m-d')],
        );
        $shownGlobal = (int) $crawler->filter('#turnover-global [data-loans]')->attr('data-loans');
        self::assertGreaterThan(0, $loans);
        self::assertSame($loans, $shownGlobal);

        $bySite = array_sum($crawler->filter('#turnover-site [data-loans]')->each(static fn ($td): int => (int) $td->attr('data-loans')));
        $byType = array_sum($crawler->filter('#turnover-type [data-loans]')->each(static fn ($td): int => (int) $td->attr('data-loans')));
        self::assertSame($shownGlobal, $bySite);
        self::assertSame($shownGlobal, $byType);

        self::assertCount(10, $crawler->filter('#top tbody tr'));
        $never = self::getContainer()->get(StatisticsService::class)->neverBorrowed(1)->total;
        self::assertSelectorTextSame('#never-total', (string) $never);
    }

    public function testPeriodCanBeChosenAndInvertedDatesAreSwapped(): void
    {
        $this->loginAs('biblio@mediatheque.test');

        $crawler = $this->client->request('GET', '/admin/statistiques', ['from' => '2000-01-01', 'to' => '2000-12-31']);
        self::assertResponseIsSuccessful();
        self::assertSame('0', $crawler->filter('#turnover-global [data-loans]')->attr('data-loans'));
        self::assertSelectorTextContains('#top', 'Aucun prêt');

        $this->client->request('GET', '/admin/statistiques', ['from' => '2000-12-31', 'to' => '2000-01-01']);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#turnover h2', 'du 01/01/2000 au 31/12/2000');
    }

    public function testDashboardLinksToStatistics(): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $this->client->request('GET', '/admin');

        self::assertSelectorExists('a[href*="/admin/statistiques"]');
    }

    private function loginAs(string $email): void
    {
        $this->client->loginUser($this->em->getRepository(User::class)->findOneBy(['email' => $email]));
    }
}
