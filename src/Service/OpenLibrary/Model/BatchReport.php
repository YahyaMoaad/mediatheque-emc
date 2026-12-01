<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary\Model;

use App\Enum\ImportStatus;

/** Report of a batch import: one line per ISBN, in the order of the list. */
final class BatchReport
{
    /** @var list<BatchLine> */
    private array $lines = [];

    public function add(BatchLine $line): void
    {
        $this->lines[] = $line;
    }

    /** @return list<BatchLine> */
    public function lines(): array
    {
        return $this->lines;
    }

    /** @return array<string, int> number of lines per status label, statuses without line left out */
    public function counts(): array
    {
        $counts = [];
        foreach (ImportStatus::cases() as $status) {
            $count = \count(array_filter($this->lines, static fn (BatchLine $line): bool => $line->status === $status));
            if ($count > 0) {
                $counts[$status->label()] = $count;
            }
        }

        return $counts;
    }

    public function count(ImportStatus $status): int
    {
        return \count(array_filter($this->lines, static fn (BatchLine $line): bool => $line->status === $status));
    }
}
