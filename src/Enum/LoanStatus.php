<?php

declare(strict_types=1);

namespace App\Enum;

enum LoanStatus: string
{
    case Ongoing = 'ONGOING';
    case Returned = 'RETURNED';
    case Lost = 'LOST';

    public function label(): string
    {
        return match ($this) {
            self::Ongoing => 'En cours',
            self::Returned => 'Rendu',
            self::Lost => 'Perdu',
        };
    }
}
