<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

use JsonSerializable;
use RuntimeException;

/**
 * Unified SDK exception.
 *
 * Carries the SDK classification (`errorCode`), the raw gateway/custody
 * business code (`apiCode`), `traceId`, HTTP status and retryable/custody
 * metadata. Mirrors the Node SDK `SDKError` + `core/custody-errors.ts`.
 */
class SDKException extends RuntimeException implements JsonSerializable
{
    /** SDK error code (string constant) or numeric code for direct construction. */
    public readonly string|int $errorCode;

    /** HTTP status code of the failed response, or 0 for transport failures. */
    public readonly ?int $httpStatus;

    /** Raw business code returned by the gateway/custody, or null. */
    public readonly ?int $apiCode;

    /** Gateway trace id, when present. */
    public readonly ?string $traceId;

    /** Symbolic custody constant (e.g. `BOARD_NOT_EXIST`), or null. */
    public readonly ?string $apiConstant;

    /** Human-readable custody error meaning, or null. */
    public readonly ?string $apiMeaning;

    /** Custody error category (`VALIDATION` / `AUTH` / `STATE` / `CAPACITY` / `INFRA`), or null. */
    public readonly ?string $category;

    /** Whether the error is considered safe to retry. */
    public readonly bool $retryable;

    /** Additional error details (`traceId`, `apiCode`, ...). */
    public readonly array $details;

    /**
     * @param string|int $errorCode SDK error code constant or numeric code
     * @param string $message Human-readable message
     * @param int|null $httpStatus HTTP status code, 0 for transport errors
     * @param array<string, mixed> $details Extra details (`traceId`, `apiCode`)
     */
    public function __construct(
        string|int $errorCode,
        string $message = '',
        ?int $httpStatus = null,
        array $details = []
    ) {
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
        $this->details = $details;

        $apiCode = $details['apiCode'] ?? null;
        $this->apiCode = is_int($apiCode) ? $apiCode : null;

        $traceId = $details['traceId'] ?? null;
        $this->traceId = is_string($traceId) ? $traceId : null;

        $info = $this->apiCode !== null ? CustodyErrors::info($this->apiCode) : null;
        $this->apiConstant = $info['constant'] ?? null;
        $this->apiMeaning = $info['meaning'] ?? null;
        $this->category = $info['category'] ?? null;
        $this->retryable = $info !== null
            ? (bool) $info['retryable']
            : self::determineRetryable($errorCode, $httpStatus);

        parent::__construct($message, is_int($errorCode) ? $errorCode : 0);
    }

    /**
     * Map a gateway/custody API response error into an SDKException.
     *
     * @param int $code Raw business code from the response envelope
     * @param string $message Raw message from the response envelope
     * @param int|null $httpStatus HTTP status code of the response
     * @param string|null $traceId Gateway trace id
     */
    public static function fromApiResponse(
        int $code,
        string $message = '',
        ?int $httpStatus = null,
        ?string $traceId = null
    ): self {
        $mapped = ErrorMapper::map($code, $message);
        return new self($mapped['code'], $mapped['message'], $httpStatus, [
            'traceId' => $traceId,
            'apiCode' => $code,
        ]);
    }

    /** Create a configuration error (no HTTP status, no details). */
    public static function configError(string|int $code, string $message): self
    {
        return new self($code, $message);
    }

    /** Create a network/transport error, mirroring Node `SDKError.networkError`. */
    public static function networkError(string $message, bool $timeout = false): self
    {
        if ($timeout || stripos($message, 'timeout') !== false) {
            return new self(SDKErrorCode::HTTP_TIMEOUT, 'Request timeout', 0);
        }
        return new self(SDKErrorCode::HTTP_NETWORK_ERROR, 'Network error: ' . $message, 0);
    }

    /**
     * True when the error carries a registered custody business code
     * (`4xxxx`, `300004`, `120042`).
     */
    public function isCustodyError(): bool
    {
        return $this->apiCode !== null && CustodyErrors::info($this->apiCode) !== null;
    }

    /** True when a plain retry can help. */
    public function isRetryable(): bool
    {
        return $this->retryable;
    }

    /** Registry entry for the custody code carried by this error, or null. */
    public function getCustodyErrorInfo(): ?array
    {
        return $this->apiCode !== null ? CustodyErrors::info($this->apiCode) : null;
    }

    /** True when the error is a retryable custody business error. */
    public function isCustodyErrorRetryable(): bool
    {
        return $this->isCustodyError() && $this->retryable;
    }

    /** Static helper mirroring Node `isRetryableError`. */
    public static function isRetryableError(mixed $error): bool
    {
        return $error instanceof self && $error->isRetryable();
    }

    /** Convenience accessor for the SDK classification. */
    public function getErrorCode(): string|int
    {
        return $this->errorCode;
    }

    public function getApiCode(): ?int
    {
        return $this->apiCode;
    }

    public function getTraceId(): ?string
    {
        return $this->traceId;
    }

    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /** Alias of {@see getHttpStatus()}. */
    public function getHttpStatusCode(): ?int
    {
        return $this->httpStatus;
    }

    public function getApiConstant(): ?string
    {
        return $this->apiConstant;
    }

    /** Alias of {@see getApiConstant()}, mirroring Node `error.constant`. */
    public function getConstant(): ?string
    {
        return $this->apiConstant;
    }

    public function getApiMeaning(): ?string
    {
        return $this->apiMeaning;
    }

    public function getCategory(): ?string
    {
        return $this->category;
    }

    /** @return array<string, mixed> */
    public function getDetails(): array
    {
        return $this->details;
    }

    /**
     * Node-style property access: `$e->code` returns the SDK error code.
     */
    public function __get(string $name): mixed
    {
        return match ($name) {
            'code' => $this->errorCode,
            'name' => 'SDKException',
            default => null,
        };
    }

    public function __isset(string $name): bool
    {
        return $name === 'code' || $name === 'name';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => 'SDKException',
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'httpStatus' => $this->httpStatus,
            'apiCode' => $this->apiCode,
            'apiConstant' => $this->apiConstant,
            'apiMeaning' => $this->apiMeaning,
            'category' => $this->category,
            'details' => $this->details,
            'isRetryable' => $this->retryable,
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function toJson(): string
    {
        $json = json_encode(
            $this->toArray(),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        return $json === false ? '{}' : $json;
    }

    /**
     * Determine retryability for non-custody errors, mirroring Node
     * `determineRetryable`.
     */
    private static function determineRetryable(string|int $errorCode, ?int $httpStatus): bool
    {
        // Retry on timeouts, network errors, rate limits and server errors.
        if (is_string($errorCode) && in_array($errorCode, [
            SDKErrorCode::HTTP_TIMEOUT,
            SDKErrorCode::HTTP_NETWORK_ERROR,
            SDKErrorCode::API_RATE_LIMITED,
            SDKErrorCode::API_SERVER_ERROR,
        ], true)) {
            return true;
        }

        if ($httpStatus !== null && ($httpStatus >= 500 || $httpStatus === 0 || $httpStatus === 408 || $httpStatus === 429)) {
            return true;
        }

        if (is_int($errorCode)) {
            return in_array($errorCode, [429, 500, 502, 503, 504], true);
        }

        return false;
    }
}
