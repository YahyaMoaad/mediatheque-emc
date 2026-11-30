<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum PhysicalState: string implements TranslatableInterface
{
    use LabelledEnumTrait;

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
