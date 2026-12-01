<?php

declare(strict_types=1);

namespace App\Tests\Command;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * app:openlibrary:import with the recorded Open Library answers (no network).
 */
final class ImportOpenLibraryCommandTest extends KernelTestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        $application = new Application(self::bootKernel());
        $this->tester = new CommandTester($application->find('app:openlibrary:import'));
    }

    public function testImportsTheFileAndPrintsTheReport(): void
    {
        $status = $this->tester->execute(['file' => __DIR__.'/../Fixtures/openlibrary/batch.txt']);
        $output = preg_replace('/\s+/', ' ', $this->tester->getDisplay());

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('6 ISBN à traiter', $output); // the two Petit Prince lines are one ISBN
        self::assertStringContainsString('Incomplète (créée, à compléter)', $output);
        self::assertStringContainsString('Manque : année, nombre de pages', $output);
        self::assertStringContainsString('Créée : 3 · Incomplète (créée, à compléter) : 1 · Introuvable : 1 · ISBN invalide : 1', $output);
        self::assertSame(4, (int) self::getContainer()->get(Connection::class)->fetchOne(
            "SELECT COUNT(*) FROM edition WHERE isbn13 IN ('9782020097161', '9782020107952', '9780262033848', '9782070612758')",
        ));

        // Run again: everything already there, nothing created twice.
        $this->tester->execute(['file' => __DIR__.'/../Fixtures/openlibrary/batch.txt']);
        self::assertStringContainsString('Déjà présente : 4', preg_replace('/\s+/', ' ', $this->tester->getDisplay()));
    }

    public function testMissingFileFails(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['file' => 'introuvable.txt']));
        self::assertStringContainsString('Fichier introuvable', $this->tester->getDisplay());
    }

    public function testTooLargeFileFails(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'isbn');
        file_put_contents($file, implode("\n", array_map(static fn (int $i): string => (string) (9780000000000 + $i), range(1, 51))));

        try {
            self::assertSame(Command::FAILURE, $this->tester->execute(['file' => $file]));
            self::assertStringContainsString('limité à 50 ISBN', $this->tester->getDisplay());
        } finally {
            unlink($file);
        }
    }
}
