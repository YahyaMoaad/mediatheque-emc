<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * A business rule refused the operation. The message is in French and can be shown as is to the librarian.
 */
class BusinessRuleException extends \DomainException
{
}
