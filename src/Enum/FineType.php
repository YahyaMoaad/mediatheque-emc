<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum FineType: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Late = 'LATE';
    case Lost = 'LOST';
    case Damaged = 'DAMAGED';

    public function label(): string
    {
        return match ($this) {
            self::Late => 'Retard',
            self::Lost => 'Perte',
            self::Damaged => 'Dégradation',
        };
    }
}
