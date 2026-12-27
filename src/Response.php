<?php

declare(strict_types=1);

namespace App;

/** What a route answers. */
final readonly class Response
{
    /** @param array<string, string> $headers */
    public function __construct(public string $body, public int $status = 200, public array $headers = [])
    {
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            ['Content-Type' => 'application/json'],
        );
    }

    /** Pictures are the one answer a browser may keep: their file names never change. */
    public static function picture(string $bytes): self
    {
        $type = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);

        return in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)
            ? new self($bytes, 200, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable'])
            : new self('No such picture.', 404, ['Content-Type' => 'text/plain']);
    }

    public function send(): void
    {
        http_response_code($this->status);
        $headers = $this->headers + [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        foreach ($headers as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
