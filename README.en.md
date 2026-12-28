<p align="center">English | <a href="./README.md">简体中文</a></p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/cregis-cdk/.github/main/assets/logo-horizontal-white.svg">
    <img src="https://raw.githubusercontent.com/cregis-cdk/.github/main/assets/logo-horizontal.svg" width="320" alt="Cregis CDK">
  </picture>
</p>

<p align="center">
  <a href="https://cregis-cdk.github.io">Website</a> ·
  <a href="https://github.com/cregis-cdk">GitHub Org</a> ·
  <a href="https://github.com/cregis-cdk/openplatform-php">PHP SDK</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License: MIT">
  <img src="https://img.shields.io/badge/PHP-%3E%3D%208.1-777BB4.svg" alt="PHP >= 8.1">
  <img src="https://img.shields.io/badge/Composer-cregis--cdk%2Fopenplatform--php-885630.svg" alt="Composer: cregis-cdk/openplatform-php">
</p>

# Cregis OpenPlatform PHP SDK

**Current version: 0.2.0** · Composer package: `cregis-cdk/openplatform-php` · Namespace: `CregisCdk\OpenPlatform`

---

## Introduction

Official PHP SDK for the Cregis Custody OpenPlatform, covering **OAuth authorization, Treasury Unit, address management, coins / fund control / whitelist, payout / pooling, approval tasks, merchant / user / Board, transaction records, and callback signature verification**, 26 third-party business APIs in total.

**Key Features**

- PHP >= 8.1, zero third-party runtime dependencies (only built-in cURL, JSON, hash)
- Automatic signing: Basic (OAuth) and Resource (other business APIs), keys recursively sorted, consistent with the gateway and Node / Java SDK verification
- Unified exception model `SDKException`: preserves the raw business code `apiCode`, `traceId`, HTTP status, and custody error mapping
- Callback verification: HMAC-SHA256, timestamp window replay protection, `appId` binding
- Injectable custom `HttpTransport` for offline testing
- PSR-4 autoloading: `CregisCdk\OpenPlatform\` → `src/`

---

## Access Modes & Vault Environment

The OpenPlatform supports three access modes. **The vault runtime environment (TEE) is determined by the creation method and the authorizing entity**:

| Access Mode | Identity Relationship | Authorization & Calls | Who Determines the Vault Environment |
| --- | --- | --- | --- |
| 1. Target enterprise authorizes the developer to act on its behalf | The developer has no Custody enterprise identity; the target enterprise has one | The target enterprise completes authorization on the authorization page; the developer uses `authorizationId` to create treasury units, initiate payouts, etc. on behalf of the target enterprise | The target enterprise (its own enterprise environment in Custody) |
| 2. The developer owns an enterprise and creates treasury units for target customers to use | The developer has a Custody enterprise identity; the target customer does not need one | The developer's enterprise authorizes its own app, then creates treasury units for the target customer directly | The developer's enterprise (DEDICATED enterprises use an independent TEE) |
| 3. The developer owns an enterprise and creates enterprises on behalf of target customers | The developer has a Custody enterprise identity; the customer enterprise is created by the platform on its behalf | The host enterprise (the developer's own enterprise) completes authorization first, then calls `registerMerchant` to create the customer enterprise, vault, and project on its behalf | The host enterprise's authorization determines the sharing scope (see below) |

**Vault Runtime Environment (TEE) Notes**

- Enterprises created **directly through the Custody platform** are **DEDICATED enterprises** and have an independent TEE environment.
- Enterprises created **through third-party platform APIs** (`merchant/register`) are all of the **SHARED shared TEE type**, with two sharing modes:
  - **Public security domain**: when no independent DEDICATED enterprise provides a TEE environment, the enterprise shares the platform's public TEE security environment.
  - **Private security domain**: when the business service provider (developer) has registered a DEDICATED enterprise in Custody, the enterprises it creates on behalf of merchants share that independent TEE (private security domain).
- In mode 3, the environment of hosted enterprises is determined automatically by the host enterprise authorization — no environment parameters are needed.
- Corresponding SDK methods: authorization `$sdk->getAuthorizationUrl(...)`; mode 3 enterprise creation on behalf `$sdk->registerMerchant($request, $authorizationId)`.

---

## Table of Contents

- [Introduction](#introduction)
- [Access Modes & Vault Environment](#access-modes--vault-environment)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick Start](#quick-start)
- [Configuration](#configuration)
  - [Config Parameters](#config-parameters)
  - [Custom HTTP Transport](#custom-http-transport)
- [Authentication & Signatures](#authentication--signatures)
  - [Two Types of Signatures](#two-types-of-signatures)
  - [sortedBusinessJSON Rules](#sortedbusinessjson-rules)
  - [PHP Empty Arrays and Empty Objects](#php-empty-arrays-and-empty-objects)
  - [SDK Identifying Request Headers](#sdk-identifying-request-headers)
- [API Reference](#api-reference)
  - [OAuth Authorization](#oauth-authorization)
  - [Treasury Unit](#treasury-unit)
  - [Address Management](#address-management)
  - [Merchant / User / Board](#merchant--user--board)
  - [Coins / Fund Control / Whitelist](#coins--fund-control--whitelist)
  - [Payout / Pooling](#payout--pooling)
  - [Approval Tasks](#approval-tasks)
  - [Transaction Records](#transaction-records)
- [Callback Verification](#callback-verification)
- [Error Handling](#error-handling)
- [Environment URLs](#environment-urls)
- [Related Links](#related-links)
- [License](#license)

---

## Requirements

- PHP >= 8.1
- PHP extensions: `ext-curl`, `ext-json` (already declared in `composer.json`)

`composer.json` dependency declarations:

```json
{
    "require": {
        "php": "^8.1",
        "ext-curl": "*",
        "ext-json": "*"
    }
}
```

---

## Installation

```bash
composer require cregis-cdk/openplatform-php
```

For local development or before publishing, you can configure a path repository in your project's `composer.json`:

```json
{
    "repositories": [
        { "type": "path", "url": "../openplatform-php" }
    ],
    "require": {
        "cregis-cdk/openplatform-php": "*"
    }
}
```

---

## Quick Start

Complete flow: create config → get authorization URL → query unit accounts → query addresses → initiate payout → submit approval task.

```php
<?php

