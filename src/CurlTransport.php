<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

/**
 * Default HTTP transport backed by the PHP cURL extension.
 */
final class CurlTransport implements HttpTransport
{
    public function send(HttpRequest $request): HttpResponse
    {
        if (!function_exists('curl_init')) {
            throw new SDKException(
                SDKErrorCode::HTTP_REQUEST_FAILED,
                'The PHP cURL extension is required'
            );
        }

        $ch = curl_init($request->url);
        if ($ch === false) {
            throw new SDKException(
                SDKErrorCode::HTTP_REQUEST_FAILED,
                'Failed to initialize cURL'
            );
        }

        $headerLines = [];
        foreach ($request->headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $responseHeaders = [];
        $timeoutMs = max(1, (int) ceil($request->timeout * 1000));

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, 'HTTP/')) {
                    return $length;
                }
                $parts = explode(':', $trimmed, 2);
                if (count($parts) === 2) {
                    $name = strtolower(trim($parts[0]));
                    $value = trim($parts[1]);
                    if (isset($responseHeaders[$name])) {
                        $responseHeaders[$name] .= ', ' . $value;
                    } else {
                        $responseHeaders[$name] = $value;
                    }
                }
                return $length;
            },
        ];

        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }

        if (curl_setopt_array($ch, $options) === false) {
            curl_close($ch);
            throw new SDKException(
                SDKErrorCode::HTTP_REQUEST_FAILED,
                'Failed to configure cURL options'
            );
        }

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if ($body === false) {
            if ($errno === CURLE_OPERATION_TIMEDOUT
                || stripos($error, 'timed out') !== false
                || stripos($error, 'timeout') !== false) {
                throw new SDKException(SDKErrorCode::HTTP_TIMEOUT, 'Request timeout', 408);
            }
            throw new SDKException(
                SDKErrorCode::HTTP_NETWORK_ERROR,
                'Network error: ' . ($error !== '' ? $error : 'cURL request failed'),
                0
            );
        }

        return new HttpResponse($statusCode, (string) $body, $responseHeaders);
    }
}
