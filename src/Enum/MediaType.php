<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum MediaType: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Book = 'BOOK';
    case Comic = 'COMIC';
    case Dvd = 'DVD';

    public function label(): string
    {
        return match ($this) {
            self::Book => 'Livre',
            self::Comic => 'Bande dessinée',
            self::Dvd => 'DVD',
        };
    }
}
