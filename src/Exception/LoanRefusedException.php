<?php

declare(strict_types=1);

namespace App\Exception;

/** A checkout, return or renewal refused by the loan rules. */
final class LoanRefusedException extends BusinessRuleException
{
}
