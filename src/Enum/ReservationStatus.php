<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum ReservationStatus: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Pending = 'PENDING';
    case InTransit = 'IN_TRANSIT';
    case Ready = 'READY';
    case Fulfilled = 'FULFILLED';
    case Cancelled = 'CANCELLED';
    case Expired = 'EXPIRED';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::InTransit => 'En transit',
            self::Ready => 'Disponible au retrait',
            self::Fulfilled => 'Honorée',
            self::Cancelled => 'Annulée',
            self::Expired => 'Expirée',
        };
    }

    /** Statuses that still occupy the member's reservation quota. */
    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Pending, self::InTransit, self::Ready];
    }
}
