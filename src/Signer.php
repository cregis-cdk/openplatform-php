<?php

declare(strict_types=1);

namespace CregisCdk\OpenPlatform;

use JsonException;
use JsonSerializable;
use stdClass;

/**
 * Message signature utilities.
 *
 * Algorithm (see docs/signature-spec.md):
 *   Basic:    md5(appSecret + appId + timestamp + nonce + md5(sortedBusinessJSON))
 *   Resource: md5(appSecret + appId + authorizationId + timestamp + nonce + md5(sortedBusinessJSON))
 *
 * The implementation matches the Node SDK `core/signature.ts` and the Java SDK
 * `Signer` exactly:
 *  - object keys are sorted recursively (array element order is preserved, but
 *    objects nested inside arrays are sorted too);
 *  - `null` object properties are dropped; `null` array elements and a `null`
 *    root serialize to an empty JSON object `{}`;
 *  - JSON output matches JS `JSON.stringify` (slashes/unicode raw, empty object
 *    as `{}`, empty array as `[]`).
 */
final class Signer
{
    public const TYPE_BASIC = 'basic';
    public const TYPE_RESOURCE = 'resource';

    private const NONCE_CHARS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    private function __construct()
    {
    }

    /** MD5 hash as lowercase hex. */
    public static function md5(string $data): string
    {
        return md5($data);
    }

    /** Generate a cryptographically secure random nonce (default 32 chars). */
    public static function generateNonce(int $length = 32): string
    {
        if ($length <= 0) {
            return '';
        }
        $max = strlen(self::NONCE_CHARS) - 1;
        $result = '';
        for ($i = 0; $i < $length; $i++) {
            $result .= self::NONCE_CHARS[random_int(0, $max)];
        }
        return $result;
    }

    /** Current Unix timestamp in seconds. */
    public static function getTimestamp(): int
    {
        return time();
    }