declare(strict_types=1);

use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisCdkClient;

$sdk = new CregisCdkClient(new Config(
    baseUrl: 'https://custody-sit.cregis.ae/openplatform', // SIT environment
    appId: 'your-app-id-uuid',
    appSecret: 'your-app-secret',
));

// 1. Get the authorization URL and hand it to the frontend to open the authorization page.
//    The current gateway serializes permissions as JSON, while the authorization page splits it on commas;
//    passing a non-empty array causes authorization page initialization to fail, so the example omits permissions.
$auth = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
]);

$authorizeUrl = $auth['authorizeUrl'];
// After successful authorization, the authorization page returns authorizationId (or the authorizedId returned when first registering an enterprise); save it on the backend.

// 2. Subsequent business APIs all use authorizationId
$authorizationId = 'authorizationId-returned-by-authorization-page';

// 3. Query the treasury unit account list and find the PAYIN account
$unitId = 80;
$accounts = $sdk->listUnitAccount($authorizationId, $unitId);

$payin = null;
foreach ($accounts ?? [] as $account) {
    if (($account['type'] ?? null) === 'PAYIN') {
        $payin = $account;
        break;
    }
}
if ($payin === null) {
    throw new RuntimeException('PAYIN account not found');
}

// 4. Query addresses by account
$addresses = $sdk->getUnitAddressByAccount($authorizationId, (int) $payin['id'], [
    'unitId' => $unitId,
    'accountType' => 'PAYIN',
    'coinId' => $payin['coinId'],
    'network' => $payin['network'],
]);
$fromAddress = $addresses['records'][0]['address'];

// 5. Initiate a payout (returns an approval task; submit after signing)
$task = $sdk->createPayout($authorizationId, [
    'unitId' => $unitId,
    'fromAccountId' => (int) $payin['id'],
    'fromAddress' => $fromAddress,
    'orderId' => 'ORD-2026-0001',
    'payTo' => [
        ['to' => '0x0000000000000000000000000000000000000000', 'amount' => 100],
    ],
    'coinId' => $payin['coinId'],
    'network' => $payin['network'],
    'merchantType' => 'NON_FINANCIAL_CORPORATE',
]);
if ($task === null) {
    throw new RuntimeException('createPayout returned no task');
}

$sdk->submitTask($authorizationId, $task['taskId'], ['confirmed' => true]);
```

All return values are associative arrays produced by `json_decode(..., true)` (fields aligned with the Node SDK). When the response has no `data` field, the full response body is returned; when `data` is `null`, `null` is returned; `submitTask` has no return value.

---

## Configuration

```php
use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisCdkClient;

$config = new Config(
    baseUrl: 'https://custody-sit.cregis.ae/openplatform',
    appId: 'your-app-id-uuid',
    appSecret: 'your-app-secret',
    timeout: 30,
    debug: false,
    callbackTimestampToleranceMs: 300000,
);

$sdk = new CregisCdkClient($config);
```

### Config Parameters

| Parameter | Type | Required | Default | Description |
|------|------|------|------|------|
| `baseUrl` | `string` | Yes | — | Gateway URL, e.g. `https://custody-sit.cregis.ae/openplatform` |
| `appId` | `string` | Yes | — | App ID (UUID) |
| `appSecret` | `string` | Yes | — | App secret |
| `timeout` | `int\|float` | No | `30` | HTTP request timeout, in **seconds** (`0` / negative values fall back to `30`) |
| `debug` | `bool` | No | `false` | When `true`, outputs request / callback debug info via `error_log` |
| `callbackTimestampToleranceMs` | `int` | No | `300000` | Allowed time deviation for callback `X-Timestamp`, in **milliseconds** (5 minutes by default); set to `0` to disable timestamp window validation |
| `transport` | `?HttpTransport` | No | `null` | Custom HTTP transport implementation (for testing); can also be passed as the second argument to the `CregisCdkClient` constructor |

`Config` validates immediately upon construction; invalid configuration throws `SDKException`:

| Condition | `errorCode` |
|------|-------------|
| `baseUrl` is empty | `CONFIG_MISSING_BASE_URL` |
| `appId` is empty | `CONFIG_MISSING_APP_ID` |
| `appId` is not a valid UUID | `CONFIG_INVALID_APP_ID` |
| `appSecret` is empty | `CONFIG_MISSING_APP_SECRET` |

`$sdk->getConfig()` returns `baseUrl` / `appId` / `timeout` / `debug`, and does not include `appSecret`.

Compatibility aliases: `CregisClient` / `CregisSDK` extend `CregisCdkClient` (legacy names, marked `@deprecated`); `SdkConfig` extends `Config`.

### Custom HTTP Transport

By default `CurlTransport` is used. For testing or a custom network layer, implement `HttpTransport` and inject it into `CregisCdkClient` or `Config`:

```php
use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisCdkClient;
use CregisCdk\OpenPlatform\HttpRequest;
use CregisCdk\OpenPlatform\HttpResponse;
use CregisCdk\OpenPlatform\HttpTransport;

final class FakeTransport implements HttpTransport
{
    public function send(HttpRequest $request): HttpResponse
    {
        return new HttpResponse(
            200,
            json_encode(['code' => 0, 'message' => 'ok', 'data' => ['id' => 1]]),
        );
    }
}

// Inject into CregisCdkClient (highest priority)
$sdk = new CregisCdkClient(
    new Config(
        baseUrl: 'http://localhost:1000',
        appId: '00000000-0000-4000-8000-000000000000',
        appSecret: 'test-app-secret',
    ),
    new FakeTransport()
);

// Or inject via Config's transport parameter
$sdk = new CregisCdkClient(new Config(
    baseUrl: 'http://localhost:1000',
    appId: '00000000-0000-4000-8000-000000000000',
    appSecret: 'test-app-secret',
    transport: new FakeTransport(),
));
```

