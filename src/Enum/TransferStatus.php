<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum TransferStatus: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Requested = 'REQUESTED';
    case InTransit = 'IN_TRANSIT';
    case Received = 'RECEIVED';
    case Cancelled = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Demandé',
            self::InTransit => 'En transit',
            self::Received => 'Reçu',
            self::Cancelled => 'Annulé',
        };
    }
}
