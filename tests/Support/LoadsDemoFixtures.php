<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Loads the demo fixtures into the test database once per PHPUnit run.
 */
trait LoadsDemoFixtures
{
    private static bool $demoFixturesLoaded = false;

    protected static function loadDemoFixtures(ContainerInterface $container): void
    {
        if (self::$demoFixturesLoaded) {
            return;
        }

        $em = $container->get(EntityManagerInterface::class);
        $loader = $container->get('doctrine.fixtures.loader');
        (new ORMExecutor($em, new ORMPurger($em)))->execute($loader->getFixtures());
        $em->clear();

        self::$demoFixturesLoaded = true;
    }
}
