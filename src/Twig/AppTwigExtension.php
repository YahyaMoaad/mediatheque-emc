<?php

declare(strict_types=1);

namespace App\Twig;

use App\Util\Money;
use Twig\Attribute\AsTwigFilter;

final class AppTwigExtension
{
    /** {{ fine.amountCents|money }} → « 12,50 MAD » */
    #[AsTwigFilter('money')]
    public function money(int $cents): string
    {
        return Money::format($cents);
    }
}
