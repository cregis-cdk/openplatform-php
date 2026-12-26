<?php

declare(strict_types=1);

namespace CregisCdk\OpenPlatform;

use stdClass;

/**
 * Cregis OpenPlatform SDK.
 *
 * Supports all third-party business APIs from the Node SDK
 * `src/core/index.ts`: OAuth authorization, treasury units, addresses,
 * merchant/user/board management, coins/fund control/whitelist, payouts,
 * pooling, task approval, transactions and callback verification.
 *
 * Request payloads are PHP associative arrays following `src/types.ts`; the
 * response `data` is returned as decoded associative arrays.
 */
class CregisCdkClient
{
    private Config $config;
    private HttpClient $http;
    private CallbackService $callbackService;

    public function __construct(Config $config, ?HttpTransport $transport = null)
    {
        $this->config = $config;
        $this->http = new HttpClient($config, $transport);
        $this->callbackService = new CallbackService();
    }

    // ============ OAuth / Authorization Methods ============

    /**
     * Get authorization URL for OAuth flow.
     * POST /api/thirdparty/oauth/authorizeUrl
     *
     * @param array{
     *   permissions?: list<string>,
     *   state?: string,
     *   callback?: string,
     *   token?: string,
     *   redirectUri?: string
     * } $params `redirectUri` is deprecated and never sent.
     * @return array<string, mixed>|null
     */
    public function getAuthorizationUrl(array $params): ?array
    {
        $business = [];
        foreach (['permissions', 'state', 'callback', 'token'] as $key) {
            if (array_key_exists($key, $params) && $params[$key] !== null) {
                $business[$key] = $params[$key];
            }
        }
        return $this->postBasic('/api/thirdparty/oauth/authorizeUrl', $business);
    }

    // ============ Treasury Unit Methods ============

    /**
     * Create a new treasury unit.
     * POST /api/thirdparty/treasury/create
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function createTreasuryUnit(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/create', $authorizationId, $request);
    }

    /**
     * Create a custom treasury unit.
     * POST /api/thirdparty/treasury/create-custom
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function createCustomUnit(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/create-custom', $authorizationId, $request);
    }

    /**
     * List treasury units.
     * POST /api/thirdparty/treasury/list
     *
     * @param array{pageSize?: int, pageNum?: int, sortFields?: string} $options
     * @return list<mixed>|null
     */
    public function listTreasuryUnits(string $authorizationId, array $options = []): ?array
    {
        $business = [];
        foreach (['pageSize', 'pageNum', 'sortFields'] as $key) {
            if (array_key_exists($key, $options) && self::isJsTruthy($options[$key])) {
                $business[$key] = $options[$key];
            }
        }
        return $this->postResource('/api/thirdparty/treasury/list', $authorizationId, $business);
    }

