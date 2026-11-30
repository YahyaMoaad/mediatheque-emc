<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Contribution;
use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Publisher;
use App\Entity\Site;
use App\Entity\Work;
use App\Enum\ContributionRole;
use App\Enum\MediaType;
use App\Enum\PhysicalState;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;

/**
 * ~60 real works (src/DataFixtures/Data/works.php) completed by fictitious ones
 * up to ~300 editions and ~600 copies spread over both sites.
 */
class CatalogueFixtures extends Fixture implements DependentFixtureInterface
{
    private const TARGET_EDITIONS = 300;

    /** Pocket imprint used for a reissue, by original publisher. */
    private const POCKET_IMPRINTS = [
        'Gallimard' => 'Folio',
        'Seuil' => 'Points',
        'Denoël' => 'Folio',
        'Flammarion' => 'J\'ai lu',
        'Stock' => 'Le Livre de Poche',
        'Grasset' => 'Le Livre de Poche',
        'Julliard' => 'Pocket',
        'Albin Michel' => 'Le Livre de Poche',
        'Actes Sud' => 'Babel',
        'Plon' => 'Pocket',
        'JC Lattès' => 'Le Livre de Poche',
        'Christian Bourgois' => 'Pocket',
        'Gallimard Jeunesse' => 'Folio Junior',
    ];

    /** Publisher of an original-language edition, by language. */
    private const ORIGINAL_PUBLISHERS = ['en' => 'Penguin Books', 'es' => 'Debolsillo', 'ar' => 'Dar al-Adab'];

    private const FICTION_PUBLISHERS = ['Le Fennec', 'La Croisée des Chemins', 'Marsam', 'Éditions Afrique Orient', 'Sirocco', 'Gallimard', 'Seuil', 'Actes Sud', 'Le Livre de Poche'];
    private const COMIC_PUBLISHERS = ['Dargaud', 'Dupuis', 'Casterman', 'Glénat', 'Delcourt'];

    private Generator $faker;
    private ObjectManager $manager;

    /** @var array<string, Publisher> */
    private array $publishers = [];
    /** @var array<string, Contributor> */
    private array $contributors = [];
    /** @var list<Site> */
    private array $sites = [];
    /** @var array<int, string> shelf mark by edition object id */
    private array $shelfMarks = [];
    private int $editionCount = 0;
    private int $barcodeSequence = 0;

    public function getDependencies(): array
    {
        return [SiteFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2026);
        $this->manager = $manager;
        $this->sites = [
            $this->getReference(SiteFixtures::TALBORJT, Site::class),
            $this->getReference(SiteFixtures::DAKHLA, Site::class),
        ];

        foreach (require __DIR__.'/Data/works.php' as $data) {
            $this->loadRealWork($data);
        }

        while ($this->editionCount < self::TARGET_EDITIONS) {
            $this->loadFictitiousWork();
        }

        $manager->flush();
    }

