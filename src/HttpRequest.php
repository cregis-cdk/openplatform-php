<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * Low-level HTTP request handed to an {@see HttpTransport}.
 */
final class HttpRequest
{
    /**
     * @param string $method HTTP method (GET/POST/PUT/DELETE)
     * @param string $url Absolute request URL
     * @param array<string, string> $headers Request headers
     * @param string|null $body Raw JSON body
     * @param int|float $timeout Timeout in seconds
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly ?string $body = null,
        public readonly int|float $timeout = 30
    ) {
    }
}
