<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary\Model;

use function Symfony\Component\String\u;

/**
 * What Open Library knows about an edition (Books API, jscmd=data). Every field may be missing.
 */
final readonly class OpenLibraryBook
{
    /** Fields a catalogue record needs, with their French label (reports, « à compléter »). */
    public const REQUIRED_FIELDS = [
        'title' => 'titre',
        'authors' => 'auteurs',
        'publisher' => 'éditeur',
        'publishedYear' => 'année',
        'pages' => 'nombre de pages',
    ];

    /**
     * @param list<string> $authors full names, in the order given by Open Library
     */
    public function __construct(
        public string $isbn13,
        public ?string $title,
        public array $authors,
        public ?string $publisher,
        public ?int $publishedYear,
        public ?int $pages,
        public ?string $coverUrl,
        public ?string $key,
        public ?string $subtitle = null,
    ) {
    }

    /** Title of the edition: « La nuit sacrée : roman ». The work is looked up by the title alone. */
    public function fullTitle(): ?string
    {
        return null === $this->title || null === $this->subtitle ? $this->title : $this->title.' : '.$this->subtitle;
    }

    /** @param array<string, mixed> $data the entry « ISBN:… » of the API response */
    public static function fromApi(string $isbn13, array $data): self
    {
        $authors = [];
        foreach ((array) ($data['authors'] ?? []) as $author) {
            $name = self::text(\is_array($author) ? ($author['name'] ?? null) : null);
            if (null !== $name && !\in_array($name, $authors, true)) {
                $authors[] = $name;
            }
        }

        $publisher = null;
        foreach ((array) ($data['publishers'] ?? []) as $candidate) {
            $publisher = self::text(\is_array($candidate) ? ($candidate['name'] ?? null) : null);
            if (null !== $publisher) {
                break;
            }
        }

        $pages = $data['number_of_pages'] ?? null;
        $cover = $data['cover'] ?? [];

        return new self(
            isbn13: $isbn13,
            title: self::text($data['title'] ?? null),
            authors: $authors,
            publisher: $publisher,
            publishedYear: self::year($data['publish_date'] ?? null),
            pages: \is_int($pages) && $pages > 0 ? $pages : null,
            coverUrl: \is_array($cover) ? self::text($cover['medium'] ?? $cover['large'] ?? null) : null,
            key: self::text($data['key'] ?? null),
            subtitle: self::text($data['subtitle'] ?? null),
        );
    }

    /** @return array<string, string> missing required fields: name => French label */
    public function missingFields(): array
    {
        return array_filter(self::REQUIRED_FIELDS, fn (string $field): bool => match ($field) {
            'authors' => [] === $this->authors,
            default => null === $this->{$field},
        }, \ARRAY_FILTER_USE_KEY);
    }

    /** « 1972 », « March 2007 », « 07-01-1972 », « February 28, 1999 » → the 4-digit year. */
    private static function year(mixed $date): ?int
    {
        if (!\is_string($date) || !preg_match('/\b(1[4-9]\d{2}|20\d{2})\b/', $date, $match)) {
            return null;
        }

        return (int) $match[1];
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        // NFC: Open Library often sends decomposed accents (« e » + combining accent), stored composed here.
        $value = trim(preg_replace('/\s+/u', ' ', u($value)->normalize()->toString()) ?? '');

        return '' === $value ? null : $value;
    }
}
