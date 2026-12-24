<?php

declare(strict_types=1);

namespace CregisKit\OpenPlatform;

use JsonException;

/**
 * HTTP client for API requests.
 *
 * Adds SDK identification headers, encodes JSON, unwraps the
 * `{code, message, data, traceId}` response envelope and maps errors.
 */
final class HttpClient
{
    private Config $config;
    private HttpTransport $transport;

    public function __construct(Config $config, ?HttpTransport $transport = null)
    {
        $this->config = $config;
        $this->transport = $transport ?? $config->transport ?? new CurlTransport();
    }

    /**
     * Send a GET request.
     *
     * @param array<string, mixed> $params Query parameters
     */
    public function get(string $url, array $params = []): mixed
    {
        return $this->request('GET', $url, null, $params);
    }

    /**
     * Send a POST request with a JSON body.
     *
     * @param array<mixed>|object|null $data
     */
    public function post(string $url, array|object|null $data = null): mixed
    {
        return $this->request('POST', $url, $data);
    }

    /**
     * Send a PUT request with a JSON body.
     *
     * @param array<mixed>|object|null $data
     */
    public function put(string $url, array|object|null $data = null): mixed
    {
        return $this->request('PUT', $url, $data);
    }

    /**
     * Send a DELETE request.
     *
     * @param array<string, mixed> $params Query parameters
     */
    public function delete(string $url, array $params = []): mixed
    {
        return $this->request('DELETE', $url, null, $params);
    }

    /**
     * @param array<mixed>|object|null $data
     * @param array<string, mixed> $params
     */
    private function request(string $method, string $url, array|object|null $data = null, array $params = []): mixed
    {
        $fullUrl = $this->buildUrl($url, $params);
        $body = $data === null ? null : Signer::encodeJson($data);

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => SdkInfo::userAgent(),
            'X-SDK-Name' => SdkInfo::NAME,
            'X-SDK-Version' => SdkInfo::VERSION,
            'X-SDK-Language' => SdkInfo::LANGUAGE,
        ];

        if ($this->config->debug) {
            error_log('[SDK Request] ' . $method . ' ' . $fullUrl);
        }

        $request = new HttpRequest(
            $method,
            $fullUrl,
            $headers,
            $body,
            $this->config->timeout
        );

        $response = $this->transport->send($request);
        return $this->handleResponse($response);
    }

    /** @param array<string, mixed> $params */
    private function buildUrl(string $url, array $params): string
    {
        $base = rtrim($this->config->baseUrl, '/');
        $isAbsolute = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
        $fullUrl = $isAbsolute ? $url : $base . '/' . ltrim($url, '/');

        if ($params !== []) {
            $filtered = [];
            foreach ($params as $key => $value) {
                if ($value !== null) {
                    $filtered[$key] = $value;
                }
            }
            if ($filtered !== []) {
                $query = http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);
                if ($query !== '') {
                    $fullUrl .= (str_contains($fullUrl, '?') ? '&' : '?') . $query;
                }
            }
        }

        return $fullUrl;
    }

    /**
     * Unwrap the response envelope and map errors.
     */
    private function handleResponse(HttpResponse $response): mixed
    {
        $status = $response->statusCode;
        $raw = $response->body;
        $decoded = null;
        $jsonError = null;

        if ($raw !== '') {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $jsonError = $e;
            }
        }

        $isSuccessStatus = $status >= 200 && $status < 300;

        // Non-2xx: if the body carries the standard envelope, map its code;
        // otherwise map the HTTP status itself.
        if (!$isSuccessStatus) {
            if (is_array($decoded) && array_key_exists('code', $decoded) && is_numeric($decoded['code'])) {
                $message = array_key_exists('message', $decoded) && !is_array($decoded['message'])
                    ? (string) $decoded['message']
                    : 'Unknown error';
                $traceId = isset($decoded['traceId']) && is_scalar($decoded['traceId'])
                    ? (string) $decoded['traceId']
                    : null;
                throw SDKException::fromApiResponse(
                    (int) $decoded['code'],
                    $message,
                    $status,
                    $traceId
                );
            }

            $message = self::httpStatusMessage($status);
            throw new SDKException(
                $status >= 500 ? SDKErrorCode::API_SERVER_ERROR : SDKErrorCode::API_ERROR,
                $message,
                $status
            );
        }

        if (!is_array($decoded)) {
            $detail = $jsonError !== null
                ? $jsonError->getMessage()
                : 'response body is empty or not a JSON object';
            throw new SDKException(
                SDKErrorCode::HTTP_REQUEST_FAILED,
                'Invalid JSON response: ' . $detail,
                $status
            );
        }

        if (!array_key_exists('code', $decoded) || !is_numeric($decoded['code'])) {
            throw new SDKException(
                SDKErrorCode::HTTP_REQUEST_FAILED,
                'Invalid API response: missing code',
                $status
            );
        }

        $code = (int) $decoded['code'];

        if ($code === 0 || $code === 200) {
            if (!array_key_exists('data', $decoded)) {
                return $decoded;
            }
            return $decoded['data'];
        }

        $message = array_key_exists('message', $decoded) && is_scalar($decoded['message'])
            ? (string) $decoded['message']
            : 'Unknown error';
        $traceId = array_key_exists('traceId', $decoded) && is_string($decoded['traceId'])
            ? $decoded['traceId']
            : null;

        throw SDKException::fromApiResponse($code, $message, $status, $traceId);
    }

    private static function httpStatusMessage(int $status): string
    {
        return match ($status) {
            400 => 'Bad request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not found',
            429 => 'Rate limit exceeded',
            500 => 'Internal server error',
            502 => 'Bad gateway',
            503 => 'Service unavailable',
            504 => 'Gateway timeout',
            default => 'HTTP ' . $status,
        };
    }
}
