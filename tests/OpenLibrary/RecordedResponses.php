<?php

declare(strict_types=1);

namespace App\Tests\OpenLibrary;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Answers every HTTP call of the test environment (framework.http_client.mock_response_factory): no network.
 * Serves the real Open Library answers recorded in tests/Fixtures/openlibrary/<isbn13>.json, and « {} »
 * (unknown ISBN) for any other ISBN.
 */
final class RecordedResponses
{
    public const DIR = __DIR__.'/../Fixtures/openlibrary';

    /** @var list<array{url: string, headers: list<string>}> requests received, to check what was sent */
    public array $requests = [];

    /** @param array<string, mixed> $options */
    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        $this->requests[] = ['url' => $url, 'headers' => $options['headers'] ?? []];

        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);
        $isbn = preg_replace('/^ISBN:/', '', (string) ($query['bibkeys'] ?? ''));
        $file = self::DIR.'/'.$isbn.'.json';

        return new MockResponse(is_file($file) ? (string) file_get_contents($file) : '{}', [
            'response_headers' => ['content-type' => 'application/json'],
        ]);
    }
}
