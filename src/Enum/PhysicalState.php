<?php

declare(strict_types=1);

namespace App\Enum;

enum PhysicalState: string
{
    case Good = 'GOOD';
    case Worn = 'WORN';
    case Damaged = 'DAMAGED';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Bon état',
            self::Worn => 'Usé',
            self::Damaged => 'Abîmé',
        };
    }
}
