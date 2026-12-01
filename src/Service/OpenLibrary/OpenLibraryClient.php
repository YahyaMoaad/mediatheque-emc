<?php

declare(strict_types=1);

namespace App\Service\OpenLibrary;

use App\Exception\OpenLibraryUnavailableException;
use App\Service\OpenLibrary\Model\OpenLibraryBook;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Open Library Books API: https://openlibrary.org/api/books?bibkeys=ISBN:…&format=json&jscmd=data
 *
 * The scoped client « openlibrary.client » (config/packages/framework.yaml) sends an identifiable User-Agent
 * (application name + contact email) and uses a short timeout. Answers are cached: a found book 7 days,
 * an unknown ISBN 1 day; errors are never cached. No bursts: two real requests are at least
 * OPENLIBRARY_MIN_INTERVAL_MS apart (batch import), answers from the cache never wait.
 */
final class OpenLibraryClient
{
    private const FOUND_TTL = 7 * 86400;
    private const NOT_FOUND_TTL = 86400;

    private readonly ClockInterface $clock;
    private ?float $lastRequestAt = null;

    public function __construct(
        private readonly HttpClientInterface $openlibraryClient,
        private readonly CacheInterface $openlibraryCache,
        private readonly LoggerInterface $logger,
        ?ClockInterface $clock = null,
        #[Autowire('%app.openlibrary_min_interval_ms%')]
        private readonly int $minIntervalMs = 0,
    ) {
        $this->clock = $clock ?? new NativeClock();
    }

    /**
     * @param string $isbn13 a normalized ISBN-13 (see Isbn::normalize())
     *
     * @return OpenLibraryBook|null null when Open Library does not know this ISBN
     *
     * @throws OpenLibraryUnavailableException
     */
    public function fetch(string $isbn13): ?OpenLibraryBook
    {
        $data = $this->openlibraryCache->get('book_'.$isbn13, function (ItemInterface $item) use ($isbn13): array {
            $data = $this->request($isbn13);
            $item->expiresAfter(null === $data ? self::NOT_FOUND_TTL : self::FOUND_TTL);

            return $data ?? [];
        });

        return [] === $data ? null : OpenLibraryBook::fromApi($isbn13, $data);
    }

    /** @return array<string, mixed>|null */
    private function request(string $isbn13): ?array
    {
        $bibkey = 'ISBN:'.$isbn13;
        $this->throttle();

        try {
            $payload = $this->openlibraryClient->request('GET', '/api/books', [
                'query' => ['bibkeys' => $bibkey, 'format' => 'json', 'jscmd' => 'data'],
            ])->toArray();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Open Library request failed for {isbn}: {error}', ['isbn' => $isbn13, 'error' => $e->getMessage(), 'exception' => $e]);

            throw new OpenLibraryUnavailableException($e);
        }

        $book = $payload[$bibkey] ?? null;

        return \is_array($book) && [] !== $book ? $book : null;
    }

    /** Waits so that two real requests are at least minIntervalMs apart. */
    private function throttle(): void
    {
        $now = (float) $this->clock->now()->format('U.u');
        if (null !== $this->lastRequestAt && $this->minIntervalMs > 0) {
            $wait = $this->minIntervalMs / 1000 - ($now - $this->lastRequestAt);
            if ($wait > 0) {
                $this->clock->sleep($wait);
                $now += $wait;
            }
        }
        $this->lastRequestAt = $now;
    }
}
