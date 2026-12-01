<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Another request holds the lock on the same rows (lock wait timeout or deadlock): nothing was changed.
 */
final class ConcurrentOperationException extends BusinessRuleException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Une autre opération est en cours sur cet exemplaire ou cet adhérent. Réessayez dans un instant.', 0, $previous);
    }
}