`HttpRequest` provides `method`, `url`, `headers`, `body` (JSON string), `timeout` (seconds); `HttpResponse` accepts `statusCode`, `body`, `headers` (optional), and provides `header($name)` for case-insensitive response header lookup.

---

## Authentication & Signatures

### Two Types of Signatures

The SDK calculates these automatically; no manual handling is required:

| Scenario | Signature String | APIs Used |
|------|--------|----------|
| Basic | `md5(appSecret + appId + timestamp + nonce + md5(sortedBusinessJSON))` | `getAuthorizationUrl`, `registerMerchant` (when `authorizationId` is not passed) |
| Resource | `md5(appSecret + appId + authorizationId + timestamp + nonce + md5(sortedBusinessJSON))` | Other business APIs, `registerMerchant` when `authorizationId` is passed |

- `timestamp`: Unix **seconds**.
- `nonce`: 32 random alphanumeric characters (`A-Za-z0-9`) generated per request.
- The request body is always `{"basic": {...}, "business": {...}}`. `basic` contains `appId`, `timestamp`, `nonce`, `signature`; the Resource signature additionally includes `authorizationId`.

### sortedBusinessJSON Rules

`business` is recursively sorted before computing the MD5:

- Object keys are sorted in lexicographical order (consistent with the UTF-16 code unit order of JS `.sort()`);
- Arrays preserve element order, but objects inside arrays are also recursively sorted;
- `null` properties of objects are dropped; `null` array elements and a root-level `null` / empty `business` serialize to `{}`;
- JSON output aligns with JS `JSON.stringify`: does not escape `/`, Chinese, emoji, U+2028 / U+2029; adds no extra spaces; empty array is `[]`, empty object is `{}`.

The key order of objects inside arrays does not affect the signature; the element order of arrays does affect the signature.

### PHP Empty Arrays and Empty Objects

PHP cannot distinguish an empty array `[]` from an empty object `{}`; the SDK convention is:

- A root-level `business` is always treated as a JSON object; an empty `business` is sent and signed as `{}`;
- Nested empty PHP arrays are treated as JSON arrays `[]`;
- To represent a nested empty JSON object, pass `new stdClass()` (or a decoded `stdClass`).

### SDK Identifying Request Headers

Every request carries identifying headers in the same format as the Node SDK:

```text
Content-Type: application/json
Accept: application/json
User-Agent: cregis-cdk/openplatform-php/0.2.0 (php)
X-SDK-Name: cregis-cdk/openplatform-php
X-SDK-Version: 0.2.0
X-SDK-Language: php
```

---

## API Reference

All APIs use `POST`, with paths relative to `baseUrl`; `$authorizationId` usually comes from the `authorizationId` returned by the authorization page.

- Return values: the gateway responds with `{code, message, data, traceId}`. When `code` is `0` or `200`, `data` is returned (as an associative array from `json_decode(..., true)`); when the response has no `data` field, the full response body is returned; when `data` is `null`, `null` is returned (method signature is `?array`).
- Request arrays are forwarded as-is without removing `null` fields; signature calculation drops `null` properties in objects per JS semantics, so callers are advised to omit unused fields. `$options` is filtered before sending for: `listTreasuryUnits`, `listTransferOutOrders`, `listTransferInOrders`, `listActivities`, `listFundRecords`, `listUnitFundRecords` (filtered by JS truthiness, `pageIndex` keeps `0`); `listTasks`, `getTaskDetail` only omit `null`.
- `PaginatedResponse` fields: `records`, `total`, `current`, `size`; some APIs also include `pages`, `orders`.
- `QueryCondition`: `key`, `value`, `oper` (`=` / `!=` / `>` / `<` / `like`), `join` (`and` / `or`).

### OAuth Authorization

> The authorization page language is carried by the returned `authorizeUrl`: the gateway writes a `language` parameter based on the request language (`Accept-Language`, `zh` / `en`), and the authorization page follows it automatically — no extra parameter is needed.

| Method | Signature | Path | Description |
|------|------|------|------|
| `getAuthorizationUrl(array $params): ?array` | Basic | `/api/thirdparty/oauth/authorizeUrl` | Get the authorization URL |

#### `getAuthorizationUrl(array $params): ?array`

```php
$result = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
    // 'permissions' => ['read'], // Recommended to omit; see the note below
    // 'redirectUri' => '...',    // Deprecated, will not be sent
]);
```

| Parameter | Type | Required | Description |
|------|------|------|------|
| `permissions` | `string[]` | No | List of requested permissions. The current gateway writes it into the URL with `JSON.stringify`, but the authorization page splits it on commas; a non-empty array causes authorization page initialization to fail, so it is recommended to omit |
| `state` | `string` | No | CSRF protection state value |
| `callback` | `string` | No | Callback notification URL after successful authorization |
| `token` | `string` | No | Developer-defined token, returned as-is in the callback |
| `redirectUri` | `string` | No | Deprecated; ignored by the SDK and not sent |

Returns: `authorizeUrl`, `expiresIn` (seconds).

> `POST /api/thirdparty/oauth/verify` is not a developer API, so the SDK provides no corresponding method. The authorization page / Web SDK returns `authorizationId`, which the backend stores and uses as the `authorizationId` for subsequent APIs.

### Treasury Unit

