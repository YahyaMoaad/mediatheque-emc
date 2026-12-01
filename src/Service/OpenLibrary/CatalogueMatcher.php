<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Publisher;
use App\Entity\Work;
use App\Enum\ContributionRole;
use Doctrine\ORM\EntityManagerInterface;

use function Symfony\Component\String\u;

/**
 * Finds the works, contributors and publishers already in the catalogue that an Open Library record refers to,
 * so that an import reuses them instead of creating duplicates.
 *
 * Names are compared once normalized (case, accents, punctuation): « L’étranger » = « L'Étranger ».
 * Candidates come from a LIKE on the longest word (accent-insensitive collation), then are compared in PHP.
 */
final class CatalogueMatcher
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Lower case ASCII words separated by one space: « Saint-Exupéry, Antoine » → « saint exupery antoine ». */
    public static function normalize(string $text): string
    {
        $ascii = u($text)->ascii()->lower()->toString();

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');
    }

    /** « Éditions du Seuil », « Editions Gallimard » → « seuil », « gallimard ». */
    public static function normalizePublisher(string $name): string
    {
        $normalized = self::normalize($name);
        $stripped = preg_replace('/^(les )?(editions?|ed) ((du|des|de la|de l|de|d) )?/', '', $normalized) ?? $normalized;

        return '' === $stripped ? $normalized : $stripped;
    }

    /**
     * The existing contributor whose « first last » or « last first » name is the given full name.
     * Without first name (« Ben Jelloun »), falls back on the last name alone when only one contributor has it.
     */
    public function findContributor(string $fullName): ?Contributor
    {
        $wanted = self::normalize($fullName);
        if ('' === $wanted) {
            return null;
        }

        $candidates = $this->candidates(Contributor::class, ['lastName', 'firstName'], $wanted);
        foreach ($candidates as $contributor) {
            $first = (string) $contributor->getFirstName();
            $last = $contributor->getLastName();
            if (\in_array($wanted, [self::normalize($first.' '.$last), self::normalize($last.' '.$first)], true)) {
                return $contributor;
            }
        }

        $split = ContributorNameSplitter::split($fullName);
        if (null === $split['firstName']) {
            $sameLastName = array_values(array_filter(
                $candidates,
                static fn (Contributor $contributor): bool => self::normalize($contributor->getLastName()) === $wanted,
            ));
            if (1 === \count($sameLastName)) {
                return $sameLastName[0];
            }
        }

        return null;
    }

    public function findPublisher(string $name): ?Publisher
    {
        $wanted = self::normalizePublisher($name);
        if ('' === $wanted) {
            return null;
        }

        foreach ($this->candidates(Publisher::class, ['name'], $wanted) as $publisher) {
            if (self::normalizePublisher($publisher->getName()) === $wanted) {
                return $publisher;
            }
        }

        return null;
    }

    /** The work with this title (or original title) whose first author is $firstAuthor. */
    public function findWork(string $title, Contributor $firstAuthor): ?Work
    {
        $wanted = self::normalize($title);
        if ('' === $wanted || null === $firstAuthor->getId()) {
            return null;
        }

        $works = $this->em->createQueryBuilder()
            ->select('w')
            ->from(Work::class, 'w')
            ->join('w.contributions', 'c')
            ->where('c.contributor = :author')
            ->andWhere('c.role = :role')
            ->setParameter('author', $firstAuthor)
            ->setParameter('role', ContributionRole::Author)
            ->getQuery()
            ->getResult();

        foreach ($works as $work) {
            $titles = [self::normalize($work->getTitle()), self::normalize((string) $work->getOriginalTitle())];
            if (\in_array($wanted, $titles, true) && $this->firstAuthor($work) === $firstAuthor) {
                return $work;
            }
        }

        return null;
    }

    /** First credited author of a work (lowest position), if any. */
    public function firstAuthor(Work $work): ?Contributor
    {
        $authors = $this->authorContributions($work);

        return [] === $authors ? null : $authors[0]->getContributor();
    }

    /** @return list<Contribution> the AUTHOR credits of a work, in display order */
    public function authorContributions(Work $work): array
    {
        $authors = array_values(array_filter(
            $work->getContributions()->toArray(),
            static fn (Contribution $contribution): bool => ContributionRole::Author === $contribution->getRole(),
        ));
        usort($authors, static fn (Contribution $a, Contribution $b): int => $a->getPosition() <=> $b->getPosition());

        return $authors;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param list<string>    $fields
     *
     * @return list<T>
     */
    private function candidates(string $class, array $fields, string $normalized): array
    {
        $words = explode(' ', $normalized);
        usort($words, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        $qb = $this->em->createQueryBuilder()->select('x')->from($class, 'x')->setParameter('word', '%'.$words[0].'%');
        foreach ($fields as $field) {
            $qb->orWhere(sprintf('x.%s LIKE :word', $field));
        }

        return $qb->getQuery()->getResult();
    }
}