    /**
     * Get treasury unit addresses.
     * POST /api/thirdparty/treasury/address
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function getTreasuryUnitAddress(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/address', $authorizationId, $request);
    }

    /**
     * Get unit addresses by account id.
     * POST /api/thirdparty/treasury/address-by-account/{cusAccountId}
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function getUnitAddressByAccount(
        string $authorizationId,
        int $cusAccountId,
        array $request = []
    ): ?array {
        return $this->postResource(
            '/api/thirdparty/treasury/address-by-account/' . $cusAccountId,
            $authorizationId,
            $request
        );
    }

    /**
     * Pooling request - sweep funds to the primary account.
     * POST /api/thirdparty/treasury/pooling
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function pooling(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/pooling', $authorizationId, $request);
    }

    /**
     * List unit accounts.
     * POST /api/thirdparty/treasury/list-unit-account/{unitId}
     *
     * @return list<mixed>|null
     */
    public function listUnitAccount(string $authorizationId, int $unitId): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/list-unit-account/' . $unitId,
            $authorizationId,
            []
        );
    }

    /**
     * Create unit address by unit account type.
     * POST /api/thirdparty/treasury/create-unit-address/{unitId}/{accountType}/{network}/{coinId}/{number}
     *
     * @param array{
     *   unitId: int,
     *   accountType: string,
     *   network: string,
     *   coinId: string,
     *   number: int
     * } $request
     * @return list<mixed>|null
     */
    public function createUnitAddress(string $authorizationId, array $request): ?array
    {
        $values = [
            $this->requireField($request, 'unitId'),
            $this->requireField($request, 'accountType'),
            $this->requireField($request, 'network'),
            $this->requireField($request, 'coinId'),
            $this->requireField($request, 'number'),
        ];
        $segments = [];
        foreach ($values as $value) {
            $segments[] = Signer::encodeURIComponent(self::jsString($value));
        }
        return $this->postResource(
            '/api/thirdparty/treasury/create-unit-address/' . implode('/', $segments),
            $authorizationId,
            []
        );
    }

    /**
     * Create unit address by account id.
     * POST /api/thirdparty/treasury/create-unit-address-by-account/{cusAccountId}/{number}
     *
     * @return list<mixed>|null
     */
    public function createUnitAddressByAccount(
        string $authorizationId,
        int $cusAccountId,
        int $number
    ): ?array {
        return $this->postResource(
            '/api/thirdparty/treasury/create-unit-address-by-account/' . $cusAccountId . '/' . $number,
            $authorizationId,
            []
        );
    }

    // ============ Merchant / User / Board ============

    /**
     * Register merchant enterprise.
     * POST /api/thirdparty/merchant/register
     *
     * When `$authorizationId` is provided (non-empty) the request is signed
     * with the resource signature and the gateway derives belongToResourceKey
     * from that authorization record; otherwise the Basic signature is used.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function registerMerchant(array $request, ?string $authorizationId = null): ?array
    {
        if ($authorizationId !== null && $authorizationId !== '') {
            return $this->postResource('/api/thirdparty/merchant/register', $authorizationId, $request);
        }
        return $this->postBasic('/api/thirdparty/merchant/register', $request);
    }

    /**
     * Add a user.
     * POST /api/thirdparty/user/add
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function addUser(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/user/add', $authorizationId, $request);
    }

    /**
     * Initialize guardian board.
     * POST /api/thirdparty/board/init
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function initBoard(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/board/init', $authorizationId, $request);
    }

    /**
     * Update an existing board.
     * POST /api/thirdparty/board/update
     *
     * The change goes through the approval flow and returns an audit task.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function updateBoard(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/board/update', $authorizationId, $request);
    }

    // ============ Coins / Rules ============

    /**
     * Add coins to unit.
     * POST /api/thirdparty/treasury/add-coins
     *
     * @param array<string, mixed> $request
     * @return list<mixed>|null
     */
    public function addCoins(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/add-coins', $authorizationId, $request);
    }

    /**
     * Update fund control rules.
     * POST /api/thirdparty/treasury/fund-control-update
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function updateFundControl(string $authorizationId, array $request): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/fund-control-update',
            $authorizationId,
            $request
        );
    }

    /**
     * Update whitelist.
     * POST /api/thirdparty/treasury/whitelist-update
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function updateWhitelist(string $authorizationId, array $request): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/whitelist-update',
            $authorizationId,
            $request
        );
    }

    // ============ Payout Methods ============

    /**
     * Create a payout order.
     * POST /api/thirdparty/treasury/payout
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>|null
     */
    public function createPayout(string $authorizationId, array $request): ?array
    {
        return $this->postResource('/api/thirdparty/treasury/payout', $authorizationId, $request);
    }

    /**
     * List transfer-out orders.
     * POST /api/thirdparty/treasury/transfer-out-orders
     *
     * @param array{
     *   pageIndex?: int,
     *   pageSize?: int,
     *   sortFields?: string,
     *   queryList?: list<array<string, mixed>>
     * } $options
     * @return array<string, mixed>|null
     */
    public function listTransferOutOrders(string $authorizationId, array $options = []): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/transfer-out-orders',
            $authorizationId,
            $this->buildQueryOptions($options)
        );
    }

    /**
     * List transfer-in orders.
     * POST /api/thirdparty/treasury/transfer-in-orders
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function listTransferInOrders(string $authorizationId, array $options = []): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/transfer-in-orders',
            $authorizationId,
            $this->buildQueryOptions($options)
        );
    }

    // ============ Signature Task Methods ============

    /**
     * Submit task approval/rejection.
     * POST /api/thirdparty/treasury/submit-task/{taskId}
     *
     * @param array<string, mixed> $request
     */
    public function submitTask(string $authorizationId, string $taskId, array $request): void
    {
        $this->postResource(
            '/api/thirdparty/treasury/submit-task/' . $taskId,
            $authorizationId,
            $request
        );
    }

    /**
     * List audit tasks.
     * POST /api/thirdparty/treasury/tasks
     *
     * @param array{
     *   pageNum?: int,
     *   pageSize?: int,
     *   businessId?: string,
     *   taskType?: string,
     *   taskId?: string,
     *   state?: string
     * } $options
     * @return array<string, mixed>|null
     */
    public function listTasks(string $authorizationId, array $options = []): ?array
    {
        $business = [];
        foreach (['pageNum', 'pageSize', 'businessId', 'taskType', 'taskId', 'state'] as $key) {
            if (array_key_exists($key, $options) && $options[$key] !== null) {
                $business[$key] = $options[$key];
            }
        }
        return $this->postResource('/api/thirdparty/treasury/tasks', $authorizationId, $business);
    }

    /**
     * Get task detail.
     * POST /api/thirdparty/task/detail
     *
     * Returns a plain array with no pagination envelope.
     *
     * @param array{businessId: string, taskType: string} $query
     * @return list<mixed>|null
     */
    public function getTaskDetail(string $authorizationId, array $query): ?array
    {
        $business = [];
        foreach (['businessId', 'taskType'] as $key) {
            if (array_key_exists($key, $query) && $query[$key] !== null) {
                $business[$key] = $query[$key];
            }
        }
        return $this->postResource('/api/thirdparty/task/detail', $authorizationId, $business);
    }

    // ============ Transaction Methods ============

    /**
     * List activities.
     * POST /api/thirdparty/treasury/activities
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function listActivities(string $authorizationId, array $options = []): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/activities',
            $authorizationId,
            $this->buildQueryOptions($options)
        );
    }

    /**
     * List fund records (account-level).
     * POST /api/thirdparty/treasury/fund-records
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function listFundRecords(string $authorizationId, array $options = []): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/fund-records',
            $authorizationId,
            $this->buildQueryOptions($options)
        );
    }

    /**
     * List fund records (unit-level).
     * POST /api/thirdparty/treasury/unit-fund-records
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    public function listUnitFundRecords(string $authorizationId, array $options = []): ?array
    {
        return $this->postResource(
            '/api/thirdparty/treasury/unit-fund-records',
            $authorizationId,
            $this->buildQueryOptions($options)
        );
    }

    // ============ Callback Methods ============

    /**
     * Verify a callback and dispatch to the business handler.
     *
     * Defences applied before the handler runs (mirrors Node `onCallback`):
     *  - `X-App-Id` must match the configured `appId`
     *  - `X-Timestamp` must be within `callbackTimestampToleranceMs` (default 5 min)
     *  - the HMAC-SHA256 signature must verify over the parsed body
     *
     * The raw `X-Signature` header may carry a `sha256=` prefix.
     *
     * @param array{
     *   headers: array<string, mixed>,
     *   body?: array<mixed>|object
     * } $request Request headers (case-insensitive) and parsed JSON body
     * @param callable(array<mixed>|object, string|null): mixed $callback
     */
    public function onCallback(array $request, callable $callback): void
    {
        $headers = self::normalizeHeaders($request['headers'] ?? []);
        $body = $request['body'] ?? [];

        $rawSignature = $headers['x-signature'] ?? null;
        $signature = $rawSignature === null ? null : preg_replace('/^sha256=/', '', $rawSignature);
        $timestamp = $headers['x-timestamp'] ?? null;
        $appId = $headers['x-app-id'] ?? null;
        $event = $headers['x-event'] ?? null;

        if ($signature === null || $signature === '' || $timestamp === null || $timestamp === '' || $appId === null || $appId === '') {
            throw new SDKException(
                SDKErrorCode::SIGNATURE_INVALID,
                'Missing required signature, timestamp or appId headers'
            );
        }

        if ($appId !== $this->config->appId) {
            throw new SDKException(
                SDKErrorCode::SIGNATURE_INVALID,
                'Callback appId does not match the configured appId'
            );
        }

        $tolerance = $this->config->callbackTimestampToleranceMs;
        if ($tolerance > 0) {
            if (!is_numeric($timestamp) || !is_finite((float) $timestamp)) {
                throw new SDKException(
                    SDKErrorCode::SIGNATURE_INVALID,
                    'Callback timestamp outside the allowed window'
                );
            }
            $nowMs = (int) floor(microtime(true) * 1000);
            if (abs($nowMs - (float) $timestamp) > $tolerance) {
                throw new SDKException(
                    SDKErrorCode::SIGNATURE_INVALID,
                    'Callback timestamp outside the allowed window'
                );
            }
        }

        $isValid = $this->callbackService->verifySignature([
            'appSecret' => $this->config->appSecret,
            'appId' => $appId,
            'event' => $event,
            'timestamp' => $timestamp,
            'signature' => $signature,
            'data' => $body,
        ]);

        if (!$isValid) {
            throw new SDKException(
                SDKErrorCode::SIGNATURE_INVALID,
                'Invalid callback signature'
            );
        }

        if ($this->config->debug) {
            error_log(
                '[CregisCdkClient] Callback verified: ' . Signer::encodeJson([
                    'event' => $event,
                    'timestamp' => $timestamp,
                ])
            );
        }

        $callback($body, $event);
    }

    // ============ Utility Methods ============

    /**
     * Safe config summary; never exposes appSecret.
     *
     * @return array{baseUrl: string, appId: string, timeout: int|float, debug: bool}
     */
    public function getConfig(): array
    {
        return $this->config->toArray();
    }

    public function getCallbackService(): CallbackService
    {
        return $this->callbackService;
    }

    /**
     * @param array<mixed>|object $business
     * @return array{basic: array<string, mixed>, business: array<mixed>|object}
     */
    private function buildResourceRequest(string $authorizationId, array|object $business): array
    {
        $timestamp = Signer::getTimestamp();
        $nonce = Signer::generateNonce();
        return [
            'basic' => Signer::buildBasicInfoWithAuthorization(
                $this->config->appSecret,
                $this->config->appId,
                $authorizationId,
                $timestamp,
                $nonce,
                $business
            ),
            'business' => $business,
        ];
    }

    /**
     * @param array<mixed>|object $business
     * @return array{basic: array<string, mixed>, business: array<mixed>|object}
     */
    private function buildBasicRequest(array|object $business): array
    {
        $timestamp = Signer::getTimestamp();
        $nonce = Signer::generateNonce();
        return [
            'basic' => Signer::buildBasicInfo(
                $this->config->appSecret,
                $this->config->appId,
                $timestamp,
                $nonce,
                $business
            ),
            'business' => $business,
        ];
    }

    /** @param array<mixed>|object $business */
    private function postResource(string $path, string $authorizationId, array|object $business): mixed
    {
        $request = $this->buildResourceRequest($authorizationId, $business);
        return $this->postEnvelope($path, $request['basic'], $request['business']);
    }

    /** @param array<mixed>|object $business */
    private function postBasic(string $path, array|object $business): mixed
    {
        $request = $this->buildBasicRequest($business);
        return $this->postEnvelope($path, $request['basic'], $request['business']);
    }

    /**
     * @param array<string, mixed> $basic
     * @param array<mixed>|object $business
     */
    private function postEnvelope(string $path, array $basic, array|object $business): mixed
    {
        return $this->http->post($path, [
            'basic' => (object) $basic,
            // Business is always a JSON object, even when empty (Node sends {}).
            'business' => is_object($business) ? $business : (object) $business,
        ]);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    private function buildQueryOptions(array $options): array
    {
        $business = [];
        if (array_key_exists('pageIndex', $options) && $options['pageIndex'] !== null) {
            $business['pageIndex'] = $options['pageIndex'];
        }
        foreach (['pageSize', 'sortFields', 'queryList'] as $key) {
            if (array_key_exists($key, $options) && self::isJsTruthy($options[$key])) {
                $business[$key] = $options[$key];
            }
        }
        return $business;
    }

    /**
     * @param array<string, mixed> $request
     */
    private function requireField(array $request, string $key): mixed
    {
        if (!array_key_exists($key, $request) || $request[$key] === null) {
            throw new SDKException(
                SDKErrorCode::VALIDATION_MISSING_REQUIRED,
                'Missing required field: ' . $key
            );
        }
        return $request[$key];
    }

    /** JS truthiness (`[]` and `{}` are truthy, `"0"` is truthy). */
    private static function isJsTruthy(mixed $value): bool
    {
        if ($value === null || $value === false) {
            return false;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0 && !is_nan((float) $value);
        }
        if (is_string($value)) {
            return $value !== '';
        }
        return true;
    }

    /** JS `String(value)` for path segments. */
    private static function jsString(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_float($value) && floor($value) === $value && is_finite($value)) {
            return (string) (int) $value;
        }
        return (string) $value;
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, string>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            if (is_array($value)) {
                $value = reset($value);
            }
            if ($value === null) {
                continue;
            }
            $normalized[strtolower((string) $name)] = (string) $value;
        }
        return $normalized;
    }
}
