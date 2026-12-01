<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Open Library did not answer properly (network error, timeout, HTTP error, invalid JSON).
 * The message is in French and can be shown as is; the technical cause is kept as previous exception and logged.
 */
final class OpenLibraryUnavailableException extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Open Library ne répond pas pour le moment. Réessayez plus tard ou saisissez la fiche à la main.', 0, $previous);
    }
}