    /** @param array<string, mixed> $data */
    private function loadRealWork(array $data): void
    {
        $type = MediaType::from($data['type']);
        $work = (new Work())
            ->setTitle($data['title'])
            ->setOriginalTitle($data['original'] ?? null)
            ->setOriginalLanguage($data['lang'])
            ->setFirstPublishedYear($data['year']);
        $this->manager->persist($work);

        foreach ($data['credits'] as $position => [$lastName, $firstName, $role]) {
            $this->credit($this->contributor($lastName, $firstName), ContributionRole::from($role), $position, work: $work);
        }

        $mainAuthor = $data['credits'][0][0];
        $isTranslated = 'fr' !== $data['lang'] && MediaType::Dvd !== $type;

        // Main French-speaking edition (or the film itself).
        $mainYear = $isTranslated ? max($data['year'], $this->faker->numberBetween(1960, 2020)) : $data['year'];
        if (MediaType::Book === $type && $data['year'] < 1900) {
            $mainYear = $this->faker->numberBetween(1995, 2022); // modern edition of an old classic
        }
        $main = $this->edition($work, $type, $data['title'], 'fr', $mainYear, $data['publisher'] ?? null, $mainAuthor, $data['duration'] ?? null);
        if (isset($data['translator'])) {
            [$lastName, $firstName] = $data['translator'];
            $this->credit($this->contributor($lastName, $firstName), ContributionRole::Translator, 0, edition: $main);
        }
        $this->copies($main, $this->faker->numberBetween(2, 3));

        // Pocket reissue for most books.
        if (MediaType::Book === $type && isset(self::POCKET_IMPRINTS[$data['publisher']]) && $this->faker->boolean(70)) {
            $pocket = $this->edition($work, $type, $data['title'], 'fr', min(2024, $mainYear + $this->faker->numberBetween(2, 15)), self::POCKET_IMPRINTS[$data['publisher']], $mainAuthor);
            $this->copies($pocket, $this->faker->numberBetween(1, 3));
        }

        // Original-language edition for some translated works.
        if ($isTranslated && isset(self::ORIGINAL_PUBLISHERS[$data['lang']]) && $this->faker->boolean(60)) {
            $original = $this->edition($work, $type, $data['original'], $data['lang'], $this->faker->numberBetween(1990, 2022), self::ORIGINAL_PUBLISHERS[$data['lang']], $mainAuthor);
            $this->copies($original, 1);
        }
    }

    private function loadFictitiousWork(): void
    {
        $type = $this->faker->randomElement([MediaType::Book, MediaType::Book, MediaType::Book, MediaType::Book, MediaType::Book, MediaType::Book, MediaType::Comic, MediaType::Comic, MediaType::Dvd]);
        $year = $this->faker->numberBetween(1975, 2024);
        $title = $this->fictitiousTitle();

        $work = (new Work())->setTitle($title)->setOriginalLanguage('fr')->setFirstPublishedYear($year)
            ->setSummary($this->faker->paragraph(3));
        $this->manager->persist($work);

        $author = $this->contributor($this->faker->lastName(), $this->faker->firstName());
        if (MediaType::Comic === $type && $this->faker->boolean(60)) {
            $this->credit($author, ContributionRole::Scriptwriter, 0, work: $work);
            $this->credit($this->contributor($this->faker->lastName(), $this->faker->firstName()), ContributionRole::Artist, 1, work: $work);
        } else {
            $this->credit($author, MediaType::Dvd === $type ? ContributionRole::Director : ContributionRole::Author, 0, work: $work);
        }

        $publisher = match ($type) {
            MediaType::Comic => $this->faker->randomElement(self::COMIC_PUBLISHERS),
            MediaType::Dvd => null,
            default => $this->faker->randomElement(self::FICTION_PUBLISHERS),
        };
        $duration = MediaType::Dvd === $type ? $this->faker->numberBetween(80, 150) : null;

        $edition = $this->edition($work, $type, $title, 'fr', $year, $publisher, $author->getLastName(), $duration);
        $this->copies($edition, $this->faker->numberBetween(1, 3));

        if (MediaType::Book === $type && $this->faker->boolean(25)) {
            $reissue = $this->edition($work, $type, $title, 'fr', min(2025, $year + $this->faker->numberBetween(1, 10)), 'Le Livre de Poche', $author->getLastName());
            $this->copies($reissue, 1);
        }
    }

    private function fictitiousTitle(): string
    {
        $heads = ['Le Silence', 'La Maison', 'Les Jardins', 'L\'Ombre', 'Le Voyage', 'La Mémoire', 'Le Secret', 'Les Saisons', 'La Lettre', 'Le Dernier Été', 'Les Enfants', 'La Route', 'Le Gardien', 'La Promesse', 'Les Lumières', 'Le Rivage', 'La Porte', 'Le Chant', 'Les Murmures', 'La Caravane'];
        $tails = ['de Mogador', 'de l\'Atlas', 'de Tanger', 'de la médina', 'd\'Essaouira', 'de minuit', 'de l\'océan', 'du désert', 'de Taroudant', 'des oliviers', 'du souk', 'de l\'Anti-Atlas', 'des remparts', 'du phare', 'de la kasbah', 'd\'hiver', 'des sables', 'de Tiznit', 'du port', 'des amandiers'];

        return $this->faker->randomElement($heads).' '.$this->faker->randomElement($tails);
    }

