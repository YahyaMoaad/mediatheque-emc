<?php

declare(strict_types=1);

namespace App\Tests\Service\OpenLibrary;

use App\Exception\OpenLibraryUnavailableException;
use App\Service\OpenLibrary\OpenLibraryClient;
use App\Tests\OpenLibrary\RecordedResponses;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Real answers recorded from Open Library (tests/Fixtures/openlibrary), replayed by MockHttpClient: no network.
 */
final class OpenLibraryClientTest extends KernelTestCase
{
    private int $requests = 0;

    public function testMapsACompleteRecord(): void
    {
        $book = $this->client()->fetch('9782070612758');

        self::assertNotNull($book);
        self::assertSame('9782070612758', $book->isbn13);
        self::assertSame('Le Petit Prince', $book->title);
        self::assertSame(['Antoine de Saint-Exupéry'], $book->authors);
        self::assertSame('Editions Gallimard', $book->publisher);
        self::assertSame(2007, $book->publishedYear); // « March 2007 »
        self::assertSame(120, $book->pages);
        self::assertSame('https://covers.openlibrary.org/b/id/2137711-M.jpg', $book->coverUrl);
        self::assertSame('/books/OL9567312M', $book->key);
        self::assertSame([], $book->missingFields());
    }

    public function testKeepsAuthorsInOrder(): void
    {
        $book = $this->client()->fetch('9780262033848');

        self::assertSame(['Thomas H. Cormen', 'Charles E. Leiserson', 'Ronald L. Rivest', 'Clifford Stein'], $book?->authors);
    }

    public function testDecomposedAccentsAreStoredComposed(): void
    {
        $raw = json_decode((string) file_get_contents(RecordedResponses::DIR.'/9782020097161.json'), true)['ISBN:9782020097161']['title'];
        self::assertSame("La nuit sacre\u{0301}e", $raw, 'The recorded answer uses a combining accent.');

        $book = $this->client()->fetch('9782020097161');
        self::assertSame("La nuit sacr\u{00E9}e", $book?->title);
        self::assertSame("La nuit sacr\u{00E9}e : roman", $book->fullTitle());
    }

    public function testParsesADayMonthYearDate(): void
    {
        self::assertSame(1972, $this->client()->fetch('9782070360024')?->publishedYear); // « 07-01-1972 »
    }

    public function testListsMissingFieldsOfAnIncompleteRecord(): void
    {
        $book = $this->client()->fetch('9782020107952');

        self::assertNotNull($book);
        self::assertSame('La Nuit Sacree', $book->title);
        self::assertSame(['publishedYear' => 'année', 'pages' => 'nombre de pages'], $book->missingFields());
        self::assertNull($book->coverUrl);
    }

    public function testUnknownIsbnReturnsNull(): void
    {
        self::assertNull($this->client()->fetch('9782020118699'));
    }

    public function testSecondCallIsServedByTheCache(): void
    {
        $client = $this->client();

        $client->fetch('9782070612758');
        $client->fetch('9782070612758');
        $client->fetch('9782020118699'); // unknown ISBN: cached too
        $client->fetch('9782020118699');

        self::assertSame(2, $this->requests);
    }

    public function testRealRequestsAreSpacedButCachedAnswersDoNotWait(): void
    {
        $clock = new MockClock('2026-12-01 10:00:00');
        $client = $this->client(clock: $clock, minIntervalMs: 1000);

        $client->fetch('9782070612758');
        self::assertSame('10:00:00.000', $clock->now()->format('H:i:s.v'), 'No wait before the first request.');
        $client->fetch('9782070612758'); // cache
        self::assertSame('10:00:00.000', $clock->now()->format('H:i:s.v'));
        $client->fetch('9782020097161'); // real request, 1 s after the previous one
        self::assertSame('10:00:01.000', $clock->now()->format('H:i:s.v'));
        $clock->sleep(5);
        $client->fetch('9782020107952'); // already 5 s later: no wait
        self::assertSame('10:00:06.000', $clock->now()->format('H:i:s.v'));
        self::assertSame(3, $this->requests);
    }

    public function testTimeoutGivesACleanMessageAndIsNotCached(): void
    {
        $client = $this->client(static fn () => throw new TransportException('Idle timeout reached for "https://openlibrary.org/api/books".'));

        try {
            $client->fetch('9782070612758');
            self::fail('An exception was expected.');
        } catch (OpenLibraryUnavailableException $e) {
            self::assertStringStartsWith('Open Library ne répond pas', $e->getMessage());
            self::assertStringNotContainsString('timeout', $e->getMessage());
            self::assertInstanceOf(TransportException::class, $e->getPrevious());
        }

        $this->expectException(OpenLibraryUnavailableException::class);
        $client->fetch('9782070612758'); // tried again, not served from the cache
    }

    public function testServerErrorGivesACleanMessage(): void
    {
        $this->expectException(OpenLibraryUnavailableException::class);
        $this->client(static fn () => new MockResponse('Bad gateway', ['http_code' => 502]))->fetch('9782070612758');
    }

    public function testInvalidJsonGivesACleanMessage(): void
    {
        $this->expectException(OpenLibraryUnavailableException::class);
        $this->client(static fn () => new MockResponse('<html>maintenance</html>'))->fetch('9782070612758');
    }

    public function testConfiguredClientSendsAnIdentifiableUserAgentAndQuery(): void
    {
        self::bootKernel();
        /** @var HttpClientInterface $http */
        $http = self::getContainer()->get('openlibrary.client');

        $response = $http->request('GET', '/api/books', ['query' => ['bibkeys' => 'ISBN:9782070612758', 'format' => 'json', 'jscmd' => 'data']]);
        $headers = self::getContainer()->get(RecordedResponses::class)->requests[0]['headers'];

        self::assertSame('https://openlibrary.org/api/books?bibkeys=ISBN:9782070612758&format=json&jscmd=data', $response->getInfo('url'));
        self::assertContains('User-Agent: MediathequeEMC/1.0 (contact@example.com)', $headers);
        self::assertArrayHasKey('ISBN:9782070612758', $response->toArray());
    }

    public function testServiceFromTheContainerUsesRecordedAnswers(): void
    {
        self::bootKernel();

        self::assertSame('Le Petit Prince', self::getContainer()->get(OpenLibraryClient::class)->fetch('9782070612758')?->title);
    }

    /** @param (callable(string, string, array<string, mixed>): MockResponse)|null $factory defaults to the recorded answers */
    private function client(?callable $factory = null, ?MockClock $clock = null, int $minIntervalMs = 0): OpenLibraryClient
    {
        $factory ??= new RecordedResponses();
        $counting = function (string $method, string $url, array $options) use ($factory): MockResponse {
            ++$this->requests;

            return $factory($method, $url, $options);
        };

        return new OpenLibraryClient(new MockHttpClient($counting, 'https://openlibrary.org'), new ArrayAdapter(), new NullLogger(), $clock, $minIntervalMs);
    }
}
