<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Site;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class SiteFixtures extends Fixture
{
    public const TALBORJT = 'site-TAL';
    public const DAKHLA = 'site-DAK';

    public function load(ObjectManager $manager): void
    {
        $sites = [
            self::TALBORJT => ['TAL', 'Médiathèque Talborjt', 'Avenue du Prince Moulay Abdallah, Talborjt, Agadir'],
            self::DAKHLA => ['DAK', 'Médiathèque Dakhla', 'Boulevard Abderrahim Bouabid, Dakhla, Agadir'],
        ];

        foreach ($sites as $reference => [$code, $name, $address]) {
            $site = (new Site())->setCode($code)->setName($name)->setAddress($address);
            $manager->persist($site);
            $this->addReference($reference, $site);
        }

        $manager->flush();
    }
}
