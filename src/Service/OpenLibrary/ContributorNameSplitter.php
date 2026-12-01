<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

/**
 * Open Library gives a contributor as one full name (« Tahar Ben Jelloun »); the catalogue stores first and last
 * names. Only used to CREATE a contributor: matching existing ones compares full names (CatalogueMatcher).
 *
 * The last word is the last name, together with the particles right before it:
 * « Antoine de Saint-Exupéry » → Antoine / de Saint-Exupéry, « Ibn Battuta » → (none) / Ibn Battuta.
 */
final class ContributorNameSplitter
{
    private const PARTICLES = ['ben', 'ibn', 'el', 'al', 'de', 'du', 'des', 'le', 'la', 'van', 'von', 'da', 'di'];

    /** @return array{firstName: ?string, lastName: string} */
    public static function split(string $fullName): array
    {
        $words = preg_split('/\s+/u', trim($fullName), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        if ([] === $words) {
            return ['firstName' => null, 'lastName' => ''];
        }

        $start = \count($words) - 1;
        while ($start > 0 && \in_array(mb_strtolower($words[$start - 1]), self::PARTICLES, true)) {
            --$start;
        }

        $firstName = implode(' ', \array_slice($words, 0, $start));

        return [
            'firstName' => '' === $firstName ? null : $firstName,
            'lastName' => implode(' ', \array_slice($words, $start)),
        ];
    }
}