| Method | Signature | Path | Description |
|------|------|------|------|
| `createTreasuryUnit(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create` | Create a treasury unit |
| `createCustomUnit(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create-custom` | Create a custom treasury unit |
| `listTreasuryUnits(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/list` | List treasury units |
| `listUnitAccount(string $authorizationId, int $unitId): ?array` | Resource | `/api/thirdparty/treasury/list-unit-account/{unitId}` | List unit accounts |
| `pooling(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/pooling` | Initiate pooling |

#### `createTreasuryUnit(string $authorizationId, array $request): ?array`

Request fields (`*` marks business-required fields):

| Field | Type | Description |
|------|------|------|
| `unitName`* | `string` | Unit name |
| `businessScope`* | `string` | `DEDICATED_ACCOUNT` / `OMNIBUS_ACCOUNT` / `OPEN_API_PROXY` |
| `topology`* | `string` | `ORBIT` / `SINGLE_GENERAL` / `QUAD_SMART_ISOLATION` |
| `coinIds`* | `CoinInfo[]` | `{coinId: string, network: string}` |
| `primaryManager`* | `FundControl[]` | `{coinId, fundControlRules: [{guardians, threshold, perTransferLimit, dailyTransferLimit}]}` |
| `payoutManager`* | `FundControl[]` | Same as above |
| `businessPurpose` | `string` | Business purpose |
| `autoSignUrl` | `string` | Auto sign-in URL |
| `primaryWhiteList` | `WhiteListCreateRequest[]` | `{network, address, alias?}` |
| `primaryAnycallRules` / `payinAnycallRules` / `payoutAnycallRules` | `AnyCallRule[]` | `{guardians, threshold, allowedCommands}` |
| `thirdPartyEcode` | `string` | Third-party platform ecode |
| `remark` | `string` | Remark |

Returns `TreasuryUnit`: `id` (i.e. `unitId`), `ecode`, `projectId`, `name`, `topology`, `coinIds`, `accounts`, `status`, `creationType`, `developerId`, `remark`, `createTime`, `updateTime`, etc.

#### `createCustomUnit(string $authorizationId, array $request): ?array`

Request fields: `unitName*`, `coinIds*`, `fundControls*` (`FundControl[][]`), optional `topology`, `businessScope`, `isSmart`, `businessPurpose`, `customUnitDTOs` (`{accountName, accountType}`), `whitelistRules` (`{accounts, addresses}`), `thirdPartyEcode`, `remark`. Returns `TreasuryUnit`.

#### `listTreasuryUnits(string $authorizationId, array $options = []): ?array`

`$options` supports `pageSize`, `pageNum`, `sortFields`. Returns `TreasuryUnit[]` (no pagination wrapper).

#### `listUnitAccount(string $authorizationId, int $unitId): ?array`

Returns `UnitAccount[]`: `id`, `ecode`, `vaultCode`, `treasuryUnitId`, `accountName`, `coinId`, `network`, `type`, `accountType`, `balance`, `freezeBalance`, `holdBalance`, `status`, `isSmart`, `createTime`, `updateTime`, etc.

#### `pooling(string $authorizationId, array $request): ?array`

Request fields: `unitId*`, `fromAccountId*`, `address*`, `amount*`, `coinId*`, `network*`, optional `lang`, `note`, `includes`, `excludes`. Returns `ProjectUnitTransferOutOrder` (`orderId`, `orderState`, `taskId`, `totalAmount`, etc.).

Pooling only allows platform-created acquiring accounts as the source; otherwise custody returns `120042 ONLY_ACQUIRING_ACCOUNT_ALLOWED`.

### Address Management

| Method | Signature | Path | Description |
|------|------|------|------|
| `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array` | Resource | `/api/thirdparty/treasury/address-by-account/{cusAccountId}` | Query addresses by account |
| `getTreasuryUnitAddress(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/address` | Legacy API; see the note below |
| `createUnitAddress(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create-unit-address/{unitId}/{accountType}/{network}/{coinId}/{number}` | Create addresses by account type |
| `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array` | Resource | `/api/thirdparty/treasury/create-unit-address-by-account/{cusAccountId}/{number}` | Create addresses by account |

#### `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array`

Query addresses by account ID. Request fields: `unitId`, `accountType` (`AccountType`), `pageNum`, `pageSize`, `coinId`, `network`. Returns `PaginatedResponse<ProjectUnitAccountAddress>`: `records[]` contains `id`, `address`, `cusAccountId`, `treasuryUnitId`, `coinId`, `network`, `status`, `available`, `holdAmount`, `holdFrozen`, `balance` (if returned), `createTime`, `updateTime`, etc.

> Different custody versions may differ in support for `coinId` / `network`, `balanceGt`, and other fields; the PHP SDK forwards the request array as-is and does not restrict extra fields.

#### `getTreasuryUnitAddress(string $authorizationId, array $request): ?array`

Query addresses via the legacy API (`unitId`, `accountType`, `pageSize`, `pageNum`, `coinId`, `network`). Returns the same `PaginatedResponse<ProjectUnitAccountAddress>`.

> For new integrations, prefer `getUnitAddressByAccount`; the legacy upstream API may already be decommissioned, and this method is retained only for consistency with the Node SDK.

#### `createUnitAddress(string $authorizationId, array $request): ?array`

Request fields: `unitId*` (int), `accountType*` (string), `network*` (string), `coinId*` (string), `number*` (int, number to generate). These 5 fields are concatenated into the path in this order and encoded per JS `encodeURIComponent` rules. Returns `AccountAddressVO[]`: `id`, `address`, `cusAccountId`, `coinId`, `network`, `status`, `balance`, etc.

#### `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array`

Create addresses by account ID. Returns `AccountAddressVO[]` (returns `null` when upstream `data:null`).

### Merchant / User / Board

| Method | Signature | Path | Description |
|------|------|------|------|
| `registerMerchant(array $request, ?string $authorizationId = null): ?array` | Basic / Resource | `/api/thirdparty/merchant/register` | Register an enterprise (Resource optional) |
| `addUser(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/user/add` | Add an enterprise user |
| `initBoard(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/board/init` | Initialize a Board |
| `updateBoard(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/board/update` | Update a Board (returns an approval task) |

