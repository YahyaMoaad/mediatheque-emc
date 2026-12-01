<?php

declare(strict_types=1);

namespace App\Pagination;

/**
 * One page of results and what the pagination links need.
 *
 * @template T
 */
final readonly class Page
{
    public int $pages;

    /**
     * @param list<T> $items
     */
    public function __construct(
        public array $items,
        public int $page,
        public int $perPage,
        public int $total,
    ) {
        $this->pages = max(1, (int) ceil($total / $perPage));
    }

    public static function normalize(mixed $page): int
    {
        return max(1, (int) $page);
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
