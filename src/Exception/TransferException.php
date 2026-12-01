<?php

declare(strict_types=1);

namespace App\Exception;

/** A transfer step that does not match the current transfer status. */
final class TransferException extends BusinessRuleException
{
}