#### `registerMerchant(array $request, ?string $authorizationId = null): ?array`

| Field | Type | Required | Description |
|------|------|------|------|
| `legalName` | `string` | Yes | Enterprise legal name (`appId` is injected by the gateway from `basic.appId`, no need to pass it) |
| `alias` | `string` | No | Third-party-side enterprise identifier |
| `email` | `string` | No | Enterprise contact email |
| `dbaName` | `string` | No | Doing-business-as name |
| `jurisdiction` | `string` | No | ISO3166-1 jurisdiction |
| `registrationNumber` | `string` | No | Registration number |
| `dateOfIncorporation` | `string` | No | Date of incorporation |
| `taxId` | `string` | No | Tax ID |
| `entityType` | `string` | No | Entity type |
| `networks` | `string[]` | No | Networks for initializing the vault |
| `owner` | `{email, password, publicKey?}` | No | Inline creation of the enterprise owner |

- When `authorizationId` is not passed (or is `null` / an empty string): Basic signature is used.
- When a non-empty `authorizationId` is passed: Resource signature is used and carried in `basic.authorizationId`; the gateway validates the authorization record and determines the ownership accordingly. Typical scenario: to host a customer enterprise's vault in a DEDICATED enterprise TEE environment that the enterprise already has enabled, simply pass the `authorizationId` corresponding to that enterprise.

Returns `MerchantRegisterResult`: `ecode`, `vaultCode`, `authorizedId` (returned on first registration, can be used as a subsequent `authorizationId`), `resourceAccessKey`, `alreadyExists`, `merchant` (enterprise details).

#### `addUser(string $authorizationId, array $request): ?array`

Request fields: `email*`, `password*`, optional `publicKey`, `ecode`, `role` (`MERCHANT_STAFF` / `MERCHANT_OWNER` / `MERCHANT_ADMIN` / `MERCHANT_FUND_OPERATOR` / `MERCHANT_ANYCALL_OPERATOR`). Returns `ConsoleUser`: `id`, `username`, `email`, `pk`, `state`, `ecode`, `apiFlag`, `createTime`, `updateTime`, etc.

#### `initBoard(string $authorizationId, array $request): ?array`

Request fields: `guardians*` (`string[]`), `threshold*` (int), optional `lang`, `note`. Returns `MerchantBoard`: `id`, `ecode`, `projectId`, `userInfos[]` (`{userId, userName, userEmail, publicKey}`), `threshold`, `status`, `creatorUserId`, `createTime`, `updateTime`.

#### `updateBoard(string $authorizationId, array $request): ?array`

All request fields are optional: `guardians`, `threshold`, `businessId`, `lang`, `note`, `validUntilTime` (signature validity, in **minutes**; custody defaults to 1440). Returns `WCCIPCmdAuditTask` (`taskId`, `state`, `signContent`, `signers`, `threshold`, etc.).

### Coins / Fund Control / Whitelist

| Method | Signature | Path | Description |
|------|------|------|------|
| `addCoins(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/add-coins` | Add coins (returns an array of approval tasks) |
| `updateFundControl(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/fund-control-update` | Update fund control (returns an approval task) |
| `updateWhitelist(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/whitelist-update` | Update whitelist (returns an approval task) |

#### `addCoins(string $authorizationId, array $request): ?array`

Request fields: `treasuryUnitId*`, `coinIds*` (`CoinInfo[]`), optional `accountFundControls` (`AccountFundControl[]`: `{accountId, fundControls}`), `note`. Returns `WCCIPCmdAuditTask[]`.

#### `updateFundControl(string $authorizationId, array $request): ?array`

Request fields: `cusAccountId*`, `treasuryUnitId*`, `fundControls*` (`FundControl[]`), optional `businessId`, `note`. Returns `WCCIPCmdAuditTask` (`taskOperation: FUND_FLOW`).

#### `updateWhitelist(string $authorizationId, array $request): ?array`

Request fields: `treasuryUnitId*`, `cusAccountId*`, optional `addItems` / `removeItems` (`WhiteListCreateRequest[]`: `{network, address, alias?}`), `allowListEnabled`, `businessId`, `lang`, `note`. Returns `WCCIPCmdAuditTask` (`taskOperation: SET_WHITE_LIST`).

### Payout / Pooling

| Method | Signature | Path | Description |
|------|------|------|------|
| `createPayout(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/payout` | Create a payout (returns an approval task) |
| `listTransferOutOrders(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/transfer-out-orders` | List transfer-out orders |
| `listTransferInOrders(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/transfer-in-orders` | List transfer-in orders |

