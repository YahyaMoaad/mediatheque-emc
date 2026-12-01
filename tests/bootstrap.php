<?php

use App\Kernel;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

/*
 * Load the demo fixtures once per run, committed for real: DAMA (dama/doctrine-test-bundle) only opens its
 * static connections when the test runner starts, after this file. Each test then runs in a transaction
 * rolled back at its end, so every test sees the same data.
 */
(static function (): void {
    $kernel = new Kernel($_SERVER['APP_ENV'], (bool) $_SERVER['APP_DEBUG']);
    $kernel->boot();
    $container = $kernel->getContainer()->get('test.service_container');
    $em = $container->get(EntityManagerInterface::class);
    (new ORMExecutor($em, new ORMPurger($em)))->execute($container->get('doctrine.fixtures.loader')->getFixtures());
    $kernel->shutdown();
})();
