<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum IncidentType: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Lost = 'LOST';
    case Damaged = 'DAMAGED';

    public function label(): string
    {
        return match ($this) {
            self::Lost => 'Perte',
            self::Damaged => 'Dégradation',
        };
    }
}
