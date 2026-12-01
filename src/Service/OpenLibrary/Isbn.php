<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

/**
 * ISBN entered by a librarian: 10 or 13 characters, with or without hyphens or spaces.
 * The catalogue stores ISBN-13 only (Edition::$isbn13), so ISBN-10 are converted.
 */
final class Isbn
{
    /** The ISBN-13 (digits only), or null when the text is not a valid ISBN-10 or ISBN-13 (check digit included). */
    public static function normalize(string $raw): ?string
    {
        $isbn = strtoupper(preg_replace('/[\s\x{2010}-\x{2015}-]+/u', '', trim($raw)) ?? '');

        if (preg_match('/^\d{9}[\dX]$/', $isbn)) {
            return self::isbn10CheckDigit(substr($isbn, 0, 9)) === $isbn[9] ? self::isbn10To13($isbn) : null;
        }
        if (preg_match('/^97[89]\d{10}$/', $isbn)) {
            return self::isbn13CheckDigit(substr($isbn, 0, 12)) === $isbn[12] ? $isbn : null;
        }

        return null;
    }

    private static function isbn10To13(string $isbn10): string
    {
        $body = '978'.substr($isbn10, 0, 9);

        return $body.self::isbn13CheckDigit($body);
    }

    private static function isbn10CheckDigit(string $nineDigits): string
    {
        $sum = 0;
        for ($i = 0; $i < 9; ++$i) {
            $sum += (10 - $i) * (int) $nineDigits[$i];
        }
        $check = (11 - $sum % 11) % 11;

        return 10 === $check ? 'X' : (string) $check;
    }

    private static function isbn13CheckDigit(string $twelveDigits): string
    {
        $sum = 0;
        for ($i = 0; $i < 12; ++$i) {
            $sum += (0 === $i % 2 ? 1 : 3) * (int) $twelveDigits[$i];
        }

        return (string) ((10 - $sum % 10) % 10);
    }
}
