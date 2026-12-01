<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

/** Outcome of one ISBN in an Open Library batch import. */
enum ImportStatus: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Created = 'CREATED';
    case Incomplete = 'INCOMPLETE';
    case AlreadyPresent = 'ALREADY_PRESENT';
    case NotFound = 'NOT_FOUND';
    case InvalidIsbn = 'INVALID_ISBN';
    case Error = 'ERROR';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Créée',
            self::Incomplete => 'Incomplète (créée, à compléter)',
            self::AlreadyPresent => 'Déjà présente',
            self::NotFound => 'Introuvable',
            self::InvalidIsbn => 'ISBN invalide',
            self::Error => 'Erreur Open Library',
        };
    }

    /** Bootstrap colour of the badge in the report. */
    public function color(): string
    {
        return match ($this) {
            self::Created => 'success',
            self::Incomplete => 'warning',
            self::AlreadyPresent => 'secondary',
            self::NotFound, self::Error => 'danger',
            self::InvalidIsbn => 'dark',
        };
    }
}
