<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\MediaType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Public catalogue: search, filters, pagination and edition page, without logging in.
 */
final class CatalogueControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testHomePageOffersTheSearchForm(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[action="/catalogue"] input[name="q"]');
    }

    public function testSearchByTitle(): void
    {
        $this->client->request('GET', '/catalogue', ['q' => 'Petit Prince']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#results', 'Le Petit Prince');
        foreach ($this->titles() as $title) {
            self::assertStringContainsStringIgnoringCase('petit prince', $title);
        }
    }

    public function testSearchByContributorFindsWorkLevelCredits(): void
    {
        $this->client->request('GET', '/catalogue', ['q' => 'Camus']);

        $titles = $this->titles();
        self::assertContains('L\'Étranger', $titles);
        self::assertContains('La Peste', $titles);
        self::assertSelectorTextContains('#results', 'Albert Camus');
    }

    public function testEveryWordMustMatch(): void
    {
        $this->client->request('GET', '/catalogue', ['q' => 'Camus peste']);

        self::assertSame(['La Peste'], array_values(array_unique($this->titles())));
    }

    public function testSearchByIsbnWithHyphens(): void
    {
        $edition = $this->em->getRepository(Edition::class)->createQueryBuilder('e')
            ->where('e.isbn13 IS NOT NULL')->setMaxResults(1)->getQuery()->getSingleResult();
        $isbn = $edition->getIsbn13();
        $hyphenated = substr($isbn, 0, 3).'-'.substr($isbn, 3, 1).'-'.substr($isbn, 4, 4).'-'.substr($isbn, 8, 4).'-'.substr($isbn, 12);

        $this->client->request('GET', '/catalogue', ['q' => $hyphenated]);

        self::assertSame([$edition->getTitle()], $this->titles());
    }

    public function testTypeFilter(): void
    {
        $this->client->request('GET', '/catalogue', ['type' => 'DVD']);

        self::assertResponseIsSuccessful();
        $expected = $this->em->getRepository(Edition::class)->count(['mediaType' => MediaType::Dvd]);
        self::assertSelectorTextContains('#result-count', $expected.' documents');
        self::assertSelectorTextContains('#results', 'Intouchables');
        self::assertSelectorTextNotContains('#results', 'Livre');
    }

    public function testSiteFilterKeepsOnlyEditionsWithACopyOnThatSite(): void
    {
        $site = $this->em->getRepository(Site::class)->findOneBy([]);
        $expected = (int) $this->em->createQuery(
            'SELECT COUNT(DISTINCT IDENTITY(c.edition)) FROM App\Entity\Copy c WHERE c.currentSite = :site AND c.status NOT IN (:gone)'
        )->setParameter('site', $site)->setParameter('gone', [CopyStatus::Lost->value, CopyStatus::Withdrawn->value])->getSingleScalarResult();
        $all = $this->em->getRepository(Edition::class)->count([]);

        $this->client->request('GET', '/catalogue', ['site' => $site->getId()]);

        self::assertGreaterThan(0, $expected);
        self::assertLessThan($all, $expected);
        self::assertSelectorTextContains('#result-count', $expected.' documents');
    }

    public function testPaginationShowsTwentyResultsPerPage(): void
    {
        $total = $this->em->getRepository(Edition::class)->count([]);
        $lastPage = (int) ceil($total / 20);

        $crawler = $this->client->request('GET', '/catalogue');
        self::assertCount(20, $crawler->filter('#results li'));
        self::assertSelectorExists('.pagination');

        $crawler = $this->client->request('GET', '/catalogue', ['page' => $lastPage]);
        self::assertCount($total - 20 * ($lastPage - 1), $crawler->filter('#results li'));
        self::assertSelectorTextContains('#result-count', sprintf('page %d sur %d', $lastPage, $lastPage));
    }

    public function testUnknownFilterValuesAreIgnored(): void
    {
        $this->client->request('GET', '/catalogue', ['type' => 'VINYL', 'site' => 'x', 'page' => '-3']);

        self::assertResponseIsSuccessful();
        self::assertCount(20, $this->client->getCrawler()->filter('#results li'));
    }

    public function testNoResult(): void
    {
        $this->client->request('GET', '/catalogue', ['q' => 'zzzzzz introuvable']);

        self::assertSelectorTextContains('#result-count', 'Aucun document');
    }

    public function testEditionPageShowsContributorsOtherEditionsAndAvailability(): void
    {
        // An edition whose work has several editions.
        $edition = $this->em->createQuery(
            'SELECT e FROM App\Entity\Edition e WHERE (SELECT COUNT(o.id) FROM App\Entity\Edition o WHERE o.work = e.work) > 1 ORDER BY e.id'
        )->setMaxResults(1)->getSingleResult();
        $copies = $this->em->getRepository(Copy::class)->findBy(['edition' => $edition]);
        $available = \count(array_filter($copies, static fn (Copy $c): bool => CopyStatus::Available === $c->getStatus()));

        $crawler = $this->client->request('GET', '/catalogue/edition/'.$edition->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $edition->getTitle());
        self::assertSelectorExists('#contributors li');
        self::assertSelectorExists('#other-editions a');
        self::assertCount(2, $crawler->filter('#availability tbody tr'), 'one row per site');
        $shelf = array_sum($crawler->filter('#availability tbody tr td:nth-child(3)')->each(static fn ($td): int => (int) $td->text()));
        self::assertSame($available, $shelf);
        self::assertSelectorTextContains('#availability', 'Connectez-vous');
    }

    public function testUnknownEditionIs404(): void
    {
        $this->client->request('GET', '/catalogue/edition/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /** @return list<string> */
    private function titles(): array
    {
        return $this->client->getCrawler()->filter('#results .result-title')->each(static fn ($a): string => $a->text());
    }
}
