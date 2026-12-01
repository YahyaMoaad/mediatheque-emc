<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary\Model;

use App\Enum\ImportStatus;

/** One line of a batch import report. */
final readonly class BatchLine
{
    /**
     * @param list<string> $missing French labels of the missing fields (incomplete record)
     */
    public function __construct(
        public string $input,
        public ?string $isbn13,
        public ImportStatus $status,
        public ?int $editionId = null,
        public ?string $title = null,
        public array $missing = [],
        public ?string $message = null,
    ) {
    }

    /** Detail shown in the report: missing fields, or the reason of the status. */
    public function detail(): string
    {
        return match (true) {
            [] !== $this->missing => 'Manque : '.implode(', ', $this->missing),
            null !== $this->message => $this->message,
            default => '',
        };
    }
}
