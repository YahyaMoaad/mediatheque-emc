<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Edition;
use App\Entity\Publisher;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Exception\ImportException;
use App\Service\OpenLibrary\Model\EditionDraft;
use App\Service\OpenLibrary\Model\FieldDiff;
use App\Service\OpenLibrary\Model\OpenLibraryBook;
use App\Service\TransactionalTrait;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Turns Open Library data into catalogue records. Open Library only prefills: the catalogue is the reference.
 *
 * - create(): a new edition, reusing the work, contributors and publisher already in the catalogue;
 * - diff() / apply(): for an ISBN already in the catalogue, the differing fields, and the update of the ones
 *   the librarian ticked (none by default).
 */
final class EditionImporter
{
    use TransactionalTrait;

    /** Fields compared by diff(), with their French label. */
    public const DIFF_FIELDS = [
        'title' => 'Titre',
        'authors' => 'Auteurs',
        'publisher' => 'Éditeur',
        'publishedYear' => 'Année',
        'pages' => 'Pages',
        'coverUrl' => 'Couverture',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CatalogueMatcher $matcher,
    ) {
    }

    public function findByIsbn(string $isbn13): ?Edition
    {
        return $this->em->getRepository(Edition::class)->findOneBy(['isbn13' => $isbn13]);
    }

    /**
     * What create() would reuse, to show it to the librarian before saving.
     *
     * @return array{authors: array<string, ?Contributor>, publisher: ?Publisher, work: ?Work}
     */
    public function preview(EditionDraft $draft): array
    {
        $authors = [];
        foreach ($draft->authorNames() as $name) {
            $authors[$name] = $this->matcher->findContributor($name);
        }
        $firstAuthor = [] === $authors ? null : reset($authors);

        return [
            'authors' => $authors,
            'publisher' => $draft->publisher ? $this->matcher->findPublisher($draft->publisher) : null,
            'work' => $firstAuthor && $draft->workTitle ? $this->matcher->findWork($draft->workTitle, $firstAuthor) : null,
        ];
    }

