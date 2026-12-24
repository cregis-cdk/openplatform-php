<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * SDK configuration.
 *
 * Example:
 *   $config = new Config(
 *       baseUrl: 'https://custody-sit.cregis.ae/openplatform',
 *       appId: 'your-app-id-uuid',
 *       appSecret: 'your-app-secret',
 *       timeout: 30,
 *       debug: false,
 *   );
 */
class Config
{
    /** Gateway base URL (required), e.g. https://custody-sit.cregis.ae/openplatform */
    public readonly string $baseUrl;

    /** Application ID (required, UUID). */
    public readonly string $appId;

    /** Application secret (required). */
    public readonly string $appSecret;

    /** Request timeout in seconds (default 30). */
    public readonly int|float $timeout;

    /** Print debug information when true. */
    public readonly bool $debug;

    /**
     * Max allowed clock skew for callback `X-Timestamp` in milliseconds.
     * Defaults to 5 minutes. Set to 0 to disable the replay window.
     */
    public readonly int $callbackTimestampToleranceMs;

    /** Optional custom HTTP transport (mainly for tests). */
    public readonly ?HttpTransport $transport;

    public function __construct(
        string $baseUrl,
        string $appId,
        string $appSecret,
        int|float $timeout = 30,
        bool $debug = false,
        int $callbackTimestampToleranceMs = 300000,
        ?HttpTransport $transport = null
    ) {
        if ($baseUrl === '') {
            throw SDKException::configError(
                SDKErrorCode::CONFIG_MISSING_BASE_URL,
                'baseUrl is required'
            );
        }
        if ($appId === '') {
            throw SDKException::configError(
                SDKErrorCode::CONFIG_MISSING_APP_ID,
                'appId is required'
            );
        }
        if (!Signer::isValidUUID($appId)) {
            throw SDKException::configError(
                SDKErrorCode::CONFIG_INVALID_APP_ID,
                'appId must be a valid UUID'
            );
        }
        if ($appSecret === '') {
            throw SDKException::configError(
                SDKErrorCode::CONFIG_MISSING_APP_SECRET,
                'appSecret is required'
            );
        }

        $this->baseUrl = $baseUrl;
        $this->appId = $appId;
        $this->appSecret = $appSecret;
        // Mirror Node's `timeout || 30000`: 0/negative falls back to the default.
        $this->timeout = $timeout > 0 ? $timeout : 30;
        $this->debug = $debug;
        $this->callbackTimestampToleranceMs = $callbackTimestampToleranceMs;
        $this->transport = $transport;
    }

    /**
     * Safe config summary: never exposes appSecret.
     *
     * @return array{baseUrl: string, appId: string, timeout: int|float, debug: bool}
     */
    public function toArray(): array
    {
        return [
            'baseUrl' => $this->baseUrl,
            'appId' => $this->appId,
            'timeout' => $this->timeout,
            'debug' => $this->debug,
        ];
    }
}
