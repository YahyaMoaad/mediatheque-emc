<?php

// Used by docker-entrypoint.sh: exit code 0 if the database already holds users
// (demo data or real data), 1 if it is empty. Never writes anything.

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$url = getenv('DATABASE_URL');
if (false === $url || '' === $url) {
    fwrite(STDERR, "DATABASE_URL n'est pas défini.\n");
    exit(2);
}

$connection = DriverManager::getConnection((new DsnParser(['mysql' => 'pdo_mysql']))->parse($url));

exit((int) $connection->fetchOne('SELECT COUNT(*) FROM app_user') > 0 ? 0 : 1);
