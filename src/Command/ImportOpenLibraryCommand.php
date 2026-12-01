<?php

declare(strict_types=1);

namespace App\Command;

use App\Enum\ImportStatus;
use App\Exception\ImportException;
use App\Service\OpenLibrary\BatchImporter;
use App\Service\OpenLibrary\Model\BatchLine;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Same import as the back-office « Importer un lot », from a file: one ISBN per line (first column of a CSV),
 * at most 50. Example: php bin/console app:openlibrary:import isbn.txt
 */
#[AsCommand(
    name: 'app:openlibrary:import',
    description: 'Crée les fiches des ISBN d\'un fichier depuis Open Library (un ISBN par ligne, 50 au maximum)',
)]
final class ImportOpenLibraryCommand
{
    public function __construct(private readonly BatchImporter $batch)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Fichier texte ou CSV : un ISBN par ligne')]
        string $file,
    ): int {
        if (!is_file($file) || !is_readable($file)) {
            $io->error(sprintf('Fichier introuvable ou illisible : %s', $file));

            return Command::FAILURE;
        }

        try {
            $lines = BatchImporter::parse((string) file_get_contents($file));
        } catch (ImportException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
        if ([] === $lines) {
            $io->warning('Aucun ISBN dans le fichier.');

            return Command::SUCCESS;
        }

        $io->text(sprintf('%d ISBN à traiter (une pause sépare deux appels à Open Library)…', \count($lines)));
        $report = $this->batch->import($lines);

        $io->table(
            ['Ligne', 'ISBN', 'Résultat', 'Titre', 'Détail'],
            array_map(static fn (BatchLine $line): array => [
                $line->input,
                $line->isbn13 ?? '—',
                $line->status->label(),
                $line->title ?? '',
                $line->detail(),
            ], $report->lines()),
        );

        $summary = implode(' · ', array_map(
            static fn (string $label, int $count): string => sprintf('%s : %d', $label, $count),
            array_keys($report->counts()),
            $report->counts(),
        ));
        $report->count(ImportStatus::Error) > 0 ? $io->warning($summary) : $io->success($summary);

        return Command::SUCCESS;
    }
}
