<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum TransferReason: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Reservation = 'RESERVATION';
    case Rebalancing = 'REBALANCING';
    case ReturnHome = 'RETURN_HOME';

    public function label(): string
    {
        return match ($this) {
            self::Reservation => 'Réservation',
            self::Rebalancing => 'Rééquilibrage du fonds',
            self::ReturnHome => 'Retour au site d\'origine',
        };
    }
}
