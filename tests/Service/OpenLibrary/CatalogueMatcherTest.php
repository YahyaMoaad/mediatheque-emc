<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Entity\Contributor;
use App\Service\OpenLibrary\CatalogueMatcher;
use App\Tests\Service\ServiceTestCase;

/**
 * Matching against the demo catalogue (works and contributors of src/DataFixtures/Data/works.php).
 */
final class CatalogueMatcherTest extends ServiceTestCase
{
    public function testNormalizesCaseAccentsAndPunctuation(): void
    {
        self::assertSame('l etranger', CatalogueMatcher::normalize('L’étranger'));
        self::assertSame(CatalogueMatcher::normalize("L'Étranger"), CatalogueMatcher::normalize('L’étranger'));
        self::assertSame('saint exupery antoine de', CatalogueMatcher::normalize('Saint-Exupéry, Antoine de'));
    }

    public function testNormalizesPublisherPrefixes(): void
    {
        self::assertSame('seuil', CatalogueMatcher::normalizePublisher('Éditions du Seuil'));
        self::assertSame('gallimard', CatalogueMatcher::normalizePublisher('Editions Gallimard'));
        self::assertSame('livre de poche', CatalogueMatcher::normalizePublisher('Livre de poche'));
        self::assertSame('editions', CatalogueMatcher::normalizePublisher('Éditions'));
    }

    public function testFullNameReusesTheExistingContributor(): void
    {
        $contributor = $this->matcher()->findContributor('Tahar Ben Jelloun');

        self::assertNotNull($contributor);
        self::assertSame('Ben Jelloun', $contributor->getLastName());
        self::assertSame('Tahar', $contributor->getFirstName());
    }

    public function testNameIsMatchedInBothOrdersWithoutSplitting(): void
    {
        // The demo data stores « Saint-Exupéry » / « Antoine de »: no split of the Open Library name is needed.
        $expected = $this->contributor('Saint-Exupéry');

        self::assertSame($expected, $this->matcher()->findContributor('Antoine de Saint-Exupéry'));
        self::assertSame($expected, $this->matcher()->findContributor('Saint-Exupéry Antoine de'));
        self::assertSame($expected, $this->matcher()->findContributor('antoine de saint exupery'));
    }

    public function testLastNameAloneMatchesWhenUnambiguous(): void
    {
        self::assertSame($this->contributor('Ben Jelloun'), $this->matcher()->findContributor('Ben Jelloun'));
    }

    public function testOnlyTheSamePersonIsMatched(): void
    {
        self::assertSame('Laroui', $this->matcher()->findContributor('Fouad Laroui')?->getLastName());
        self::assertNull($this->matcher()->findContributor('Ibn Battuta'));
        self::assertNull($this->matcher()->findContributor('Tahar Laroui')); // first name of one, last name of another
        self::assertNull($this->matcher()->findContributor('Laroui Ben Jelloun'));
    }

    public function testPublisherIsMatchedDespiteItsPrefix(): void
    {
        self::assertSame('Seuil', $this->matcher()->findPublisher('Editions du Seuil')?->getName());
        self::assertSame('Gallimard', $this->matcher()->findPublisher('ÉDITIONS GALLIMARD')?->getName());
        self::assertNull($this->matcher()->findPublisher('The MIT Press'));
    }

    public function testWorkIsMatchedOnTitleAndFirstAuthor(): void
    {
        $benJelloun = $this->contributor('Ben Jelloun');

        self::assertSame('La Nuit sacrée', $this->matcher()->findWork('La Nuit Sacree', $benJelloun)?->getTitle());
        self::assertNull($this->matcher()->findWork('La Nuit sacrée', $this->contributor('Saint-Exupéry')));
    }

    private function matcher(): CatalogueMatcher
    {
        return $this->service(CatalogueMatcher::class);
    }

    private function contributor(string $lastName): Contributor
    {
        return $this->em->getRepository(Contributor::class)->findOneBy(['lastName' => $lastName]);
    }
}
