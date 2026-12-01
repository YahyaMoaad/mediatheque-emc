<?php

declare(strict_types=1);

namespace App\Exception;

/** A reservation or cancellation refused by the queue rules. */
final class ReservationRefusedException extends BusinessRuleException
{
}
