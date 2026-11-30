<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;

enum ContributionRole: string implements TranslatableInterface
{
    use LabelledEnumTrait;

    case Author = 'AUTHOR';
    case Scriptwriter = 'SCRIPTWRITER';
    case Artist = 'ARTIST';
    case Colorist = 'COLORIST';
    case Illustrator = 'ILLUSTRATOR';
    case Translator = 'TRANSLATOR';
    case Director = 'DIRECTOR';
    case Actor = 'ACTOR';
    case Composer = 'COMPOSER';
    case Preface = 'PREFACE';

    public function label(): string
    {
        return match ($this) {
            self::Author => 'Auteur',
            self::Scriptwriter => 'Scénariste',
            self::Artist => 'Dessinateur',
            self::Colorist => 'Coloriste',
            self::Illustrator => 'Illustrateur',
            self::Translator => 'Traducteur',
            self::Director => 'Réalisateur',
            self::Actor => 'Acteur',
            self::Composer => 'Compositeur',
            self::Preface => 'Préfacier',
        };
    }

    /**
     * Roles credited on the work itself; the others belong to a specific edition.
     */
    public function isWorkLevel(): bool
    {
        return in_array($this, [self::Author, self::Scriptwriter, self::Artist, self::Colorist, self::Director, self::Actor, self::Composer], true);
    }
}
