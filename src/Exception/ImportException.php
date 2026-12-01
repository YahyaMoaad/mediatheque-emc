<?php

declare(strict_types=1);

namespace App\Exception;

/** An Open Library import that cannot be saved (e.g. the ISBN was added to the catalogue in the meantime). */
final class ImportException extends BusinessRuleException
{
}
