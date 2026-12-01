<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Entity\Edition;
use App\Enum\ImportStatus;
use App\Exception\ImportException;
use App\Service\OpenLibrary\BatchImporter;
use App\Service\OpenLibrary\EditionImporter;
use App\Service\OpenLibrary\Model\BatchLine;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Tests\OpenLibrary\RecordedResponses;
use App\Tests\Service\ServiceTestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;

final class BatchImporterTest extends ServiceTestCase
{
    public function testParseIgnoresBlankLinesCommentsAndDuplicates(): void
    {
        $text = "\u{FEFF}# liste\n978-2-07-061275-8\r\n\n  2070612759  \n9782020097161;La nuit sacrée\n\"9780262033848\",x\nabc\n9782070612758\n";

        self::assertSame(['978-2-07-061275-8', '9782020097161', '9780262033848', 'abc'], BatchImporter::parse($text));
    }

    public function testMoreThanFiftyIsbnAreRefused(): void
    {
        $isbns = array_map(static fn (int $i): string => sprintf('isbn-%02d', $i), range(1, 51));

        self::assertCount(50, BatchImporter::parse(implode("\n", \array_slice($isbns, 0, 50))));
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('limité à 50 ISBN (51 reçus)');
        BatchImporter::parse(implode("\n", $isbns));
    }

    public function testReportGivesAStatusPerIsbn(): void
    {
        $this->em->createQueryBuilder()->update(Edition::class, 'e')->set('e.isbn13', ':isbn')
            ->where('e.id = :id')->setParameter('isbn', '9780140449136')
            ->setParameter('id', $this->em->getRepository(Edition::class)->findOneBy([])->getId())
            ->getQuery()->execute();

        $report = $this->batch()->import([
            '978-2-02-009716-1', // complete record
            '9782020107952',     // no year, no pages
            '9780140449136',     // already in the catalogue
            '9782020118699',     // unknown to Open Library
            '978-2-07-036002-5', // wrong check digit
            '9780262033848',     // Open Library fails for this one (see batch())
            '9782070612758',     // the batch goes on after an error
        ]);

        $lines = $report->lines();
        self::assertSame(
            [ImportStatus::Created, ImportStatus::Incomplete, ImportStatus::AlreadyPresent, ImportStatus::NotFound, ImportStatus::InvalidIsbn, ImportStatus::Error, ImportStatus::Created],
            array_map(static fn (BatchLine $line): ImportStatus => $line->status, $lines),
        );
        self::assertSame('9782020097161', $lines[0]->isbn13);
        self::assertNotNull($lines[0]->editionId);
        self::assertSame(['année', 'nombre de pages'], $lines[1]->missing);
        self::assertSame('Manque : année, nombre de pages', $lines[1]->detail());
        self::assertTrue($this->em->find(Edition::class, $lines[1]->editionId)->isToComplete());
        self::assertStringStartsWith('Open Library ne répond pas', $lines[5]->detail());
        self::assertSame(['Créée' => 2, 'Incomplète (créée, à compléter)' => 1, 'Déjà présente' => 1, 'Introuvable' => 1, 'ISBN invalide' => 1, 'Erreur Open Library' => 1], $report->counts());
    }

    public function testExistingRecordIsNotModified(): void
    {
        $first = $this->batch()->import(['9782070612758'])->lines()[0];
        $edition = $this->em->find(Edition::class, $first->editionId);
        $edition->setPages(999);
        $this->em->flush();

        $second = $this->batch()->import(['2-07-061275-9'])->lines()[0];

        self::assertSame(ImportStatus::AlreadyPresent, $second->status);
        self::assertSame($first->editionId, $second->editionId);
        $this->em->refresh($edition);
        self::assertSame(999, $edition->getPages());
    }

    /** Recorded answers, except a network failure for 9780262033848. */
    private function batch(): BatchImporter
    {
        $recorded = new RecordedResponses();
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use ($recorded) {
            if (str_contains($url, '9780262033848')) {
                throw new TransportException('Idle timeout reached');
            }

            return $recorded($method, $url, $options);
        }, 'https://openlibrary.org');

        return new BatchImporter(
            new OpenLibraryClient($http, new ArrayAdapter(), new NullLogger()),
            $this->service(EditionImporter::class),
        );
    }
}
