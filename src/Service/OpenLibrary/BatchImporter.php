<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

use App\Enum\ImportStatus;
use App\Exception\ImportException;
use App\Exception\OpenLibraryUnavailableException;
use App\Service\OpenLibrary\Model\BatchLine;
use App\Service\OpenLibrary\Model\BatchReport;
use App\Service\OpenLibrary\Model\EditionDraft;

/**
 * Imports a list of ISBN (back-office text area or file, console command), at most MAX_ISBNS per batch.
 *
 * Records are created without review: those with missing fields are flagged « à compléter ». An ISBN already in the
 * catalogue is never modified (compare it one by one to choose the fields to update). Requests to Open Library are
 * spaced by OpenLibraryClient.
 */
final class BatchImporter
{
    public const MAX_ISBNS = 50;

    public function __construct(
        private readonly OpenLibraryClient $openLibrary,
        private readonly EditionImporter $importer,
    ) {
    }

    /**
     * One ISBN per line; blank lines and lines starting with « # » are ignored. In a CSV line, the first column is
     * the ISBN. The same ISBN written twice (even differently) is kept once.
     *
     * @return list<string>
     *
     * @throws ImportException when there are more than MAX_ISBNS ISBN
     */
    public static function parse(string $text): array
    {
        $lines = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $firstColumn = preg_split('/[;,\t]/', preg_replace('/^\x{FEFF}/u', '', $line) ?? $line)[0] ?? ''; // BOM, CSV
            $line = trim(trim($firstColumn), '"\'');
            if ('' === $line || str_starts_with($line, '#')) {
                continue;
            }
            $key = Isbn::normalize($line) ?? $line;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $lines[] = $line;
            }
        }

        if (\count($lines) > self::MAX_ISBNS) {
            throw new ImportException(sprintf('Un lot est limité à %d ISBN (%d reçus). Découpez la liste.', self::MAX_ISBNS, \count($lines)));
        }

        return $lines;
    }

    /** @param list<string> $lines as returned by parse() */
    public function import(array $lines): BatchReport
    {
        $report = new BatchReport();
        foreach ($lines as $line) {
            $report->add($this->importOne($line));
        }

        return $report;
    }

    private function importOne(string $input): BatchLine
    {
        $isbn13 = Isbn::normalize($input);
        if (null === $isbn13) {
            return new BatchLine($input, null, ImportStatus::InvalidIsbn, message: '10 ou 13 chiffres attendus, avec une clé de contrôle correcte.');
        }

        $existing = $this->importer->findByIsbn($isbn13);
        if (null !== $existing) {
            return new BatchLine($input, $isbn13, ImportStatus::AlreadyPresent, $existing->getId(), $existing->getTitle(), message: 'Fiche du catalogue conservée.');
        }

        try {
            $book = $this->openLibrary->fetch($isbn13);
        } catch (OpenLibraryUnavailableException $e) {
            return new BatchLine($input, $isbn13, ImportStatus::Error, message: $e->getMessage());
        }
        if (null === $book) {
            return new BatchLine($input, $isbn13, ImportStatus::NotFound, message: 'À saisir à la main.');
        }

        $draft = EditionDraft::fromBook($book);
        try {
            $edition = $this->importer->create($draft);
        } catch (ImportException $e) {
            return new BatchLine($input, $isbn13, ImportStatus::AlreadyPresent, message: $e->getMessage());
        }

        $missing = array_values($draft->missingFields());

        return new BatchLine(
            $input,
            $isbn13,
            [] === $missing ? ImportStatus::Created : ImportStatus::Incomplete,
            $edition->getId(),
            $edition->getTitle(),
            $missing,
        );
    }
}
