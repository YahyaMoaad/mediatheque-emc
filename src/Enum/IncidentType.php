<?php

declare(strict_types=1);

namespace App\Enum;

enum IncidentType: string
{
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
