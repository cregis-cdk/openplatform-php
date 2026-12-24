<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

use stdClass;

/**
 * Callback signature verification (HMAC-SHA256).
 *
 * Matches the Node SDK `CallbackService`:
 *
 *   Without event:
 *     HMAC-SHA256(appSecret, appId + "." + timestamp + "." + md5(sortedJSON(data)))
 *   With event:
 *     HMAC-SHA256(appSecret, appId + "." + event + "." + timestamp + "." + md5(sortedJSON(data)))
 *
 * `data` participates through a sorted-key JSON serialization + MD5, so
 * tampering with the payload changes the signature. Note this uses the
 * callback-specific key sort (null properties are preserved), unlike the
 * request signer which drops nulls.
 */
final class CallbackService
{
    /**
     * Verify a callback signature in constant time.
     *
     * @param array{
     *   appSecret: string,
     *   appId: string,
     *   event?: string|null,
     *   timestamp: string,
     *   signature?: string|null,
     *   data?: array<mixed>|object|null
     * } $params
     * @return bool true if signature is valid, false otherwise
     */
    public function verifySignature(array $params): bool
    {
        $signature = $params['signature'] ?? null;
        if (!is_string($signature)) {
            return false;
        }

        $expected = $this->buildSignature(
            (string) ($params['appSecret'] ?? ''),
            (string) ($params['appId'] ?? ''),
            (string) ($params['timestamp'] ?? ''),
            isset($params['event']) ? (string) $params['event'] : null,
            array_key_exists('data', $params) ? $params['data'] : null
        );

        return hash_equals($expected, $signature);
    }

    /**
     * Build a callback signature (useful for testing).
     *
     * @param array<mixed>|object|null $data Optional event data payload
     * @return string HMAC-SHA256 signature in lowercase hex
     */
    public function buildSignature(
        string $appSecret,
        string $appId,
        string $timestamp,
        ?string $event = null,
        array|object|null $data = null
    ): string {
        $signData = $appId;
        if ($event !== null && $event !== '') {
            $signData .= '.' . $event;
        }
        $signData .= '.' . $timestamp;
        if ($data !== null) {
            $signData .= '.' . $this->buildDataDigest($data);
        }

        return hash_hmac('sha256', $signData, $appSecret);
    }

    /**
     * Deterministic digest of the data payload: sorted-key JSON + MD5.
     *
     * @param array<mixed>|object $data
     */
    private function buildDataDigest(array|object $data): string
    {
        $sorted = $this->sortObjectKeys($data, true);
        return Signer::md5(Signer::encodeJson($sorted));
    }

    /**
     * Recursively sort object keys, mirroring Node callback `sortObjectKeys`.
     *
     * Unlike the request signer: null values are kept, and null array items
     * stay null. Root `data` is always serialized as a JSON object.
     *
     * @return mixed A tree of stdClass (objects) and PHP lists (arrays)
     */
    private function sortObjectKeys(mixed $value, bool $rootIsObject = false): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
            if ($value === null || is_scalar($value)) {
                return $value;
            }
        }

        if (is_object($value)) {
            return $this->sortObjectEntries(get_object_vars($value));
        }

        if (is_array($value)) {
            if (!$rootIsObject && array_is_list($value)) {
                $result = [];
                foreach ($value as $item) {
                    $result[] = $this->sortObjectKeys($item, false);
                }
                return $result;
            }
            return $this->sortObjectEntries($value);
        }

        return $value;
    }

    /**
     * @param array<int|string, mixed> $entries
     */
    private function sortObjectEntries(array $entries): stdClass
    {
        $keys = [];
        foreach (array_keys($entries) as $key) {
            $keys[] = (string) $key;
        }
        usort($keys, [Signer::class, 'compareJsStrings']);

        $sorted = new stdClass();
        foreach ($keys as $key) {
            $sorted->{$key} = $this->sortObjectKeys($entries[$key], false);
        }
        return $sorted;
    }
}
