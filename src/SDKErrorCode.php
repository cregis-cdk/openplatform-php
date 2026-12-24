<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * SDK error codes, mirroring the Node SDK `SDKErrorCode` enum.
 *
 * String constants identify SDK/API classifications. Raw gateway or custody
 * business codes (integers) are kept separately on `SDKException::$apiCode`.
 */
final class SDKErrorCode
{
    // Configuration errors
    public const CONFIG_MISSING_BASE_URL = 'CONFIG_MISSING_BASE_URL';
    public const CONFIG_MISSING_APP_ID = 'CONFIG_MISSING_APP_ID';
    public const CONFIG_MISSING_APP_SECRET = 'CONFIG_MISSING_APP_SECRET';
    public const CONFIG_INVALID_APP_ID = 'CONFIG_INVALID_APP_ID';

    // Token errors
    public const TOKEN_NOT_FOUND = 'TOKEN_NOT_FOUND';
    public const TOKEN_EXPIRED = 'TOKEN_EXPIRED';
    public const TOKEN_REFRESH_FAILED = 'TOKEN_REFRESH_FAILED';

    // Signature errors
    public const SIGNATURE_INVALID = 'SIGNATURE_INVALID';
    public const SIGNATURE_TIMESTAMP_INVALID = 'SIGNATURE_TIMESTAMP_INVALID';
    public const SIGNATURE_NONCE_MISSING = 'SIGNATURE_NONCE_MISSING';

    // HTTP errors
    public const HTTP_REQUEST_FAILED = 'HTTP_REQUEST_FAILED';
    public const HTTP_TIMEOUT = 'HTTP_TIMEOUT';
    public const HTTP_NETWORK_ERROR = 'HTTP_NETWORK_ERROR';

    // API errors
    public const API_ERROR = 'API_ERROR';
    public const API_UNAUTHORIZED = 'API_UNAUTHORIZED';
    public const API_FORBIDDEN = 'API_FORBIDDEN';
    public const API_NOT_FOUND = 'API_NOT_FOUND';
    public const API_CONFLICT = 'API_CONFLICT';
    public const API_RATE_LIMITED = 'API_RATE_LIMITED';
    public const API_SERVER_ERROR = 'API_SERVER_ERROR';

    // Validation errors
    public const VALIDATION_ERROR = 'VALIDATION_ERROR';
    public const VALIDATION_MISSING_REQUIRED = 'VALIDATION_MISSING_REQUIRED';
    public const VALIDATION_INVALID_FORMAT = 'VALIDATION_INVALID_FORMAT';

    // Custody business errors (4xxxx / 300004 / 120042 after the gateway)
    public const CUSTODY_VALIDATION_ERROR = 'CUSTODY_VALIDATION_ERROR';
    public const CUSTODY_STATE_ERROR = 'CUSTODY_STATE_ERROR';
    public const CUSTODY_RESOURCE_NOT_EXISTS = 'CUSTODY_RESOURCE_NOT_EXISTS';
    public const CUSTODY_INSUFFICIENT_FUNDS = 'CUSTODY_INSUFFICIENT_FUNDS';
    public const CUSTODY_BUSINESS_ERROR = 'CUSTODY_BUSINESS_ERROR';

    /**
     * Default human-readable messages for display, mirroring Node `ErrorCodeMessages`.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            self::CONFIG_MISSING_BASE_URL => 'Configuration missing: baseUrl is required',
            self::CONFIG_MISSING_APP_ID => 'Configuration missing: appId is required',
            self::CONFIG_MISSING_APP_SECRET => 'Configuration missing: appSecret is required',
            self::CONFIG_INVALID_APP_ID => 'Configuration invalid: appId must be a valid UUID',
            self::TOKEN_NOT_FOUND => 'Token not found in response',
            self::TOKEN_EXPIRED => 'Access token has expired',
            self::TOKEN_REFRESH_FAILED => 'Failed to refresh access token',
            self::SIGNATURE_INVALID => 'Invalid request signature',
            self::SIGNATURE_TIMESTAMP_INVALID => 'Request timestamp is invalid or expired',
            self::SIGNATURE_NONCE_MISSING => 'Request nonce is missing',
            self::HTTP_REQUEST_FAILED => 'HTTP request failed',
            self::HTTP_TIMEOUT => 'Request timed out',
            self::HTTP_NETWORK_ERROR => 'Network connection error',
            self::API_ERROR => 'API request failed',
            self::API_UNAUTHORIZED => 'Authentication failed',
            self::API_FORBIDDEN => 'Access forbidden',
            self::API_NOT_FOUND => 'Resource not found',
            self::API_CONFLICT => 'Resource conflict',
            self::API_RATE_LIMITED => 'Rate limit exceeded',
            self::API_SERVER_ERROR => 'Server error',
            self::VALIDATION_ERROR => 'Validation error',
            self::VALIDATION_MISSING_REQUIRED => 'Missing required field',
            self::VALIDATION_INVALID_FORMAT => 'Invalid field format',
            self::CUSTODY_VALIDATION_ERROR => 'Custody rejected the request (invalid parameters or business rule)',
            self::CUSTODY_STATE_ERROR => 'Custody rejected the request because of the current state (missing/duplicate/pending)',
            self::CUSTODY_RESOURCE_NOT_EXISTS => 'resourceKey does not exist or is not active in custody (400103)',
            self::CUSTODY_INSUFFICIENT_FUNDS => 'Insufficient balance or poolable amount in custody',
            self::CUSTODY_BUSINESS_ERROR => 'Other custody business error (see apiCode/apiConstant)',
        ];
    }

    /** Message for a given SDK error code, or null when unknown. */
    public static function messageFor(string|int $code): ?string
    {
        if (!is_string($code)) {
            return null;
        }
        return self::messages()[$code] ?? null;
    }
}