    /**
     * Saves a new edition. Flagged « à compléter » when a required field is still empty.
     *
     * @throws ImportException when the ISBN is already in the catalogue
     */
    public function create(EditionDraft $draft): Edition
    {
        $placeholder = sprintf('Sans titre (ISBN %s)', $draft->isbn13);

        try {
            return $this->transactional(function () use ($draft, $placeholder): Edition {
                if (null !== $this->findByIsbn($draft->isbn13)) {
                    throw new ImportException(sprintf('L\'ISBN %s est déjà au catalogue.', $draft->isbn13));
                }

                $authors = array_map($this->contributor(...), $draft->authorNames());
                $workTitle = $this->clean($draft->workTitle) ?? $this->clean($draft->title) ?? $placeholder;
                $work = [] === $authors ? null : $this->matcher->findWork($workTitle, $authors[0]);
                if (null === $work) {
                    $work = (new Work())->setTitle($workTitle);
                    $this->em->persist($work);
                    $this->credit($work, $authors);
                }

                $edition = (new Edition())
                    ->setWork($work)
                    ->setTitle($this->clean($draft->title) ?? $workTitle)
                    ->setIsbn13($draft->isbn13)
                    ->setMediaType($draft->mediaType)
                    ->setLanguage($draft->language)
                    ->setPublisher(null === $this->clean($draft->publisher) ? null : $this->publisher($draft->publisher))
                    ->setPublishedYear($draft->publishedYear)
                    ->setPages($draft->pages)
                    ->setCoverUrl($this->clean($draft->coverUrl))
                    ->setOpenLibraryKey($this->clean($draft->openLibraryKey))
                    ->setToComplete([] !== $draft->missingFields());
                $this->em->persist($edition);

                return $edition;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new ImportException(sprintf('L\'ISBN %s vient d\'être ajouté au catalogue par quelqu\'un d\'autre.', $draft->isbn13), 0, $e);
        }
    }

    /**
     * Fields that Open Library fills in differently from the catalogue. A field Open Library leaves empty is never
     * listed (it would only erase data); differences of case, accents or punctuation are ignored.
     *
     * @return list<FieldDiff>
     */
    public function diff(Edition $edition, OpenLibraryBook $book): array
    {
        $diffs = [];
        $catalogue = $this->catalogueValues($edition);

        $current = CatalogueMatcher::normalize($edition->getTitle());
        if (null !== $book->title && !\in_array($current, [CatalogueMatcher::normalize($book->title), CatalogueMatcher::normalize((string) $book->fullTitle())], true)) {
            $diffs[] = $this->fieldDiff('title', $catalogue['title'], (string) $book->fullTitle());
        }
        if ([] !== $book->authors && !$this->sameAuthors($edition->getWork(), $book->authors)) {
            $diffs[] = $this->fieldDiff('authors', $catalogue['authors'], implode(', ', $book->authors));
        }
        if (null !== $book->publisher && CatalogueMatcher::normalizePublisher($book->publisher) !== CatalogueMatcher::normalizePublisher((string) $catalogue['publisher'])) {
            $diffs[] = $this->fieldDiff('publisher', $catalogue['publisher'], $book->publisher);
        }
        if (null !== $book->publishedYear && $book->publishedYear !== $edition->getPublishedYear()) {
            $diffs[] = $this->fieldDiff('publishedYear', $catalogue['publishedYear'], (string) $book->publishedYear);
        }
        if (null !== $book->pages && $book->pages !== $edition->getPages()) {
            $diffs[] = $this->fieldDiff('pages', $catalogue['pages'], (string) $book->pages);
        }
        if (null !== $book->coverUrl && $book->coverUrl !== $edition->getCoverUrl()) {
            $diffs[] = $this->fieldDiff('coverUrl', $catalogue['coverUrl'], $book->coverUrl);
        }

        return $diffs;
    }

    /**
     * Copies the ticked fields from Open Library; the others keep the catalogue value. Also records the Open Library
     * key (origin of the data). Authors are those of the work, shared by all its editions.
     *
     * @param list<string> $fields names among DIFF_FIELDS
     */
    public function apply(Edition $edition, OpenLibraryBook $book, array $fields): void
    {
        $this->transactional(function () use ($edition, $book, $fields): void {
            $ticked = static fn (string $field): bool => \in_array($field, $fields, true);

            if ($ticked('title') && null !== $book->title) {
                $edition->setTitle((string) $book->fullTitle());
            }
            if ($ticked('authors') && [] !== $book->authors && null !== $edition->getWork()) {
                $this->replaceAuthors($edition->getWork(), $book->authors);
            }
            if ($ticked('publisher') && null !== $book->publisher) {
                $edition->setPublisher($this->publisher($book->publisher));
            }
            if ($ticked('publishedYear') && null !== $book->publishedYear) {
                $edition->setPublishedYear($book->publishedYear);
            }
            if ($ticked('pages') && null !== $book->pages) {
                $edition->setPages($book->pages);
            }
            if ($ticked('coverUrl') && null !== $book->coverUrl) {
                $edition->setCoverUrl($book->coverUrl);
            }
            if (null !== $book->key) {
                $edition->setOpenLibraryKey($book->key);
            }
        });
    }

    /** @return array<string, ?string> catalogue values formatted for display */
    private function catalogueValues(Edition $edition): array
    {
        $authors = array_map(
            static fn (Contribution $contribution): string => $contribution->getContributor()->getFullName(),
            $edition->getWork() ? $this->matcher->authorContributions($edition->getWork()) : [],
        );

        return [
            'title' => $edition->getTitle(),
            'authors' => [] === $authors ? null : implode(', ', $authors),
            'publisher' => $edition->getPublisher()?->getName(),
            'publishedYear' => null === $edition->getPublishedYear() ? null : (string) $edition->getPublishedYear(),
            'pages' => null === $edition->getPages() ? null : (string) $edition->getPages(),
            'coverUrl' => $edition->getCoverUrl(),
        ];
    }

    private function fieldDiff(string $field, ?string $catalogue, string $openLibrary): FieldDiff
    {
        return new FieldDiff($field, self::DIFF_FIELDS[$field], $catalogue, $openLibrary);
    }

    /** Same authors in any order, a catalogue name matching in « first last » or « last first » order. */
    private function sameAuthors(?Work $work, array $names): bool
    {
        $contributors = array_map(static fn (Contribution $c): Contributor => $c->getContributor(), $work ? $this->matcher->authorContributions($work) : []);
        if (\count($contributors) !== \count($names)) {
            return false;
        }

        $known = [];
        foreach ($contributors as $contributor) {
            $known[] = CatalogueMatcher::normalize($contributor->getFullName());
            $known[] = CatalogueMatcher::normalize($contributor->getLastName().' '.$contributor->getFirstName());
        }
        foreach ($names as $name) {
            if (!\in_array(CatalogueMatcher::normalize($name), $known, true)) {
                return false;
            }
        }

        return true;
    }

    /** @param list<string> $names */
    private function replaceAuthors(Work $work, array $names): void
    {
        foreach ($this->matcher->authorContributions($work) as $contribution) {
            $work->getContributions()->removeElement($contribution);
            $this->em->remove($contribution);
        }
        $this->credit($work, array_map($this->contributor(...), $names));
    }

    /** @param list<Contributor> $authors */
    private function credit(Work $work, array $authors): void
    {
        foreach (array_values($authors) as $position => $author) {
            $contribution = (new Contribution())
                ->setContributor($author)
                ->setWork($work)
                ->setRole(ContributionRole::Author)
                ->setPosition($position);
            $work->getContributions()->add($contribution); // keeps the in-memory work up to date (batch import)
            $this->em->persist($contribution);
        }
    }

    /** The existing contributor with this name, or a new one (first / last name split, particles included). */
    private function contributor(string $fullName): Contributor
    {
        $contributor = $this->matcher->findContributor($fullName);
        if (null === $contributor) {
            $name = ContributorNameSplitter::split($fullName);
            $contributor = (new Contributor())
                ->setLastName(mb_substr($name['lastName'], 0, 100))
                ->setFirstName(null === $name['firstName'] ? null : mb_substr($name['firstName'], 0, 100));
            $this->em->persist($contributor);
            $this->em->flush(); // visible to the next lookups (several authors, batch import)
        }

        return $contributor;
    }

    private function publisher(string $name): Publisher
    {
        $publisher = $this->matcher->findPublisher($name);
        if (null === $publisher) {
            $publisher = (new Publisher())->setName(mb_substr(trim($name), 0, 150));
            $this->em->persist($publisher);
            $this->em->flush();
        }

        return $publisher;
    }

    private function clean(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
