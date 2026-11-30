<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Loads the demo fixtures into the test database once per PHPUnit run
 * (the flag lives in a class: a static property declared in a trait is copied into each test class).
 */
trait LoadsDemoFixtures
{
    protected static function loadDemoFixtures(ContainerInterface $container): void
    {
        if (DemoFixturesState::$loaded) {
            return;
        }

        $em = $container->get(EntityManagerInterface::class);
        $loader = $container->get('doctrine.fixtures.loader');
        (new ORMExecutor($em, new ORMPurger($em)))->execute($loader->getFixtures());
        $em->clear();

        DemoFixturesState::$loaded = true;
    }
}

