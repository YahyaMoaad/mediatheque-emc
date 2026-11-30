<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum LoanStatus: string implements TranslatableInterface
{
    use LabelledEnumTrait;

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
