<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Service\OpenLibrary\ContributorNameSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContributorNameSplitterTest extends TestCase
{
    /** @return iterable<string, array{string, ?string, string}> */
    public static function names(): iterable
    {
        yield 'prénom nom' => ['Fouad Laroui', 'Fouad', 'Laroui'];
        yield 'particule « de »' => ['Antoine de Saint-Exupéry', 'Antoine', 'de Saint-Exupéry'];
        yield 'particule « Ben »' => ['Tahar Ben Jelloun', 'Tahar', 'Ben Jelloun'];
        yield 'particule sans prénom' => ['Ibn Battuta', null, 'Ibn Battuta'];
        yield 'particule « van »' => ['Vincent van Gogh', 'Vincent', 'van Gogh'];
        yield 'deux particules de la liste' => ['Jean de La Fontaine', 'Jean', 'de La Fontaine'];
        yield 'casse des particules' => ['Driss EL Yazami', 'Driss', 'EL Yazami'];
        yield 'deux prénoms' => ['Thomas H. Cormen', 'Thomas H.', 'Cormen'];
        yield 'un seul mot' => ['Moebius', null, 'Moebius'];
        yield 'espaces superflus' => ['  Albert   Camus ', 'Albert', 'Camus'];
    }

    #[DataProvider('names')]
    public function testSplitsFullName(string $fullName, ?string $firstName, string $lastName): void
    {
        self::assertSame(['firstName' => $firstName, 'lastName' => $lastName], ContributorNameSplitter::split($fullName));
    }
}
