<?php

declare(strict_types=1);

namespace Perfscope\Environment;

/**
 * Describes what was being run: a web request or a command line script.
 *
 * Only the request path is kept. The query string is dropped on purpose,
 * because query strings often carry tokens, emails and other private values.
 */
final readonly class RequestContext
{
    public function __construct(
        public string $sapi,
        public ?string $method,
        public ?string $path,
        public ?string $script,
    ) {}

    /**
     * Builds the context from a $_SERVER style array.
     *
     * @param array<int|string, mixed> $server
     */
    public static function fromServer(array $server): self
    {
        if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
            $argv = $server['argv'] ?? null;
            $first = is_array($argv) ? ($argv[0] ?? null) : null;

            return new self(PHP_SAPI, null, null, is_string($first) ? basename($first) : null);
        }

        $method = $server['REQUEST_METHOD'] ?? null;
        $uri = $server['REQUEST_URI'] ?? null;
        $path = is_string($uri) ? parse_url($uri, PHP_URL_PATH) : null;

        return new self(
            PHP_SAPI,
            is_string($method) ? strtoupper($method) : null,
            is_string($path) ? $path : null,
            null,
        );
    }

    /**
     * A short human readable label such as "GET /orders" or "artisan".
     */
    public function label(): string
    {
        if ($this->method !== null || $this->path !== null) {
            return trim(($this->method ?? '') . ' ' . ($this->path ?? ''));
        }

        return $this->script ?? $this->sapi;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label(),
            'sapi' => $this->sapi,
            'method' => $this->method,
            'path' => $this->path,
            'script' => $this->script,
        ];
    }
}
