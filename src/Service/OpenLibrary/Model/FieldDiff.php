<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary\Model;

/** A field whose value differs between the catalogue and Open Library (values formatted for display). */
final readonly class FieldDiff
{
    public function __construct(
        public string $field,
        public string $label,
        public ?string $catalogue,
        public string $openLibrary,
    ) {
    }
}
