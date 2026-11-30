<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum CopyStatus: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Available = 'AVAILABLE';
    case OnLoan = 'ON_LOAN';
    case OnHold = 'ON_HOLD';
    case InTransit = 'IN_TRANSIT';
    case Lost = 'LOST';
    case Withdrawn = 'WITHDRAWN';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::OnLoan => 'En prêt',
            self::OnHold => 'Mis de côté',
            self::InTransit => 'En transit',
            self::Lost => 'Perdu',
            self::Withdrawn => 'Retiré',
        };
    }
}
