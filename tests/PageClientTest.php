<?php

declare(strict_types=1);

namespace App\Tests;

use App\PageClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Oushodh\Exception\RateLimitException;
use Oushodh\Exception\ServerException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The real SDK client, with answers from a queue in place of the network. */
final class PageClientTest extends TestCase
{
    private MockHandler $api;
    private string $log;
    private string|false $before;

    protected function setUp(): void
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'log');
        $this->before = ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->before);
        unlink($this->log);
    }

    private function client(Response ...$answers): PageClient
    {
        $this->api = new MockHandler(array_values($answers));

        return PageClient::make('secret-key', 'https://api.test', $this->api);
    }

    /** @param array<string, string> $headers */
    private static function error(int $status, string $code, array $headers = []): Response
    {
        return new Response($status, $headers, (string) json_encode(['error' => ['code' => $code, 'message' => 'x']]));
    }

    private static function found(): Response
    {
        return new Response(200, [], (string) json_encode(['items' => [Fixtures::medicine()], 'total' => 1]));
    }

    public function testAShortRateLimitIsWaitedFor(): void
    {
        $client = $this->client(self::error(429, 'rate_limited', ['Retry-After' => '1']), self::found());

        $this->assertCount(1, $client->search('napa')->items);
        $this->assertSame('Bearer secret-key', $this->api->getLastRequest()?->getHeaderLine('Authorization'));
    }

    #[DataProvider('longLimits')]
    public function testALongLimitIsNeverRetried(string $code, string $seconds): void
    {
        $client = $this->client(self::error(429, $code, ['Retry-After' => $seconds]), self::found());

        try {
            $client->search('napa');
            $this->fail('No error was thrown.');
        } catch (RateLimitException) {
            $this->assertCount(1, $this->api, 'the second answer was not asked for');
        }
    }

    /** @return list<array{string, string}> */
    public static function longLimits(): array
    {
        return [['rate_limited', '6'], ['quota_exceeded', '3'], ['daily_search_limit', '3'], ['sweep_paused', '3']];
    }

    public function testAServerErrorIsTriedThreeTimesAndLoggedWithoutTheKey(): void
    {
        $client = $this->client(...array_fill(0, 3, self::error(500, 'internal', ['X-Request-Id' => 'req-1'])));

        try {
            $client->search('napa');
            $this->fail('No error was thrown.');
        } catch (ServerException) {
            $log = (string) file_get_contents($this->log);
            $this->assertSame(3, substr_count($log, 'Oushodh: status 500, code internal, request req-1'));
            $this->assertStringNotContainsString('secret-key', $log);
        }
    }

    public function testAPictureIsAskedForWithoutTheKey(): void
    {
        $client = $this->client(new Response(200, [], 'bytes'));

        $this->assertSame('bytes', $client->getImage('abc.jpg'));
        $this->assertFalse($this->api->getLastRequest()?->hasHeader('Authorization'));
    }
}