    /** Validate UUID format (matches the Node SDK regex). */
    public static function isValidUUID(string $value): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $value
        ) === 1;
    }

    /**
     * flags used for all JSON produced by the SDK, matching JS `JSON.stringify`.
     */
    public static function jsonFlags(): int
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if (defined('JSON_UNESCAPED_LINE_TERMINATORS')) {
            $flags |= JSON_UNESCAPED_LINE_TERMINATORS;
        }
        return $flags;
    }

    /**
     * Encode a value as JSON using JS-compatible escaping.
     *
     * @throws SDKException when the value cannot be JSON encoded
     */
    public static function encodeJson(mixed $value): string
    {
        try {
            return json_encode($value, self::jsonFlags() | JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SDKException(
                SDKErrorCode::VALIDATION_INVALID_FORMAT,
                'Unable to serialize JSON: ' . $e->getMessage()
            );
        }
    }

    /**
     * Recursively sort object keys, matching Node `sortKeys`.
     *
     * - null (root, property or array item) becomes an empty object `{}`;
     * - null object properties are omitted;
     * - arrays (PHP lists) keep element order, applying the same rules to items;
     * - associative arrays / objects / stdClass become sorted objects.
     *
     * @param mixed $value Value to sort
     * @param bool $rootIsObject Force the root to be treated as a JSON object
     *                           (all business payloads are objects, even `[]`).
     * @return mixed A tree of stdClass (objects) and PHP lists (arrays)
     */
    public static function sortKeys(mixed $value, bool $rootIsObject = false): mixed
    {
        if ($value === null) {
            return new stdClass();
        }

        if ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
            if ($value === null) {
                return new stdClass();
            }
        }

        if (is_object($value)) {
            return self::sortObject(get_object_vars($value));
        }

        if (is_array($value)) {
            if (!$rootIsObject && array_is_list($value)) {
                $result = [];
                foreach ($value as $item) {
                    $result[] = self::sortKeys($item, false);
                }
                return $result;
            }
            return self::sortObject($value);
        }

        return $value;
    }

    /**
     * Serialize business data to JSON with recursively sorted keys.
     *
     * @param array<mixed>|object|null $business
     */
    public static function serializeWithSortedKeys(array|object|null $business): string
    {
        return self::encodeJson(self::sortKeys($business, true));
    }

    /**
     * Calculate the Basic signature (OAuth endpoints).
     *
     * @param array<mixed>|object $business
     */
    public static function calculateBasicSignature(
        string $appSecret,
        string $appId,
        int $timestamp,
        string $nonce,
        array|object $business
    ): string {
        $businessMd5 = self::md5(self::serializeWithSortedKeys($business));
        $signString = $appId . $timestamp . $nonce . $businessMd5;
        return self::md5($appSecret . $signString);
    }

    /**
     * Calculate the Resource signature (third-party business endpoints).
     *
     * @param array<mixed>|object $business
     */
    public static function calculateResourceSignature(
        string $appSecret,
        string $appId,
        string $authorizationId,
        int $timestamp,
        string $nonce,
        array|object $business
    ): string {
        $businessMd5 = self::md5(self::serializeWithSortedKeys($business));
        $signString = $appId . $authorizationId . $timestamp . $nonce . $businessMd5;
        return self::md5($appSecret . $signString);
    }

    /**
     * Build the `basic` object for a Basic-signed request.
     *
     * @param array<mixed>|object $business
     * @return array{appId: string, timestamp: int, nonce: string, signature: string}
     */
    public static function buildBasicInfo(
        string $appSecret,
        string $appId,
        int $timestamp,
        string $nonce,
        array|object $business
    ): array {
        return [
            'appId' => $appId,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => self::calculateBasicSignature($appSecret, $appId, $timestamp, $nonce, $business),
        ];
    }

    /**
     * Build the `basic` object for a Resource-signed request.
     *
     * @param array<mixed>|object $business
     * @return array{appId: string, timestamp: int, nonce: string, signature: string, authorizationId: string}
     */
    public static function buildBasicInfoWithAuthorization(
        string $appSecret,
        string $appId,
        string $authorizationId,
        int $timestamp,
        string $nonce,
        array|object $business
    ): array {
        return [
            'appId' => $appId,
            'timestamp' => $timestamp,
            'nonce' => $nonce,
            'signature' => self::calculateResourceSignature(
                $appSecret,
                $appId,
                $authorizationId,
                $timestamp,
                $nonce,
                $business
            ),
            'authorizationId' => $authorizationId,
        ];
    }

    /**
     * Build the final request body JSON: `{ "basic": {...}, "business": {...} }`.
     *
     * @param array<string, mixed> $basic
     * @param array<mixed>|object $business
     */
    public static function buildSignatureBody(array $basic, array|object $business): string
    {
        return self::encodeJson([
            'basic' => (object) $basic,
            'business' => is_object($business) ? $business : (object) $business,
        ]);
    }

    /** Verify a timestamp is within tolerance (default 5 minutes). */
    public static function isTimestampValid(int $timestamp, int $toleranceSeconds = 300): bool
    {
        return abs(self::getTimestamp() - $timestamp) <= $toleranceSeconds;
    }

    /**
     * Equivalent of JS `encodeURIComponent` for path segments.
     */
    public static function encodeURIComponent(string $value): string
    {
        return strtr(rawurlencode($value), [
            '%21' => '!',
            '%27' => "'",
            '%28' => '(',
            '%29' => ')',
            '%2A' => '*',
        ]);
    }

    /**
     * Sort an object's entries into a stdClass with keys sorted like JS
     * `Array.prototype.sort()` (UTF-16 code units).
     *
     * @param array<int|string, mixed> $entries
     */
    private static function sortObject(array $entries): stdClass
    {
        $keys = [];
        foreach (array_keys($entries) as $key) {
            $keys[] = (string) $key;
        }
        usort($keys, [self::class, 'compareJsStrings']);

        $sorted = new stdClass();
        foreach ($keys as $key) {
            $value = $entries[$key];
            if ($value === null) {
                continue;
            }
            $sorted->{$key} = self::sortKeys($value, false);
        }
        return $sorted;
    }

    /**
     * Compare strings the way JS `.sort()` does: UTF-16 code unit order.
     */
    public static function compareJsStrings(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }
        $ua = self::utf16CodeUnits($a);
        $ub = self::utf16CodeUnits($b);
        $length = min(count($ua), count($ub));
        for ($i = 0; $i < $length; $i++) {
            if ($ua[$i] !== $ub[$i]) {
                return $ua[$i] < $ub[$i] ? -1 : 1;
            }
        }
        return count($ua) <=> count($ub);
    }

    /**
     * Decode a UTF-8 string into UTF-16 code units.
     *
     * @return list<int>
     */
    private static function utf16CodeUnits(string $value): array
    {
        $units = [];
        $length = strlen($value);
        $i = 0;
        while ($i < $length) {
            $b0 = ord($value[$i]);
            if ($b0 < 0x80) {
                $cp = $b0;
                $i += 1;
            } elseif (($b0 & 0xE0) === 0xC0 && $i + 1 < $length) {
                $cp = (($b0 & 0x1F) << 6) | (ord($value[$i + 1]) & 0x3F);
                $i += 2;
            } elseif (($b0 & 0xF0) === 0xE0 && $i + 2 < $length) {
                $cp = (($b0 & 0x0F) << 12)
                    | ((ord($value[$i + 1]) & 0x3F) << 6)
                    | (ord($value[$i + 2]) & 0x3F);
                $i += 3;
            } elseif (($b0 & 0xF8) === 0xF0 && $i + 3 < $length) {
                $cp = (($b0 & 0x07) << 18)
                    | ((ord($value[$i + 1]) & 0x3F) << 12)
                    | ((ord($value[$i + 2]) & 0x3F) << 6)
                    | (ord($value[$i + 3]) & 0x3F);
                $i += 4;
            } else {
                // Invalid UTF-8 byte: fall back to the raw byte value.
                $cp = $b0;
                $i += 1;
            }

            if ($cp < 0x10000) {
                $units[] = $cp;
            } else {
                $cp -= 0x10000;
                $units[] = 0xD800 | ($cp >> 10);
                $units[] = 0xDC00 | ($cp & 0x3FF);
            }
        }
        return $units;
    }
}
