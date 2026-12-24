<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * Maps gateway/custody API business codes to SDK classifications and messages.
 *
 * Mirrors the Node SDK `mapApiError` in `core/error.ts`.
 */
final class ErrorMapper
{
    private function __construct()
    {
    }

    /**
     * @return array{code: string, message: string}
     */
    public static function map(int $code, string $message): array
    {
        // ---- gateway codes (openplatform-api-service) ----
        switch ($code) {
            case 40001:
                return [
                    'code' => SDKErrorCode::VALIDATION_MISSING_REQUIRED,
                    'message' => 'Missing required parameter: ' . $message,
                ];
            case 40002:
                return [
                    'code' => SDKErrorCode::VALIDATION_INVALID_FORMAT,
                    'message' => 'Invalid parameter format: ' . $message,
                ];
            case 40101:
            case 40102:
            case 40103:
            case 40104:
            case 40105:
            case 40106:
            case 40107:
                return [
                    'code' => SDKErrorCode::API_UNAUTHORIZED,
                    'message' => 'Authentication failed: ' . $message,
                ];
            case 40301:
                return [
                    'code' => SDKErrorCode::API_FORBIDDEN,
                    'message' => 'Access denied: ' . $message,
                ];
            case 40401:
                return [
                    'code' => SDKErrorCode::API_NOT_FOUND,
                    'message' => 'Resource not found: ' . $message,
                ];
            case 40901:
            case 40902:
                return [
                    'code' => SDKErrorCode::API_CONFLICT,
                    'message' => 'Conflict: ' . $message,
                ];
            case 42901:
                return [
                    'code' => SDKErrorCode::API_RATE_LIMITED,
                    'message' => 'Rate limit exceeded: ' . $message,
                ];
            case 500:
                return [
                    'code' => SDKErrorCode::API_SERVER_ERROR,
                    'message' => 'Upstream failure (gateway dropped custody body): ' . $message,
                ];
            case 50001:
                return [
                    'code' => SDKErrorCode::API_SERVER_ERROR,
                    'message' => 'Server error: ' . $message,
                ];
            case 50301:
                return [
                    'code' => SDKErrorCode::API_SERVER_ERROR,
                    'message' => 'Service unavailable: ' . $message,
                ];
            default:
                break;
        }

        // ---- custody business codes ----
        $info = CustodyErrors::info($code);
        if ($info !== null) {
            $prefix = 'Custody error [' . $code . '] ' . $info['constant'];
            $text = ($message !== '' && $message !== $info['constant'])
                ? $prefix . ': ' . $message
                : $prefix . ': ' . $info['meaning'];

            if ($code === CustodyErrors::THIRD_PARTY_RESOURCE_KEY_NOT_EXISTS) {
                return ['code' => SDKErrorCode::CUSTODY_RESOURCE_NOT_EXISTS, 'message' => $text];
            }
            if ($code === CustodyErrors::ACCOUNT_BALANCE_NOT_ENOUGH
                || $code === CustodyErrors::ADDRESS_BALANCE_NOT_ENOUGH) {
                return ['code' => SDKErrorCode::CUSTODY_INSUFFICIENT_FUNDS, 'message' => $text];
            }

            switch ($info['category']) {
                case 'VALIDATION':
                    return ['code' => SDKErrorCode::CUSTODY_VALIDATION_ERROR, 'message' => $text];
                case 'STATE':
                    return ['code' => SDKErrorCode::CUSTODY_STATE_ERROR, 'message' => $text];
                default:
                    return ['code' => SDKErrorCode::CUSTODY_BUSINESS_ERROR, 'message' => $text];
            }
        }

        if ($code >= 40000 && $code < 50000) {
            return [
                'code' => SDKErrorCode::API_ERROR,
                'message' => 'API error [' . $code . ']: ' . $message,
            ];
        }

        return ['code' => SDKErrorCode::API_ERROR, 'message' => $message];
    }
}