(The pooling API `pooling` is covered in [Treasury Unit](#treasury-unit).)

#### `createPayout(string $authorizationId, array $request): ?array`

| Field | Type | Description |
|------|------|------|
| `payTo`* | `PayTo[]` | `{to, amount, kyaRiskScore?, ruleNames?}` |
| `fromAccountId`* | `int` | Payout account ID |
| `unitId`* | `int` | Treasury unit ID |
| `coinId`* | `string` | Coin |
| `network`* | `string` | Network |
| `fromAddress`* | `string` | Payout source address |
| `orderId`* | `string` | Business order ID (idempotency and reconciliation) |
| `merchantType`* | `string` | `NON_FINANCIAL_CORPORATE` / `REGULATED_VASP` / `INTERNAL_SYSTEM` |
| `operation` | `string` | `withdraw` / `allocate` / `payout` |
| `toCusAccountId` | `int` | Internal transfer target account |
| `username` / `userId` | `string` | Third-party user identifier |
| `note` / `lang` / `initiator` | `string` | Remark / language / initiator |
| `travelRule` | `{referenceId?, payload?}` | Travel Rule info; for `payload` fields see Node SDK `TravelRulePayload` |

Returns `WCCIPCmdAuditTask`.

#### `listTransferOutOrders(string $authorizationId, array $options = []): ?array`

`$options` is a paginated query: `pageIndex`, `pageSize`, `sortFields`, `queryList` (`QueryCondition[]`). Returns `PaginatedResponse<ProjectUnitTransferOutOrder>`: `records[]` contains `orderId`, `orderState`, `payToList`, `txId`, `totalAmount`, `taskId`, `createTime`, `updateTime`, etc.

#### `listTransferInOrders(string $authorizationId, array $options = []): ?array`

`$options` is the same as above. Returns `PaginatedResponse<ProjectUnitTransferInOrder>`: `orderId`, `orderState`, `cpAddress`, `amount`, `txId`, `coinId`, `network`, etc.

### Approval Tasks

| Method | Signature | Path | Description |
|------|------|------|------|
| `submitTask(string $authorizationId, string $taskId, array $request): void` | Resource | `/api/thirdparty/treasury/submit-task/{taskId}` | Submit approval (no return value) |
| `listTasks(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/tasks` | List approval tasks |
| `getTaskDetail(string $authorizationId, array $query): ?array` | Resource | `/api/thirdparty/task/detail` | Get task details (no pagination wrapper) |

#### `submitTask(string $authorizationId, string $taskId, array $request): void`

Request fields: `confirmed*` (bool), `signatures` (`array<string, string[]>`, e.g. `['guardian-pubkey' => ['sig1']]`). No return value.

#### `listTasks(string $authorizationId, array $options = []): ?array`

`$options` optional fields: `pageNum`, `pageSize`, `businessId`, `taskType` (`orders` / `issues`), `taskId`, `state` (e.g. `AUDITING`). Returns `PaginatedResponse<WCCIPCmdAuditTask>`.

#### `getTaskDetail(string $authorizationId, array $query): ?array`

Request fields: `businessId*`, `taskType*` (`orders` / `issues`). Returns `WCCIPCmdAuditTask[]`, **with no pagination wrapper**.

### Transaction Records

The following methods all accept the paginated query `$options` (`pageIndex`, `pageSize`, `sortFields`, `queryList`):

| Method | Signature | Path | Returns |
|------|------|------|------|
| `listActivities(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/activities` | `PaginatedResponse<ProjectUnitActivity>`: `direction`, `status`, `travelRuleStatus`, `kytStatus`, `amount`, `orderId`, etc. |
| `listFundRecords(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/fund-records` | `PaginatedResponse<ProjectUnitFundRecord>`: `txType`, `direction`, `fromAddr`, `toAddr`, `amount`, `preBalance`, `postBalance`, `fee`, etc. |
| `listUnitFundRecords(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/unit-fund-records` | `PaginatedResponse<ProjectUnitLedgerFundRecord>`: `txType`, `ledgerId`, `amount`, `preBalance`, `postBalance`, `fee`, etc. |

---

## Callback Verification

Callback metadata is in HTTP headers, and business data is in the request body. The SDK provides `onCallback()` to perform all verification before executing business logic:

```php
<?php

use CregisCdk\OpenPlatform\SDKErrorCode;
use CregisCdk\OpenPlatform\SDKException;

$headers = [
    'X-App-Id' => $_SERVER['HTTP_X_APP_ID'] ?? '',
    'X-Timestamp' => $_SERVER['HTTP_X_TIMESTAMP'] ?? '',
    'X-Signature' => $_SERVER['HTTP_X_SIGNATURE'] ?? '',
];
if (isset($_SERVER['HTTP_X_EVENT'])) {
    $headers['X-Event'] = $_SERVER['HTTP_X_EVENT'];
}

$rawBody = file_get_contents('php://input') ?: '{}';
$body = json_decode($rawBody, true) ?? [];

try {
    $sdk->onCallback(
        ['headers' => $headers, 'body' => $body],
        function (array $payload, ?string $event): void {
            // Signature verified; handle business logic
        }
    );
} catch (SDKException $e) {
    http_response_code(400);
    // $e->getErrorCode() === SDKErrorCode::SIGNATURE_INVALID
}
```

`onCallback` verification order (consistent with the Node SDK):

1. `X-Signature` / `X-Timestamp` / `X-App-Id` must all be present;
2. `X-App-Id` must equal the configured `appId`;
3. `X-Timestamp` (Unix **milliseconds**) must fall within the `callbackTimestampToleranceMs` window (5 minutes by default; set to `0` to disable);
4. Verify the signature using HMAC-SHA256;
5. On success, invoke the callback with arguments `($payload, $event)`; `$event` is `null` when `X-Event` is not passed.

Notes:

- `headers` keys are case-insensitive; for array-form headers the first value is used.
- `X-Signature` may carry a `sha256=` prefix, which the SDK strips automatically.
- Callback data uses its own sorting rules (keeps `null` properties, and `null` array elements stay `null`), unlike the request signature's "drop null" behavior.
- The signature is computed from the parsed request body; **do not** modify `body` before calling (no type conversion, field filtering, or null stripping).
- `body` supports `array|object`. If the payload contains an empty JSON object and is parsed with `json_decode($rawBody, true)`, the empty object becomes an empty array; in that case use `json_decode($rawBody, false)` (`stdClass`) to preserve the structure; the callback parameter accepts `array|object`.

Signature algorithm:

```text
Without event: HMAC-SHA256(appSecret, appId + "." + timestamp + "." + md5(sortedJSON(data)))
With event: HMAC-SHA256(appSecret, appId + "." + event + "." + timestamp + "." + md5(sortedJSON(data)))
```

### Direct Use of CallbackService

```php
use CregisCdk\OpenPlatform\CallbackService;

$service = new CallbackService();

$isValid = $service->verifySignature([
    'appSecret' => $appSecret,
    'appId' => $appId,
    'event' => $event,             // Optional
    'timestamp' => $timestamp,     // Millisecond string
    'signature' => $signature,     // Without the sha256= prefix
    'data' => $body,               // Optional
]);
```

`$service->buildSignature($appSecret, $appId, $timestamp, $event, $data)` can generate a signature (for testing).

`onCallback` additionally handles `appId` binding and timestamp-window replay protection; using `onCallback` directly is recommended in production.

---

## Error Handling

All SDK errors, HTTP errors, and API business errors uniformly throw `CregisCdk\OpenPlatform\SDKException` (extends `RuntimeException`).

```php
use CregisCdk\OpenPlatform\SDKException;

try {
    $sdk->listUnitAccount($authorizationId, 80);
} catch (SDKException $e) {
    $e->getErrorCode();        // SDK category, e.g. CUSTODY_STATE_ERROR; $e->errorCode / $e->code have the same value
    $e->getApiCode();          // Raw business code (int), e.g. 400030; $e->apiCode has the same value
    $e->getTraceId();          // Gateway traceId; $e->traceId has the same value
    $e->getHttpStatus();       // HTTP status code; 0 for network errors ($e->getHttpStatusCode() is an alias)
    $e->getApiConstant();      // Custody constant, e.g. BOARD_NOT_EXIST ($e->getConstant() is an alias)
    $e->getApiMeaning();       // Custody English meaning
    $e->getCategory();         // VALIDATION / AUTH / STATE / CAPACITY / INFRA
    $e->isCustodyError();      // Whether it is a registered custody business code
    $e->isRetryable();         // Whether it is suitable for direct retry
    $e->isCustodyErrorRetryable();
    $e->getCustodyErrorInfo(); // Registration info (constant / meaning / meaningZh / category / retryable) or null
    $e->getDetails();          // ['traceId' => ..., 'apiCode' => ...]
    $e->toArray();             // Structured array; $e->jsonSerialize() has the same value
    $e->toJson();              // JSON string
}
```

> PHP's `Exception::getCode()` is `final` and returns `int`, so it cannot be overridden to return a string category; use `getErrorCode()` / `$e->errorCode` / `$e->code` to read the SDK category. When constructing `SDKException` directly with an int `errorCode`, `getCode()` returns that numeric value; for a string category it returns `0`.

Helpers:

- `SDKException::isRetryableError($e)`: static check for whether it is retryable.
- `CustodyErrors::isCustodyError($e)`: static check for whether it is a custody business error.
- `CustodyErrors::info($code)` / `CustodyErrors::getInfo($code)`: look up custody business code metadata.
- `CustodyErrors::constantName($code)`: get the constant name of a business code.
- `CustodyErrors::codes()`: all 35 registered custody business codes.
- `SDKErrorCode::messages()` / `SDKErrorCode::messageFor($code)`: default descriptions for SDK categories.

### Business Code → SDK Category

| Source | Raw Business Code | `getErrorCode()` | Retryable |
|------|------------|------------------|--------|
| Gateway | `40001` | `VALIDATION_MISSING_REQUIRED` | No |
| Gateway | `40002` | `VALIDATION_INVALID_FORMAT` | No |
| Gateway | `40101`–`40107`, `40301` | `API_UNAUTHORIZED` / `API_FORBIDDEN` | No |
| Gateway | `40401` | `API_NOT_FOUND` | No |
| Gateway | `40901` / `40902` | `API_CONFLICT` | No |
| Gateway | `42901` | `API_RATE_LIMITED` | Yes |
| Gateway | `500` / `50001` / `50301` | `API_SERVER_ERROR` | Yes |
| Custody | `400103` | `CUSTODY_RESOURCE_NOT_EXISTS` | No |
| Custody | `300004` / `400440` | `CUSTODY_INSUFFICIENT_FUNDS` | No |
| Custody | Category `VALIDATION` | `CUSTODY_VALIDATION_ERROR` | Usually no |
| Custody | Category `STATE` | `CUSTODY_STATE_ERROR` | No |
| Custody | Category `INFRA`, etc. | `CUSTODY_BUSINESS_ERROR` | See specific code |
| Other `4xxxx` | Unregistered | `API_ERROR`, message includes `[code]` | No |

HTTP layer:

- When the response body is `{code, message, data, traceId}` and `code` is `0` or `200`, `data` is returned; otherwise the mapped `SDKException` is thrown.
- When the status is non-2xx and the response body contains `code`, map by business code; otherwise map by HTTP status (`502` → `Bad gateway`, `404` → `Not found`, etc.); HTTP >= 500 maps to `API_SERVER_ERROR`.
- When the status is 2xx but the response is not valid JSON or lacks `code`, `HTTP_REQUEST_FAILED` is thrown.
- cURL timeout throws `HTTP_TIMEOUT` (HTTP status 408); network failure throws `HTTP_NETWORK_ERROR` (HTTP status 0).

### Custody Business Code Master Table (35)

| `code` | Constant | Category | Retryable | Meaning / Trigger Condition |
|--------|------|------|--------|----------------|
| `120042` | `ONLY_ACQUIRING_ACCOUNT_ALLOWED` | VALIDATION | No | The pooling source account is not a platform-created acquiring account |
| `300004` | `ACCOUNT_BALANCE_NOT_ENOUGH` | CAPACITY | No | Insufficient balance in the payout account; no available address or estimated amount insufficient during pooling |
| `400001` | `TASK_NOT_FOUND` | STATE | No | `taskId` is empty, the task does not exist, or does not belong to the current key |
| `400005` | `INIT_BOARD_FAILED` | STATE | No | Invalid Board threshold or TrustVault `initBoard` failure |
| `400006` | `ACCOUNT_NOT_EXIST` | STATE | No | The account does not exist or does not belong to the current enterprise |
| `400008` | `BOARD_EXIST` | STATE | No | The enterprise already has an `AVAILABLE` / `PENDING` Board |
| `400011` | `OPERATION_NOT_SUPPORT` | VALIDATION | No | Unsupported operation (accountType / operation, etc.) |
| `400012` | `CREATE_ADDRESS_FAILED` | INFRA | Yes | TrustVault `getAddress` failure |
| `400013` | `UPDATE_ACCOUNT_FAILED` | INFRA | Yes | Fallback exception during payout or task submission |
| `400026` | `MERCHANT_ACCOUNT_NOT_EXIST` | STATE | No | During a whitelist change, the account does not belong to the current ecode / unit |
| `400027` | `WHITELIST_UPDATE_IN_PROGRESS` | STATE | No | The same account already has a `PENDING` whitelist change |
| `400030` | `BOARD_NOT_EXIST` | STATE | No | The enterprise has no `AVAILABLE` Board |
| `400036` | `CREATE_VAULT_FAILED` | INFRA | Yes | Failed to create a project or vault when registering an enterprise |
| `400042` | `ACCOUNT_UNIT_NOT_EXIST` | STATE | No | The unit does not exist, does not belong to the current enterprise, or was not created by the current developer |
| `400048` | `ACCOUNT_GROUP_NOT_ACTIVATED` | STATE | No | The payout account is not activated (`status = 0`) |
| `400056` | `CONTRACT_FACTORY_DEPLOY_FAILED` | INFRA | Yes | New network contract factory deployment failed |
| `400062` | `ACCOUNT_UNIT_NAME_EXIST` | STATE | No | The custom unit name already exists within the enterprise |
| `400067` | `PUBLIC_KEY_EXIST` | STATE | No | The public key is already in use, or the same email changed its public key |
| `400070` | `SIGNER_NOT_EXIST_OR_NOT_ENOUGH` | STATE | No | No available signers / guardians is empty |
| `400083` | `ACCOUNT_POOLING` | STATE | No | The account is currently pooling |
| `400099` | `PASSWORD_FORMAT_ERROR` | VALIDATION | No | Password is empty, too short, or lacks required character classes |
| `400101` | `INVALID_PAYOUT_AMOUNT` | VALIDATION | No | Payout aggregated amount <= 0 |
| `400102` | `ENERGY_PERIOD_NOT_START` | INFRA | Yes | TRON energy rental failure during pooling |
| `400103` | `THIRD_PARTY_RESOURCE_KEY_NOT_EXISTS` | AUTH | No | `resourceAccessKey` does not exist or is not `ACTIVE` |
| `400109` | `MERCHANT_NOT_EXIST` | STATE | No | Enterprise ecode is empty or the enterprise does not exist |
| `400112` | `INIT_TREASURY_UNIT_FAILED` | INFRA | Yes | TrustVault failed to initialize the unit |
| `400119` | `BOARD_UPDATE_IN_PROGRESS` | STATE | No | A Board change is already `PENDING` |
| `400120` | `FUNDFLOW_UPDATE_IN_PROGRESS` | STATE | No | The same vault account already has a `PENDING` fund flow change |
| `400127` | `MERCHANT_PROJECT_NOT_EXIST` | STATE | No | No project found for the enterprise / unit |
| `400214` | `PAY_TO_ADDRESS_EXCEED_LIMIT` | VALIDATION | No | Number of `payTo` addresses exceeds the limit, or one-to-many payments under Travel Rule |
| `400215` | `COIN_ACCOUNT_ALREADY_EXISTS` | STATE | No | Coin + network already exists |
| `400216` | `NETWORK_NOT_SUPPORT` | VALIDATION | No | New network is not within the project's supported networks |
| `400438` | `CREATE_MERCHANT_FAILED` | INFRA | Yes | Failed to persist the registered enterprise |
| `400440` | `ADDRESS_BALANCE_NOT_ENOUGH` | CAPACITY | No | Available balance of the payout source address is insufficient |
| `400441` | `ADDRESS_BALANCE_CHECK_FAILED` | INFRA | Yes | Failed to acquire the payout address lock / Redis unavailable |

Full English meanings and Chinese trigger conditions can be obtained via `CustodyErrors::info($code)` (including `constant`, `meaning`, `meaningZh`, `category`, `retryable`). `CustodyErrors::ROUTES` provides the mapping from gateway routes to possible business codes.

---

## Environment URLs

| Environment | `baseUrl` |
|------|-----------|
| Local | `http://127.0.0.1:1000` |
| SIT Sandbox | `https://custody-sit.cregis.ae/openplatform` |
| Keyfort Sandbox | `https://custody.cregis.ae/openplatform` |
| Keyfort Production | `https://keyfort.cregis.com/openplatform` |

---

## Related Links

| Resource | Link |
|------|------|
| Website | <https://cregis-cdk.github.io> |
| GitHub Org | <https://github.com/cregis-cdk> |
| PHP SDK | <https://github.com/cregis-cdk/openplatform-php> |
| Node.js SDK | <https://github.com/cregis-cdk/openplatform-node> |
| Java SDK | <https://github.com/cregis-cdk/openplatform-java> |
| Go SDK | <https://github.com/cregis-cdk/openplatform-go> |
| Python SDK | <https://github.com/cregis-cdk/openplatform-python> |
| Ruby SDK | <https://github.com/cregis-cdk/openplatform-ruby> |
| Rust SDK | <https://github.com/cregis-cdk/openplatform-rust> |
| Web SDK | <https://github.com/cregis-cdk/openplatform-webkit> |

Local offline tests (no PHPUnit or network required):

```bash
php tests/run.php
```

Code style check:

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

CI (`.github/workflows/ci.yml`) runs lint, `composer validate`, and offline tests on PHP 8.1 / 8.2 / 8.3 / 8.4.

---

## License

MIT, see [LICENSE](LICENSE).
