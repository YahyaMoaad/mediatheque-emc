<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Service\OpenLibrary\Isbn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IsbnTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function validIsbns(): iterable
    {
        yield 'ISBN-13' => ['9782070360024', '9782070360024'];
        yield 'ISBN-13 avec tirets' => ['978-2-07-036002-4', '9782070360024'];
        yield 'ISBN-13 avec espaces' => [' 978 2 07 036002 4 ', '9782070360024'];
        yield 'ISBN-13 préfixe 979' => ['979-10-90648-52-4', '9791090648524'];
        yield 'ISBN-10 converti en 13' => ['2-07-061275-9', '9782070612758'];
        yield 'ISBN-10 clé X' => ['0-8044-2957-X', '9780804429573'];
        yield 'ISBN-10 clé x minuscule' => ['080442957x', '9780804429573'];
    }

    #[DataProvider('validIsbns')]
    public function testNormalizesValidIsbn(string $raw, string $expected): void
    {
        self::assertSame($expected, Isbn::normalize($raw));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidIsbns(): iterable
    {
        yield 'vide' => [''];
        yield 'clé ISBN-13 fausse' => ['9782070360025'];
        yield 'clé ISBN-10 fausse' => ['2070612758'];
        yield 'trop court' => ['978207036002'];
        yield 'trop long' => ['97820703600241'];
        yield 'lettres' => ['97820703600AB'];
        yield 'X au milieu' => ['20706X2759'];
        yield 'préfixe inconnu' => ['9772070360024'];
    }

    #[DataProvider('invalidIsbns')]
    public function testRejectsInvalidIsbn(string $raw): void
    {
        self::assertNull(Isbn::normalize($raw));
    }
}
