<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Publisher;
use App\Entity\Work;
use App\Exception\ImportException;
use App\Service\OpenLibrary\EditionImporter;
use App\Service\OpenLibrary\Model\EditionDraft;
use App\Service\OpenLibrary\Model\OpenLibraryBook;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Tests\Service\ServiceTestCase;

/**
 * Creation and update of catalogue records from the recorded Open Library answers, on the demo catalogue.
 */
final class EditionImporterTest extends ServiceTestCase
{
    public function testReusesExistingWorkContributorAndPublisher(): void
    {
        $counts = $this->counts();

        $edition = $this->importer()->create(EditionDraft::fromBook($this->book('9782020097161')));

        self::assertSame('La nuit sacrée : roman', $edition->getTitle());
        self::assertSame('La Nuit sacrée', $edition->getWork()->getTitle()); // existing work of Tahar Ben Jelloun
        self::assertSame('Seuil', $edition->getPublisher()->getName()); // « Editions du Seuil » = « Seuil »
        self::assertSame(1987, $edition->getPublishedYear());
        self::assertSame(188, $edition->getPages());
        self::assertSame('https://covers.openlibrary.org/b/id/963418-M.jpg', $edition->getCoverUrl());
        self::assertSame('9782020097161', $edition->getIsbn13());
        self::assertNotNull($edition->getOpenLibraryKey());
        self::assertFalse($edition->isToComplete());
        self::assertSame($counts, $this->counts(), 'No new work, contributor or publisher.');
    }

    public function testReusesContributorStoredWithAnotherNameSplit(): void
    {
        $counts = $this->counts();

        $edition = $this->importer()->create(EditionDraft::fromBook($this->book('9782070612758')));

        self::assertSame('Le Petit Prince', $edition->getWork()->getTitle());
        self::assertSame('Gallimard', $edition->getPublisher()->getName());
        self::assertSame($counts, $this->counts());
    }

    public function testCreatesNewWorkWithAuthorsInOrder(): void
    {
        [$works, $contributors, $publishers] = $this->counts();

        $edition = $this->importer()->create(EditionDraft::fromBook($this->book('9780262033848')));
        $this->em->clear();
        $work = $this->em->find(Work::class, $edition->getWork()->getId());

        $authors = array_map(
            static fn (Contribution $c): string => $c->getPosition().':'.$c->getContributor()->getLastName().'/'.$c->getContributor()->getFirstName(),
            $work->getContributions()->toArray(),
        );
        sort($authors);
        self::assertSame(['0:Cormen/Thomas H.', '1:Leiserson/Charles E.', '2:Rivest/Ronald L.', '3:Stein/Clifford'], $authors);
        self::assertSame([$works + 1, $contributors + 4, $publishers + 1], $this->counts());
        self::assertSame('The MIT Press', $this->em->find(Edition::class, $edition->getId())->getPublisher()->getName());
    }

    public function testNewContributorKeepsParticleInLastName(): void
    {
        $book = new OpenLibraryBook('9782070408504', 'Terre des hommes', ['Antoine de Saint-Ex'], 'Gallimard', 1939, 200, null, null);

        $edition = $this->importer()->create(EditionDraft::fromBook($book));
        $author = $edition->getWork()->getContributions()->first()->getContributor();

        self::assertSame('Antoine', $author->getFirstName());
        self::assertSame('de Saint-Ex', $author->getLastName());
    }

    public function testIncompleteRecordIsFlaggedToComplete(): void
    {
        $edition = $this->importer()->create(EditionDraft::fromBook($this->book('9782020107952')));

        self::assertTrue($edition->isToComplete());
        self::assertNull($edition->getPages());
        self::assertSame('La Nuit sacrée', $edition->getWork()->getTitle(), '« Ben Jelloun » alone is the only contributor with this last name.');
    }

    public function testRecordCompletedByTheLibrarianIsNotFlagged(): void
    {
        $draft = EditionDraft::fromBook($this->book('9782020107952'));
        $draft->publishedYear = 1987;
        $draft->pages = 190;

        self::assertFalse($this->importer()->create($draft)->isToComplete());
    }

