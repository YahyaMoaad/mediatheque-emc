<?php

declare(strict_types=1);

namespace App\Util;

final class Money
{
    /** 1250 → « 12,50 MAD » (amounts are stored in cents of dirham). */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' MAD';
    }
}