    private function edition(Work $work, MediaType $type, string $title, string $language, int $year, ?string $publisher, string $authorLastName, ?int $duration = null): Edition
    {
        $edition = (new Edition())
            ->setWork($work)
            ->setMediaType($type)
            ->setTitle($title)
            ->setLanguage($language)
            ->setPublishedYear($year)
            ->setPublisher(null === $publisher ? null : $this->publisher($publisher));

        if (MediaType::Dvd === $type) {
            $edition->setDurationMinutes($duration);
        } else {
            $edition->setIsbn13($this->faker->unique()->isbn13())
                ->setPages(MediaType::Comic === $type ? $this->faker->numberBetween(46, 220) : $this->faker->numberBetween(120, 900));
        }

        // Shelf mark shared by the edition's copies, e.g. "R CAM", "BD SAT", "DVD JEU".
        $this->shelfMarks[spl_object_id($edition)] = match ($type) {
            MediaType::Book => 'R',
            MediaType::Comic => 'BD',
            MediaType::Dvd => 'DVD',
        }.' '.mb_strtoupper(mb_substr(str_replace([' ', '\''], '', $authorLastName), 0, 3));

        $this->manager->persist($edition);
        ++$this->editionCount;

        return $edition;
    }

    private function copies(Edition $edition, int $count): void
    {
        $price = match ($edition->getMediaType()) {
            MediaType::Book => $this->faker->numberBetween(60, 250),
            MediaType::Comic => $this->faker->numberBetween(80, 160),
            MediaType::Dvd => $this->faker->numberBetween(100, 200),
        } * 100;

        for ($i = 0; $i < $count; ++$i) {
            // First copy on a random site, the others alternate, so popular titles exist on both sites.
            $site = 0 === $i ? $this->faker->randomElement($this->sites) : $this->sites[($i + ($this->barcodeSequence % 2)) % 2];
            $copy = (new Copy())
                ->setEdition($edition)
                ->setHomeSite($site)
                ->setCurrentSite($site)
                ->setBarcode(sprintf('MED%07d', ++$this->barcodeSequence))
                ->setShelfMark($this->shelfMarks[spl_object_id($edition)])
                ->setPhysicalState($this->faker->boolean(15) ? PhysicalState::Worn : PhysicalState::Good)
                ->setReplacementPriceCents($price)
                ->setAcquiredOn(\DateTimeImmutable::createFromMutable($this->faker->dateTimeBetween('-8 years', '-1 year'))->setTime(0, 0));
            $this->manager->persist($copy);
        }
    }

    private function publisher(string $name): Publisher
    {
        if (!isset($this->publishers[$name])) {
            $this->publishers[$name] = (new Publisher())->setName($name);
            $this->manager->persist($this->publishers[$name]);
        }

        return $this->publishers[$name];
    }

    private function contributor(string $lastName, ?string $firstName): Contributor
    {
        $key = $lastName.'|'.$firstName;
        if (!isset($this->contributors[$key])) {
            $this->contributors[$key] = (new Contributor())->setLastName($lastName)->setFirstName($firstName);
            $this->manager->persist($this->contributors[$key]);
        }

        return $this->contributors[$key];
    }

    private function credit(Contributor $contributor, ContributionRole $role, int $position, ?Work $work = null, ?Edition $edition = null): void
    {
        $contribution = (new Contribution())
            ->setContributor($contributor)
            ->setRole($role)
            ->setPosition($position)
            ->setWork($work)
            ->setEdition($edition);
        $this->manager->persist($contribution);
    }
}
