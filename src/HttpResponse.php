<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * Low-level HTTP response returned by an {@see HttpTransport}.
 */
final class HttpResponse
{
    /**
     * @param int $statusCode HTTP status code
     * @param string $body Raw response body
     * @param array<string, string> $headers Response headers (names are matched case-insensitively)
     */
    public function __construct(
        public readonly int $statusCode,
        public readonly string $body = '',
        public readonly array $headers = []
    ) {
    }

    /** Case-insensitive header lookup. */
    public function header(string $name): ?string
    {
        $needle = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower((string) $key) === $needle) {
                return is_array($value) ? (string) reset($value) : (string) $value;
            }
        }
        return null;
    }
}
