<?php

declare(strict_types=1);

namespace App;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use Oushodh\Client;
use Oushodh\ErrorCode;
use Oushodh\Exception\RateLimitException;
use Psr\Http\Message\ResponseInterface;

/** The SDK's client for a page someone is waiting for: short timeouts, and no pause longer than 5 seconds. */
final class PageClient extends Client
{
    /** @param callable|null $handler a Guzzle handler, such as a MockHandler in a test */
    public static function make(#[\SensitiveParameter] string $key, string $baseUrl = self::DEFAULT_BASE_URL, ?callable $handler = null): self
    {
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::mapResponse(self::log(...)));

        return new self($key, $baseUrl, timeout: 8.0, maxRetries: 2, http: new GuzzleClient(['handler' => $stack, 'connect_timeout' => 3]));
    }

    protected function sleep(int $milliseconds): void
    {
        if ($milliseconds > 5000) {
            throw new RateLimitException('The wait is too long for a page.', ErrorCode::RateLimited, intdiv($milliseconds, 1000));
        }

        parent::sleep($milliseconds);
    }

    /** The SDK's errors do not carry X-Request-Id, which support asks for. */
    private static function log(ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() >= 400) {
            error_log(sprintf(
                'Oushodh: status %d, code %s, request %s',
                $response->getStatusCode(),
                json_decode((string) $response->getBody(), true)['error']['code'] ?? 'none',
                $response->getHeaderLine('X-Request-Id') ?: 'none',
            ));
        }

        return $response;
    }
}
