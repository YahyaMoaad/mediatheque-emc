<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Reservation;

/**
 * What a return produced: the late fine charged, and the reservation the copy now serves (held or in transit).
 */
final readonly class ReturnOutcome
{
    public function __construct(
        public Loan $loan,
        public ?Fine $fine,
        public ?Reservation $reservation,
    ) {
    }
}
