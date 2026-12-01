<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary\Model;

use App\Enum\MediaType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Catalogue record prefilled from Open Library, checked and corrected by the librarian before it is saved
 * (or saved as is by a batch import, flagged « à compléter » when required fields are missing).
 */
final class EditionDraft
{
    public function __construct(
        #[Assert\NotBlank]
        public string $isbn13 = '',
        #[Assert\NotBlank(message: 'Le titre est obligatoire.')]
        #[Assert\Length(max: 255)]
        public ?string $title = null,
        /** Title of the work, to find it among existing works or to create it (same as the title by default). */
        #[Assert\NotBlank(message: 'Le titre de l\'œuvre est obligatoire.')]
        #[Assert\Length(max: 255)]
        public ?string $workTitle = null,
        /** One full name per line, in display order. */
        public ?string $authors = null,
        #[Assert\Length(max: 255)]
        public ?string $publisher = null,
        #[Assert\Range(min: 1400, max: 2100)]
        public ?int $publishedYear = null,
        #[Assert\Positive]
        public ?int $pages = null,
        #[Assert\NotBlank]
        #[Assert\Language]
        public string $language = 'fr',
        public MediaType $mediaType = MediaType::Book,
        #[Assert\Url(requireTld: true)]
        #[Assert\Length(max: 500)]
        public ?string $coverUrl = null,
        #[Assert\Length(max: 50)]
        public ?string $openLibraryKey = null,
    ) {
    }

    public static function fromBook(OpenLibraryBook $book): self
    {
        return new self(
            isbn13: $book->isbn13,
            title: $book->fullTitle(),
            workTitle: $book->title,
            authors: implode("\n", $book->authors),
            publisher: $book->publisher,
            publishedYear: $book->publishedYear,
            pages: $book->pages,
            coverUrl: $book->coverUrl,
            openLibraryKey: $book->key,
        );
    }

    /** @return list<string> */
    public function authorNames(): array
    {
        $names = array_map(static fn (string $line): string => trim(preg_replace('/\s+/u', ' ', $line) ?? ''), preg_split('/\R/u', (string) $this->authors) ?: []);

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => '' !== $name)));
    }

    /** @return array<string, string> missing required fields: name => French label */
    public function missingFields(): array
    {
        return array_filter(OpenLibraryBook::REQUIRED_FIELDS, fn (string $field): bool => match ($field) {
            'title' => null === $this->title || '' === trim($this->title),
            'authors' => [] === $this->authorNames(),
            'publisher' => null === $this->publisher || '' === trim($this->publisher),
            default => null === $this->{$field},
        }, \ARRAY_FILTER_USE_KEY);
    }
}