    public function testIsbnAlreadyInTheCatalogueIsRefused(): void
    {
        $this->importer()->create(EditionDraft::fromBook($this->book('9782070612758')));

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('déjà au catalogue');
        $this->importer()->create(EditionDraft::fromBook($this->book('9782070612758')));
    }

    public function testDiffListsOnlyRealDifferencesAndCatalogueWinsByDefault(): void
    {
        $edition = $this->existingPetitPrince(year: 1999, pages: 120, publisher: 'Gallimard');

        $diffs = $this->importer()->diff($edition, $this->book('9782070612758'));
        $byField = array_column(array_map(static fn ($d): array => (array) $d, $diffs), null, 'field');

        // Same title, authors (other name order) and publisher (« Editions Gallimard ») once normalized; same pages.
        self::assertSame(['publishedYear', 'coverUrl'], array_keys($byField));
        self::assertSame('1999', $byField['publishedYear']['catalogue']);
        self::assertSame('2007', $byField['publishedYear']['openLibrary']);
        self::assertNull($byField['coverUrl']['catalogue']);
    }

    public function testApplyUpdatesOnlyTickedFields(): void
    {
        $edition = $this->existingPetitPrince(year: 1999, pages: 90, publisher: 'Gallimard');

        $this->importer()->apply($edition, $this->book('9782070612758'), ['coverUrl', 'pages']);
        $this->em->clear();
        $edition = $this->em->find(Edition::class, $edition->getId());

        self::assertSame(120, $edition->getPages());
        self::assertSame('https://covers.openlibrary.org/b/id/2137711-M.jpg', $edition->getCoverUrl());
        self::assertSame(1999, $edition->getPublishedYear(), 'Not ticked: the catalogue value is kept.');
        self::assertSame('Le Petit Prince', $edition->getTitle());
        self::assertSame('/books/OL9567312M', $edition->getOpenLibraryKey());
    }

    public function testApplyCanReplaceTheAuthorsOfTheWork(): void
    {
        $edition = $this->existingPetitPrince(year: 2007, pages: 120, publisher: 'Gallimard');
        $book = new OpenLibraryBook('9782070612758', 'Le Petit Prince', ['Antoine de Saint-Exupéry', 'Fouad Laroui'], null, null, null, null, null);

        self::assertSame(['authors'], array_map(static fn ($d): string => $d->field, $this->importer()->diff($edition, $book)));
        $this->importer()->apply($edition, $book, ['authors']);

        $names = array_map(static fn (Contribution $c): string => $c->getContributor()->getFullName(), array_values(array_filter(
            $edition->getWork()->getContributions()->toArray(),
            static fn (Contribution $c): bool => 'AUTHOR' === $c->getRole()->value,
        )));
        self::assertSame(['Antoine de Saint-Exupéry', 'Fouad Laroui'], $names);
    }

    private function existingPetitPrince(int $year, int $pages, string $publisher): Edition
    {
        $edition = $this->em->createQueryBuilder()
            ->select('e')->from(Edition::class, 'e')->join('e.work', 'w')
            ->where('w.title = :title')->setParameter('title', 'Le Petit Prince')
            ->setMaxResults(1)->getQuery()->getSingleResult();
        $edition->setTitle('Le Petit Prince')->setIsbn13('9782070612758')->setPublishedYear($year)->setPages($pages)
            ->setCoverUrl(null)
            ->setPublisher($this->em->getRepository(Publisher::class)->findOneBy(['name' => $publisher]));
        $this->em->flush();

        return $edition;
    }

    private function book(string $isbn13): OpenLibraryBook
    {
        return $this->service(OpenLibraryClient::class)->fetch($isbn13) ?? self::fail('Recorded answer expected for '.$isbn13);
    }

    private function importer(): EditionImporter
    {
        return $this->service(EditionImporter::class);
    }

    /** @return array{int, int, int} works, contributors, publishers */
    private function counts(): array
    {
        return array_map(fn (string $class): int => $this->em->getRepository($class)->count(), [Work::class, Contributor::class, Publisher::class]);
    }
}
