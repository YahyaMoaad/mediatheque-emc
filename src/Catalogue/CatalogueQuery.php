<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Enum\MediaType;
use App\Pagination\Page;
use Symfony\Component\HttpFoundation\Request;

/**
 * Criteria of a public catalogue search, read from the query string. Unknown values are ignored, not rejected:
 * a hand-edited URL still shows results.
 */
final readonly class CatalogueQuery
{
    public function __construct(
        public string $text = '',
        public ?MediaType $type = null,
        public ?int $siteId = null,
        public int $page = 1,
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $site = $request->query->get('site');

        return new self(
            text: trim(mb_substr((string) $request->query->get('q', ''), 0, 200)),
            type: MediaType::tryFrom((string) $request->query->get('type', '')),
            siteId: ctype_digit((string) $site) ? (int) $site : null,
            page: Page::normalize($request->query->get('page', 1)),
        );
    }

    /**
     * Words of the search text; every word must match (title, contributor or ISBN).
     *
     * @return list<string>
     */
    public function words(): array
    {
        return array_values(array_filter(preg_split('/\s+/u', $this->text) ?: [], static fn (string $w): bool => '' !== $w));
    }

    /** The text as an ISBN (hyphens and spaces removed), or null if it cannot be one. */
    public function isbn(): ?string
    {
        $isbn = strtoupper((string) preg_replace('/[\s-]/', '', $this->text));

        return preg_match('/^\d{9,12}[\dX]$/', $isbn) ? $isbn : null;
    }

    public function isEmpty(): bool
    {
        return '' === $this->text && null === $this->type && null === $this->siteId;
    }
}
