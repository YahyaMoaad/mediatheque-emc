<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lets an enum render its French label() wherever Symfony expects a TranslatableInterface
 * (EasyAdmin choice fields and filters, Twig |trans).
 */
trait LabelledEnumTrait
{
    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $this->label();
    }
}
