<p align="center"><a href="./README.en.md">English</a> | 简体中文</p>

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/cregis-cdk/.github/main/assets/logo-horizontal-white.svg">
    <img src="https://raw.githubusercontent.com/cregis-cdk/.github/main/assets/logo-horizontal.svg" width="320" alt="Cregis CDK">
  </picture>
</p>

<p align="center">
  <a href="https://cregis-cdk.github.io">官网</a> ·
  <a href="https://github.com/cregis-cdk">GitHub 组织</a> ·
  <a href="https://github.com/cregis-cdk/openplatform-php">PHP SDK</a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License: MIT">
  <img src="https://img.shields.io/badge/PHP-%3E%3D%208.1-777BB4.svg" alt="PHP >= 8.1">
  <img src="https://img.shields.io/badge/Composer-cregis--cdk%2Fopenplatform--php-885630.svg" alt="Composer: cregis-cdk/openplatform-php">
</p>

# Cregis OpenPlatform PHP SDK

**当前版本：0.2.0** · Composer 包：`cregis-cdk/openplatform-php` · 命名空间：`CregisCdk\OpenPlatform`

---

## 简介

Cregis 托管开放平台官方 PHP SDK，覆盖 **OAuth 授权、财务单元（Treasury Unit）、地址管理、币种 / 资金控制 / 白名单、出金 / 归集、审批任务、商户 / 用户 / Board、交易记录、回调验签**，共 26 个第三方业务接口。

**特性要点**

- PHP >= 8.1，运行时零第三方依赖（仅使用内置 cURL、JSON、hash）
- 自动签名：Basic（OAuth）与 Resource（其他业务接口），key 递归排序，与网关及 Node / Java SDK 校验口径一致
- 统一异常模型 `SDKException`：保留原始业务码 `apiCode`、`traceId`、HTTP 状态与 custody 错误映射
- 回调验签：HMAC-SHA256、时间窗防重放、`appId` 绑定
- 可注入自定义 `HttpTransport`，便于离线测试
- PSR-4 自动加载：`CregisCdk\OpenPlatform\` → `src/`

---

## 接入模式与金库环境

开放平台支持三种接入模式。**金库运行环境（TEE）随创建方式与授权主体确定**：

| 接入模式 | 身份关系 | 授权与调用 | 金库环境由谁决定 |
| --- | --- | --- | --- |
| 1. 目标企业授权开发者代操作 | 开发者无 Custody 企业身份，目标企业有 | 目标企业完成授权页授权，开发者用 `authorizationId` 代目标企业创建财务单元、发起出金等 | 目标企业（其在 Custody 的企业环境） |
| 2. 开发者自有企业，创建财务单元供目标客户使用 | 开发者有 Custody 企业身份，目标客户无需有 | 开发者企业授权自己的应用，再创建财务单元直接给目标客户使用 | 开发者企业（DEDICATED 企业使用独立 TEE） |
| 3. 开发者自有企业，代目标客户创建企业 | 开发者有 Custody 企业身份，客户企业由平台代建 | 宿主企业（开发者自己的企业）先完成授权，再调用 `registerMerchant` 代建客户企业、金库与项目 | 宿主企业授权决定共享范围（见下） |

**金库运行环境（TEE）说明**

- 通过 **Custody 平台直接创建**的企业是 **DEDICATED 企业**，拥有独立 TEE 环境。
- 通过**三方平台接口**（`merchant/register`）创建的企业都是 **SHARED 共享 TEE 类型**，分两种共享模式：
  - **公共安全域**：没有独立的 DEDICATED 企业提供 TEE 环境时，企业共享平台公共 TEE 安全环境。
  - **私有安全域**：业务服务商（开发者）在 Custody 注册了 DEDICATED 企业时，其为商户代建的企业共享该独立 TEE（私有安全域）。
- 模式 3 代建企业的环境归属由宿主企业授权自动确定，无需自行传入环境参数。
- 本 SDK 对应方法：授权 `$sdk->getAuthorizationUrl(...)`；模式 3 代建企业 `$sdk->registerMerchant($request, $authorizationId)`。

---

## 目录

- [简介](#简介)
- [接入模式与金库环境](#接入模式与金库环境)
- [环境要求](#环境要求)
- [安装](#安装)
- [快速开始](#快速开始)
- [配置](#配置)
  - [Config 参数](#config-参数)
  - [自定义 HTTP Transport](#自定义-http-transport)
- [认证与签名](#认证与签名)
  - [两类签名](#两类签名)
  - [sortedBusinessJSON 规则](#sortedbusinessjson-规则)
  - [PHP 空数组与空对象](#php-空数组与空对象)
  - [SDK 标识请求头](#sdk-标识请求头)
- [API Reference](#api-reference)
  - [OAuth 授权](#oauth-授权)
  - [财务单元 Treasury Unit](#财务单元-treasury-unit)
  - [地址管理](#地址管理)
  - [商户 / 用户 / Board](#商户--用户--board)
  - [币种 / 资金控制 / 白名单](#币种--资金控制--白名单)
  - [出金 / 归集](#出金--归集)
  - [审批任务](#审批任务)
  - [交易记录](#交易记录)
- [回调验签](#回调验签)
- [错误处理](#错误处理)
- [环境地址](#环境地址)
- [相关链接](#相关链接)
- [License](#license)

---

## 环境要求

- PHP >= 8.1
- PHP 扩展：`ext-curl`、`ext-json`（`composer.json` 已声明）

`composer.json` 依赖声明：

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

## 安装

```bash
composer require cregis-cdk/openplatform-php
```

本地开发或尚未发布时，可在项目的 `composer.json` 中配置 path repository：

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

## 快速开始

完整流程：创建配置 → 获取授权地址 → 查询单元账户 → 查询地址 → 发起出金 → 提交审批任务。

```php
<?php

declare(strict_types=1);

use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisCdkClient;

$sdk = new CregisCdkClient(new Config(
    baseUrl: 'https://custody-sit.cregis.ae/openplatform', // SIT 环境
    appId: 'your-app-id-uuid',
    appSecret: 'your-app-secret',
));

// 1. 获取授权地址，交给前端打开授权页
//    当前网关把 permissions 序列化为 JSON，授权页却按逗号拆分，
//    传入非空数组会导致授权页初始化失败，因此示例省略 permissions。
$auth = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
]);

$authorizeUrl = $auth['authorizeUrl'];
// 授权成功后，授权页会返回 authorizationId（或首次注册企业返回的 authorizedId），由后端保存。

// 2. 后续业务接口均使用 authorizationId
$authorizationId = 'authorizationId-returned-by-authorization-page';

// 3. 查询财务单元账户列表，找到 PAYIN 账户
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

// 4. 按账户查询地址
$addresses = $sdk->getUnitAddressByAccount($authorizationId, (int) $payin['id'], [
    'unitId' => $unitId,
    'accountType' => 'PAYIN',
    'coinId' => $payin['coinId'],
    'network' => $payin['network'],
]);
$fromAddress = $addresses['records'][0]['address'];

// 5. 发起出金（返回审批任务，签名后提交）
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

返回值均为 `json_decode(..., true)` 得到的关联数组（字段与 Node SDK 对齐）。响应无 `data` 字段时返回完整响应体，`data` 为 `null` 时返回 `null`；`submitTask` 无返回值。

---

## 配置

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

### Config 参数

| 参数 | 类型 | 必填 | 默认 | 说明 |
|------|------|------|------|------|
| `baseUrl` | `string` | 是 | — | 网关地址，如 `https://custody-sit.cregis.ae/openplatform` |
| `appId` | `string` | 是 | — | 应用 ID（UUID） |
| `appSecret` | `string` | 是 | — | 应用密钥 |
| `timeout` | `int\|float` | 否 | `30` | HTTP 请求超时，单位 **秒**（`0` / 负数回退为 `30`） |
| `debug` | `bool` | 否 | `false` | 为 `true` 时通过 `error_log` 输出请求 / 回调调试信息 |
| `callbackTimestampToleranceMs` | `int` | 否 | `300000` | 回调 `X-Timestamp` 允许的时间偏差，单位 **毫秒**（默认 5 分钟）；设为 `0` 关闭时间窗校验 |
| `transport` | `?HttpTransport` | 否 | `null` | 自定义 HTTP 传输实现（测试用），也可作为 `CregisCdkClient` 构造函数第二个参数传入 |

`Config` 构造时立即校验，非法配置抛出 `SDKException`：

| 情况 | `errorCode` |
|------|-------------|
| `baseUrl` 为空 | `CONFIG_MISSING_BASE_URL` |
| `appId` 为空 | `CONFIG_MISSING_APP_ID` |
| `appId` 不是合法 UUID | `CONFIG_INVALID_APP_ID` |
| `appSecret` 为空 | `CONFIG_MISSING_APP_SECRET` |

`$sdk->getConfig()` 返回 `baseUrl` / `appId` / `timeout` / `debug`，不包含 `appSecret`。

兼容别名：`CregisClient` / `CregisSDK` 继承 `CregisCdkClient`（旧版命名，已标记 `@deprecated`）；`SdkConfig` 继承 `Config`。

### 自定义 HTTP Transport

默认使用 `CurlTransport`。测试或自定义网络层时，可实现 `HttpTransport` 并注入到 `CregisCdkClient` 或 `Config`：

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

// 注入到 CregisCdkClient（优先级最高）
$sdk = new CregisCdkClient(
    new Config(
        baseUrl: 'http://localhost:1000',
        appId: '00000000-0000-4000-8000-000000000000',
        appSecret: 'test-app-secret',
    ),
    new FakeTransport()
);

// 或通过 Config 的 transport 参数注入
$sdk = new CregisCdkClient(new Config(
    baseUrl: 'http://localhost:1000',
    appId: '00000000-0000-4000-8000-000000000000',
    appSecret: 'test-app-secret',
    transport: new FakeTransport(),
));
```

`HttpRequest` 提供 `method`、`url`、`headers`、`body`（JSON 字符串）、`timeout`（秒）；`HttpResponse` 接收 `statusCode`、`body`、`headers`（可选），并提供 `header($name)` 做大小写不敏感的响应头读取。

---

## 认证与签名

### 两类签名

SDK 自动计算，无需手动处理：

| 场景 | 签名串 | 使用接口 |
|------|--------|----------|
| Basic | `md5(appSecret + appId + timestamp + nonce + md5(sortedBusinessJSON))` | `getAuthorizationUrl`、`registerMerchant`（不传 `authorizationId`） |
| Resource | `md5(appSecret + appId + authorizationId + timestamp + nonce + md5(sortedBusinessJSON))` | 其他业务接口、`registerMerchant` 传入 `authorizationId` 时 |

- `timestamp`：Unix **秒**。
- `nonce`：每次请求随机生成的 32 位字母数字（`A-Za-z0-9`）。
- 请求体固定为 `{"basic": {...}, "business": {...}}`。`basic` 包含 `appId`、`timestamp`、`nonce`、`signature`；Resource 签名额外包含 `authorizationId`。

### sortedBusinessJSON 规则

`business` 在计算 MD5 前会递归排序：

- 对象 key 按字典序排序（与 JS `.sort()` 的 UTF-16 码元顺序一致）；
- 数组保持元素顺序，但数组内的对象同样递归排序；
- 对象的 `null` 属性会被丢弃；`null` 数组元素与根部的 `null` / 空 `business` 序列化为 `{}`；
- JSON 输出与 JS `JSON.stringify` 对齐：不转义 `/`、中文、emoji、U+2028 / U+2029；不添加多余空格；空数组为 `[]`，空对象为 `{}`。

数组内对象 key 的书写顺序不影响签名；数组元素顺序会影响签名。

### PHP 空数组与空对象

PHP 无法区分空数组 `[]` 与空对象 `{}`，SDK 约定：

- 根部 `business` 始终按 JSON 对象处理，空 `business` 的发送与签名均为 `{}`；
- 嵌套的空 PHP 数组按 JSON 数组 `[]` 处理；
- 如需表示嵌套的空 JSON 对象，请传入 `new stdClass()`（或已解码的 `stdClass`）。

### SDK 标识请求头

每个请求都会携带与 Node SDK 相同格式的标识头：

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

所有接口均为 `POST`，路径相对于 `baseUrl`；`$authorizationId` 通常来自授权页返回的 `authorizationId`。

- 返回值：网关响应 `{code, message, data, traceId}`。`code` 为 `0` 或 `200` 时返回 `data`（`json_decode(..., true)` 的关联数组）；响应无 `data` 字段时返回完整响应体；`data` 为 `null` 时返回 `null`（方法签名为 `?array`）。
- 请求数组原样转发，不剔除 `null` 字段；签名计算按 JS 语义丢弃对象中的 `null` 属性，建议调用方省略无用字段。`$options` 接口会在发送前过滤：`listTreasuryUnits`、`listTransferOutOrders`、`listTransferInOrders`、`listActivities`、`listFundRecords`、`listUnitFundRecords` 按 JS truthy 过滤（`pageIndex` 保留 `0`）；`listTasks`、`getTaskDetail` 只省略 `null`。
- `PaginatedResponse` 字段：`records`、`total`、`current`、`size`，部分接口另含 `pages`、`orders`。
- `QueryCondition`：`key`、`value`、`oper`（`=` / `!=` / `>` / `<` / `like`）、`join`（`and` / `or`）。

### OAuth 授权

> 授权页语言由返回的 `authorizeUrl` 携带：网关按 `oauth/authorizeUrl` 请求头中的语言（`Accept-Language`，支持 `zh` / `en`）在授权地址上写入 `language` 参数，授权页自动按该语言展示与调用接口，无需额外传参。

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `getAuthorizationUrl(array $params): ?array` | Basic | `/api/thirdparty/oauth/authorizeUrl` | 获取授权 URL |

#### `getAuthorizationUrl(array $params): ?array`

```php
$result = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
    // 'permissions' => ['read'], // 建议省略，见下方说明
    // 'redirectUri' => '...',    // 已废弃，不会发送
]);
```

| 参数 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `permissions` | `string[]` | 否 | 申请的权限列表。当前网关用 `JSON.stringify` 写入 URL，授权页却按逗号拆分，非空数组会导致授权页初始化失败，建议省略 |
| `state` | `string` | 否 | 防 CSRF 状态值 |
| `callback` | `string` | 否 | 授权成功后的回调通知地址 |
| `token` | `string` | 否 | 开发者自定义 token，回调时原样带回 |
| `redirectUri` | `string` | 否 | 已废弃，SDK 忽略且不会发送 |

返回：`authorizeUrl`、`expiresIn`（秒）。

> `POST /api/thirdparty/oauth/verify` 不是开发者接口，SDK 不提供对应方法。授权页 / Web SDK 会返回 `authorizationId`，后端保存后作为后续接口的 `authorizationId`。

### 财务单元 Treasury Unit

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `createTreasuryUnit(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create` | 创建财务单元 |
| `createCustomUnit(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create-custom` | 创建自定义财务单元 |
| `listTreasuryUnits(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/list` | 查询财务单元列表 |
| `listUnitAccount(string $authorizationId, int $unitId): ?array` | Resource | `/api/thirdparty/treasury/list-unit-account/{unitId}` | 查询单元账户列表 |
| `pooling(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/pooling` | 发起归集 |

#### `createTreasuryUnit(string $authorizationId, array $request): ?array`

请求字段（`*` 为业务必填）：

| 字段 | 类型 | 说明 |
|------|------|------|
| `unitName`* | `string` | 单元名称 |
| `businessScope`* | `string` | `DEDICATED_ACCOUNT` / `OMNIBUS_ACCOUNT` / `OPEN_API_PROXY` |
| `topology`* | `string` | `ORBIT` / `SINGLE_GENERAL` / `QUAD_SMART_ISOLATION` |
| `coinIds`* | `CoinInfo[]` | `{coinId: string, network: string}` |
| `primaryManager`* | `FundControl[]` | `{coinId, fundControlRules: [{guardians, threshold, perTransferLimit, dailyTransferLimit}]}` |
| `payoutManager`* | `FundControl[]` | 同上 |
| `businessPurpose` | `string` | 业务用途 |
| `autoSignUrl` | `string` | 自动签入地址 |
| `primaryWhiteList` | `WhiteListCreateRequest[]` | `{network, address, alias?}` |
| `primaryAnycallRules` / `payinAnycallRules` / `payoutAnycallRules` | `AnyCallRule[]` | `{guardians, threshold, allowedCommands}` |
| `thirdPartyEcode` | `string` | 三方平台 ecode |
| `remark` | `string` | 备注 |

返回 `TreasuryUnit`：`id`（即 `unitId`）、`ecode`、`projectId`、`name`、`topology`、`coinIds`、`accounts`、`status`、`creationType`、`developerId`、`remark`、`createTime`、`updateTime` 等。

#### `createCustomUnit(string $authorizationId, array $request): ?array`

请求字段：`unitName*`、`coinIds*`、`fundControls*`（`FundControl[][]`），可选 `topology`、`businessScope`、`isSmart`、`businessPurpose`、`customUnitDTOs`（`{accountName, accountType}`）、`whitelistRules`（`{accounts, addresses}`）、`thirdPartyEcode`、`remark`。返回 `TreasuryUnit`。

#### `listTreasuryUnits(string $authorizationId, array $options = []): ?array`

`$options` 支持 `pageSize`、`pageNum`、`sortFields`。返回 `TreasuryUnit[]`（无分页包装）。

#### `listUnitAccount(string $authorizationId, int $unitId): ?array`

返回 `UnitAccount[]`：`id`、`ecode`、`vaultCode`、`treasuryUnitId`、`accountName`、`coinId`、`network`、`type`、`accountType`、`balance`、`freezeBalance`、`holdBalance`、`status`、`isSmart`、`createTime`、`updateTime` 等。

#### `pooling(string $authorizationId, array $request): ?array`

请求字段：`unitId*`、`fromAccountId*`、`address*`、`amount*`、`coinId*`、`network*`，可选 `lang`、`note`、`includes`、`excludes`。返回 `ProjectUnitTransferOutOrder`（`orderId`、`orderState`、`taskId`、`totalAmount` 等）。

归集仅允许 platform 创建的 acquiring 账户作为来源，否则 custody 返回 `120042 ONLY_ACQUIRING_ACCOUNT_ALLOWED`。

### 地址管理

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array` | Resource | `/api/thirdparty/treasury/address-by-account/{cusAccountId}` | 按账户查询地址 |
| `getTreasuryUnitAddress(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/address` | 旧接口，见下方说明 |
| `createUnitAddress(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/create-unit-address/{unitId}/{accountType}/{network}/{coinId}/{number}` | 按账户类型创建地址 |
| `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array` | Resource | `/api/thirdparty/treasury/create-unit-address-by-account/{cusAccountId}/{number}` | 按账户创建地址 |

#### `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array`

按账户 ID 查询地址。请求字段：`unitId`、`accountType`（`AccountType`）、`pageNum`、`pageSize`、`coinId`、`network`。返回 `PaginatedResponse<ProjectUnitAccountAddress>`：`records[]` 包含 `id`、`address`、`cusAccountId`、`treasuryUnitId`、`coinId`、`network`、`status`、`available`、`holdAmount`、`holdFrozen`、`balance`（如返回）、`createTime`、`updateTime` 等。

> 不同版本 custody 对 `coinId` / `network`、`balanceGt` 等字段支持可能不同；PHP SDK 原样转发请求数组，不限制额外字段。

#### `getTreasuryUnitAddress(string $authorizationId, array $request): ?array`

按旧接口查询地址（`unitId`、`accountType`、`pageSize`、`pageNum`、`coinId`、`network`）。返回同 `PaginatedResponse<ProjectUnitAccountAddress>`。

> 新接入建议优先使用 `getUnitAddressByAccount`；旧上游接口可能已下线，此方法仅为与 Node SDK 保持一致而保留。

#### `createUnitAddress(string $authorizationId, array $request): ?array`

请求字段：`unitId*`（int）、`accountType*`（string）、`network*`（string）、`coinId*`（string）、`number*`（int，生成数量）。这 5 个字段按此顺序拼入路径并按 JS `encodeURIComponent` 规则编码。返回 `AccountAddressVO[]`：`id`、`address`、`cusAccountId`、`coinId`、`network`、`status`、`balance` 等。

#### `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array`

按账户 ID 创建地址。返回 `AccountAddressVO[]`（上游 `data:null` 时返回 `null`）。

### 商户 / 用户 / Board

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `registerMerchant(array $request, ?string $authorizationId = null): ?array` | Basic / Resource | `/api/thirdparty/merchant/register` | 注册企业（可选 Resource） |
| `addUser(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/user/add` | 添加企业用户 |
| `initBoard(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/board/init` | 初始化 Board |
| `updateBoard(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/board/update` | 修改 Board（返回审批任务） |

#### `registerMerchant(array $request, ?string $authorizationId = null): ?array`

| 字段 | 类型 | 必填 | 说明 |
|------|------|------|------|
| `legalName` | `string` | 是 | 企业法定名称 |
| `appId` | `string` | 是 | 开发者应用 ID |
| `alias` | `string` | 否 | 三方侧企业标识 |
| `email` | `string` | 否 | 企业联系邮箱 |
| `dbaName` | `string` | 否 | 商号 |
| `jurisdiction` | `string` | 否 | ISO3166-1 司法辖区 |
| `registrationNumber` | `string` | 否 | 注册号 |
| `dateOfIncorporation` | `string` | 否 | 注册日期 |
| `taxId` | `string` | 否 | 税号 |
| `entityType` | `string` | 否 | 实体类型 |
| `networks` | `string[]` | 否 | 初始化金库的网络 |
| `owner` | `{email, password, publicKey?}` | 否 | 内联创建企业负责人 |

- 不传 `authorizationId`（或传 `null` / 空字符串）：使用 Basic 签名。
- 传入非空 `authorizationId`：使用 Resource 签名，在 `basic.authorizationId` 中携带；网关校验授权记录并确定归属。典型场景：把客户企业金库托管到该企业已开通的 DEDICATED 企业 TEE 环境时，只需传该企业对应的 `authorizationId`。

返回 `MerchantRegisterResult`：`ecode`、`vaultCode`、`authorizedId`（首次注册返回，可作为后续 `authorizationId`）、`resourceAccessKey`、`alreadyExists`、`merchant`（企业详情）。

#### `addUser(string $authorizationId, array $request): ?array`

请求字段：`email*`、`password*`，可选 `publicKey`、`ecode`、`role`（`MERCHANT_STAFF` / `MERCHANT_OWNER` / `MERCHANT_ADMIN` / `MERCHANT_FUND_OPERATOR` / `MERCHANT_ANYCALL_OPERATOR`）。返回 `ConsoleUser`：`id`、`username`、`email`、`pk`、`state`、`ecode`、`apiFlag`、`createTime`、`updateTime` 等。

#### `initBoard(string $authorizationId, array $request): ?array`

请求字段：`guardians*`（`string[]`）、`threshold*`（int），可选 `lang`、`note`。返回 `MerchantBoard`：`id`、`ecode`、`projectId`、`userInfos[]`（`{userId, userName, userEmail, publicKey}`）、`threshold`、`status`、`creatorUserId`、`createTime`、`updateTime`。

#### `updateBoard(string $authorizationId, array $request): ?array`

请求字段均可选：`guardians`、`threshold`、`businessId`、`lang`、`note`、`validUntilTime`（签名有效期，单位 **分钟**，custody 默认 1440）。返回 `WCCIPCmdAuditTask`（`taskId`、`state`、`signContent`、`signers`、`threshold` 等）。

### 币种 / 资金控制 / 白名单

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `addCoins(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/add-coins` | 添加币种（返回审批任务数组） |
| `updateFundControl(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/fund-control-update` | 更新资金控制（返回审批任务） |
| `updateWhitelist(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/whitelist-update` | 更新白名单（返回审批任务） |

#### `addCoins(string $authorizationId, array $request): ?array`

请求字段：`treasuryUnitId*`、`coinIds*`（`CoinInfo[]`），可选 `accountFundControls`（`AccountFundControl[]`：`{accountId, fundControls}`）、`note`。返回 `WCCIPCmdAuditTask[]`。

#### `updateFundControl(string $authorizationId, array $request): ?array`

请求字段：`cusAccountId*`、`treasuryUnitId*`、`fundControls*`（`FundControl[]`），可选 `businessId`、`note`。返回 `WCCIPCmdAuditTask`（`taskOperation: FUND_FLOW`）。

#### `updateWhitelist(string $authorizationId, array $request): ?array`

请求字段：`treasuryUnitId*`、`cusAccountId*`，可选 `addItems` / `removeItems`（`WhiteListCreateRequest[]`：`{network, address, alias?}`）、`allowListEnabled`、`businessId`、`lang`、`note`。返回 `WCCIPCmdAuditTask`（`taskOperation: SET_WHITE_LIST`）。

### 出金 / 归集

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `createPayout(string $authorizationId, array $request): ?array` | Resource | `/api/thirdparty/treasury/payout` | 创建出金（返回审批任务） |
| `listTransferOutOrders(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/transfer-out-orders` | 出金订单列表 |
| `listTransferInOrders(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/transfer-in-orders` | 入金订单列表 |

（归集接口 `pooling` 见 [财务单元 Treasury Unit](#财务单元-treasury-unit)。）

#### `createPayout(string $authorizationId, array $request): ?array`

| 字段 | 类型 | 说明 |
|------|------|------|
| `payTo`* | `PayTo[]` | `{to, amount, kyaRiskScore?, ruleNames?}` |
| `fromAccountId`* | `int` | 出金账户 ID |
| `unitId`* | `int` | 财务单元 ID |
| `coinId`* | `string` | 币种 |
| `network`* | `string` | 网络 |
| `fromAddress`* | `string` | 出金来源地址 |
| `orderId`* | `string` | 业务订单号（幂等与对账） |
| `merchantType`* | `string` | `NON_FINANCIAL_CORPORATE` / `REGULATED_VASP` / `INTERNAL_SYSTEM` |
| `operation` | `string` | `withdraw` / `allocate` / `payout` |
| `toCusAccountId` | `int` | 内部转账目标账户 |
| `username` / `userId` | `string` | 三方用户标识 |
| `note` / `lang` / `initiator` | `string` | 备注 / 语言 / 发起人 |
| `travelRule` | `{referenceId?, payload?}` | 旅行规则信息，`payload` 字段见 Node SDK `TravelRulePayload` |

返回 `WCCIPCmdAuditTask`。

#### `listTransferOutOrders(string $authorizationId, array $options = []): ?array`

`$options` 为分页查询：`pageIndex`、`pageSize`、`sortFields`、`queryList`（`QueryCondition[]`）。返回 `PaginatedResponse<ProjectUnitTransferOutOrder>`：`records[]` 包含 `orderId`、`orderState`、`payToList`、`txId`、`totalAmount`、`taskId`、`createTime`、`updateTime` 等。

#### `listTransferInOrders(string $authorizationId, array $options = []): ?array`

`$options` 同上。返回 `PaginatedResponse<ProjectUnitTransferInOrder>`：`orderId`、`orderState`、`cpAddress`、`amount`、`txId`、`coinId`、`network` 等。

### 审批任务

| 方法 | 签名 | 路径 | 说明 |
|------|------|------|------|
| `submitTask(string $authorizationId, string $taskId, array $request): void` | Resource | `/api/thirdparty/treasury/submit-task/{taskId}` | 提交审批（无返回值） |
| `listTasks(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/tasks` | 审批任务列表 |
| `getTaskDetail(string $authorizationId, array $query): ?array` | Resource | `/api/thirdparty/task/detail` | 获取任务详情（无分页包装） |

#### `submitTask(string $authorizationId, string $taskId, array $request): void`

请求字段：`confirmed*`（bool）、`signatures`（`array<string, string[]>`，例如 `['guardian-pubkey' => ['sig1']]`）。无返回值。

#### `listTasks(string $authorizationId, array $options = []): ?array`

`$options` 可选字段：`pageNum`、`pageSize`、`businessId`、`taskType`（`orders` / `issues`）、`taskId`、`state`（如 `AUDITING`）。返回 `PaginatedResponse<WCCIPCmdAuditTask>`。

#### `getTaskDetail(string $authorizationId, array $query): ?array`

请求字段：`businessId*`、`taskType*`（`orders` / `issues`）。返回 `WCCIPCmdAuditTask[]`，**无分页包装**。

### 交易记录

以下方法均接收分页查询 `$options`（`pageIndex`、`pageSize`、`sortFields`、`queryList`）：

| 方法 | 签名 | 路径 | 返回 |
|------|------|------|------|
| `listActivities(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/activities` | `PaginatedResponse<ProjectUnitActivity>`：`direction`、`status`、`travelRuleStatus`、`kytStatus`、`amount`、`orderId` 等 |
| `listFundRecords(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/fund-records` | `PaginatedResponse<ProjectUnitFundRecord>`：`txType`、`direction`、`fromAddr`、`toAddr`、`amount`、`preBalance`、`postBalance`、`fee` 等 |
| `listUnitFundRecords(string $authorizationId, array $options = []): ?array` | Resource | `/api/thirdparty/treasury/unit-fund-records` | `PaginatedResponse<ProjectUnitLedgerFundRecord>`：`txType`、`ledgerId`、`amount`、`preBalance`、`postBalance`、`fee` 等 |

---

## 回调验签

回调元数据在 HTTP Header，业务数据在请求体。SDK 提供 `onCallback()` 完成全部校验后再执行业务处理：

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
            // 验签通过，处理业务逻辑
        }
    );
} catch (SDKException $e) {
    http_response_code(400);
    // $e->getErrorCode() === SDKErrorCode::SIGNATURE_INVALID
}
```

`onCallback` 的校验顺序（与 Node SDK 一致）：

1. `X-Signature` / `X-Timestamp` / `X-App-Id` 必须存在；
2. `X-App-Id` 必须等于配置中的 `appId`；
3. `X-Timestamp`（Unix **毫秒**）必须落在 `callbackTimestampToleranceMs` 时间窗内（默认 5 分钟，设为 `0` 关闭）；
4. 使用 HMAC-SHA256 校验签名；
5. 校验通过后调用回调，参数为 `($payload, $event)`；未传 `X-Event` 时 `$event` 为 `null`。

说明：

- `headers` 的 key 大小写不敏感；数组形式的 header 取首个值。
- `X-Signature` 可带 `sha256=` 前缀，SDK 自动去除。
- 回调数据使用独立的排序规则（保留 `null` 属性，`null` 数组元素仍为 `null`），与请求签名的“丢弃 null”不同。
- 签名基于解析后的请求体，调用前**不要**修改 `body`（不要做类型转换、字段过滤、null 清除）。
- `body` 支持 `array|object`。若负载包含空 JSON 对象且用 `json_decode($rawBody, true)` 解析，空对象会变成空数组；此时可用 `json_decode($rawBody, false)`（`stdClass`）保留结构，回调参数按 `array|object` 接收。

签名算法：

```text
无 event：HMAC-SHA256(appSecret, appId + "." + timestamp + "." + md5(sortedJSON(data)))
有 event：HMAC-SHA256(appSecret, appId + "." + event + "." + timestamp + "." + md5(sortedJSON(data)))
```

### 直接使用 CallbackService

```php
use CregisCdk\OpenPlatform\CallbackService;

$service = new CallbackService();

$isValid = $service->verifySignature([
    'appSecret' => $appSecret,
    'appId' => $appId,
    'event' => $event,             // 可选
    'timestamp' => $timestamp,     // 毫秒字符串
    'signature' => $signature,     // 不带 sha256= 前缀
    'data' => $body,               // 可选
]);
```

`$service->buildSignature($appSecret, $appId, $timestamp, $event, $data)` 可生成签名（测试用）。

`onCallback` 额外负责 `appId` 绑定与时间窗防重放，生产环境建议直接使用 `onCallback`。

---

## 错误处理

所有 SDK 错误、HTTP 错误、API 业务错误统一抛出 `CregisCdk\OpenPlatform\SDKException`（继承 `RuntimeException`）。

```php
use CregisCdk\OpenPlatform\SDKException;

try {
    $sdk->listUnitAccount($authorizationId, 80);
} catch (SDKException $e) {
    $e->getErrorCode();        // SDK 分类，如 CUSTODY_STATE_ERROR；$e->errorCode / $e->code 同值
    $e->getApiCode();          // 原始业务码（int），如 400030；$e->apiCode 同值
    $e->getTraceId();          // 网关 traceId；$e->traceId 同值
    $e->getHttpStatus();       // HTTP 状态码；网络错误为 0（$e->getHttpStatusCode() 为别名）
    $e->getApiConstant();      // custody 常量，如 BOARD_NOT_EXIST（$e->getConstant() 为别名）
    $e->getApiMeaning();       // custody 英文含义
    $e->getCategory();         // VALIDATION / AUTH / STATE / CAPACITY / INFRA
    $e->isCustodyError();      // 是否已登记的 custody 业务码
    $e->isRetryable();         // 是否适合直接重试
    $e->isCustodyErrorRetryable();
    $e->getCustodyErrorInfo(); // 登记信息（constant / meaning / meaningZh / category / retryable）或 null
    $e->getDetails();          // ['traceId' => ..., 'apiCode' => ...]
    $e->toArray();             // 结构化数组，$e->jsonSerialize() 同值
    $e->toJson();              // JSON 字符串
}
```

> PHP 的 `Exception::getCode()` 为 `final` 且返回 `int`，无法重写为字符串分类；请使用 `getErrorCode()` / `$e->errorCode` / `$e->code` 读取 SDK 分类。直接构造 `SDKException` 且 `errorCode` 为 int 时，`getCode()` 返回该数值；字符串分类时返回 `0`。

辅助：

- `SDKException::isRetryableError($e)`：静态判断是否可重试。
- `CustodyErrors::isCustodyError($e)`：静态判断是否为 custody 业务错误。
- `CustodyErrors::info($code)` / `CustodyErrors::getInfo($code)`：查询 custody 业务码元数据。
- `CustodyErrors::constantName($code)`：取业务码的常量名。
- `CustodyErrors::codes()`：全部 35 个已登记 custody 业务码。
- `SDKErrorCode::messages()` / `SDKErrorCode::messageFor($code)`：SDK 分类默认说明。

### 业务码 → SDK 分类

| 来源 | 原始业务码 | `getErrorCode()` | 可重试 |
|------|------------|------------------|--------|
| 网关 | `40001` | `VALIDATION_MISSING_REQUIRED` | 否 |
| 网关 | `40002` | `VALIDATION_INVALID_FORMAT` | 否 |
| 网关 | `40101`–`40107`、`40301` | `API_UNAUTHORIZED` / `API_FORBIDDEN` | 否 |
| 网关 | `40401` | `API_NOT_FOUND` | 否 |
| 网关 | `40901` / `40902` | `API_CONFLICT` | 否 |
| 网关 | `42901` | `API_RATE_LIMITED` | 是 |
| 网关 | `500` / `50001` / `50301` | `API_SERVER_ERROR` | 是 |
| Custody | `400103` | `CUSTODY_RESOURCE_NOT_EXISTS` | 否 |
| Custody | `300004` / `400440` | `CUSTODY_INSUFFICIENT_FUNDS` | 否 |
| Custody | 分类 `VALIDATION` | `CUSTODY_VALIDATION_ERROR` | 通常否 |
| Custody | 分类 `STATE` | `CUSTODY_STATE_ERROR` | 否 |
| Custody | 分类 `INFRA` 等 | `CUSTODY_BUSINESS_ERROR` | 见具体码 |
| 其他 `4xxxx` | 未登记 | `API_ERROR`，消息包含 `[code]` | 否 |

HTTP 层：

- 响应体为 `{code, message, data, traceId}` 且 `code` 为 `0` 或 `200` 时返回 `data`；否则抛出映射后的 `SDKException`。
- 非 2xx 且响应体含 `code` 时按业务码映射；否则按 HTTP 状态映射（`502` → `Bad gateway`，`404` → `Not found` 等），HTTP >= 500 映射为 `API_SERVER_ERROR`。
- 2xx 但响应不是合法 JSON 或缺少 `code` 时抛出 `HTTP_REQUEST_FAILED`。
- cURL 超时抛出 `HTTP_TIMEOUT`（HTTP 状态 408）；网络失败抛出 `HTTP_NETWORK_ERROR`（HTTP 状态 0）。

### Custody 业务码总表（35 个）

| `code` | 常量 | 分类 | 可重试 | 含义 / 触发条件 |
|--------|------|------|--------|----------------|
| `120042` | `ONLY_ACQUIRING_ACCOUNT_ALLOWED` | VALIDATION | 否 | 归集来源账户不是 platform 创建的 acquiring 账户 |
| `300004` | `ACCOUNT_BALANCE_NOT_ENOUGH` | CAPACITY | 否 | 出金账户余额不足；归集时无可用地址或预估金额不足 |
| `400001` | `TASK_NOT_FOUND` | STATE | 否 | `taskId` 为空、任务不存在或不属于当前 key |
| `400005` | `INIT_BOARD_FAILED` | STATE | 否 | Board 门限非法或 TrustVault `initBoard` 失败 |
| `400006` | `ACCOUNT_NOT_EXIST` | STATE | 否 | 账户不存在或不属于当前企业 |
| `400008` | `BOARD_EXIST` | STATE | 否 | 企业已有 `AVAILABLE` / `PENDING` 的 Board |
| `400011` | `OPERATION_NOT_SUPPORT` | VALIDATION | 否 | 不支持的操作（accountType / operation 等） |
| `400012` | `CREATE_ADDRESS_FAILED` | INFRA | 是 | TrustVault `getAddress` 失败 |
| `400013` | `UPDATE_ACCOUNT_FAILED` | INFRA | 是 | 出金或提交任务时的兜底异常 |
| `400026` | `MERCHANT_ACCOUNT_NOT_EXIST` | STATE | 否 | 白名单变更时账户不属于当前 ecode / unit |
| `400027` | `WHITELIST_UPDATE_IN_PROGRESS` | STATE | 否 | 同账户已有 `PENDING` 白名单变更 |
| `400030` | `BOARD_NOT_EXIST` | STATE | 否 | 企业没有 `AVAILABLE` 的 Board |
| `400036` | `CREATE_VAULT_FAILED` | INFRA | 是 | 注册企业时建项目或创建金库失败 |
| `400042` | `ACCOUNT_UNIT_NOT_EXIST` | STATE | 否 | unit 不存在、不属于当前企业或非当前开发者创建 |
| `400048` | `ACCOUNT_GROUP_NOT_ACTIVATED` | STATE | 否 | 出金账户未激活（`status = 0`） |
| `400056` | `CONTRACT_FACTORY_DEPLOY_FAILED` | INFRA | 是 | 新网络合约工厂部署失败 |
| `400062` | `ACCOUNT_UNIT_NAME_EXIST` | STATE | 否 | 自定义 unit 名称在企业内已存在 |
| `400067` | `PUBLIC_KEY_EXIST` | STATE | 否 | 公钥已被占用或同一邮箱更换公钥 |
| `400070` | `SIGNER_NOT_EXIST_OR_NOT_ENOUGH` | STATE | 否 | 无可用签名人 / guardians 为空 |
| `400083` | `ACCOUNT_POOLING` | STATE | 否 | 该账户正在归集中 |
| `400099` | `PASSWORD_FORMAT_ERROR` | VALIDATION | 否 | 密码为空、长度不足或字符类别不足 |
| `400101` | `INVALID_PAYOUT_AMOUNT` | VALIDATION | 否 | 出金聚合金额 <= 0 |
| `400102` | `ENERGY_PERIOD_NOT_START` | INFRA | 是 | 归集时 TRON 能量租赁失败 |
| `400103` | `THIRD_PARTY_RESOURCE_KEY_NOT_EXISTS` | AUTH | 否 | `resourceAccessKey` 不存在或非 `ACTIVE` |
| `400109` | `MERCHANT_NOT_EXIST` | STATE | 否 | 企业 ecode 为空或企业不存在 |
| `400112` | `INIT_TREASURY_UNIT_FAILED` | INFRA | 是 | TrustVault 初始化 unit 失败 |
| `400119` | `BOARD_UPDATE_IN_PROGRESS` | STATE | 否 | 已有 `PENDING` 的 Board 变更 |
| `400120` | `FUNDFLOW_UPDATE_IN_PROGRESS` | STATE | 否 | 同金库账户已有 `PENDING` 的资金流变更 |
| `400127` | `MERCHANT_PROJECT_NOT_EXIST` | STATE | 否 | 企业 / unit 找不到项目 |
| `400214` | `PAY_TO_ADDRESS_EXCEED_LIMIT` | VALIDATION | 否 | `payTo` 地址数超限或 Travel Rule 下一对多付款 |
| `400215` | `COIN_ACCOUNT_ALREADY_EXISTS` | STATE | 否 | 币种 + 网络已存在 |
| `400216` | `NETWORK_NOT_SUPPORT` | VALIDATION | 否 | 新网络不在项目支持网络内 |
| `400438` | `CREATE_MERCHANT_FAILED` | INFRA | 是 | 注册企业落库失败 |
| `400440` | `ADDRESS_BALANCE_NOT_ENOUGH` | CAPACITY | 否 | 出金来源地址可用额不足 |
| `400441` | `ADDRESS_BALANCE_CHECK_FAILED` | INFRA | 是 | 出金地址锁获取失败 / Redis 不可用 |

完整英文含义与中文触发条件可通过 `CustodyErrors::info($code)` 获取（含 `constant`、`meaning`、`meaningZh`、`category`、`retryable`）。`CustodyErrors::ROUTES` 提供网关 route 与可能业务码的映射。

---

## 环境地址

| 环境 | `baseUrl` |
|------|-----------|
| 本地 | `http://127.0.0.1:1000` |
| SIT 沙箱 | `https://custody-sit.cregis.ae/openplatform` |
| Keyfort 沙箱 | `https://custody.cregis.ae/openplatform` |
| Keyfort 生产 | `https://keyfort.cregis.com/openplatform` |

---

## 相关链接

| 资源 | 链接 |
|------|------|
| 官网 | <https://cregis-cdk.github.io> |
| GitHub 组织 | <https://github.com/cregis-cdk> |
| PHP SDK | <https://github.com/cregis-cdk/openplatform-php> |
| Node.js SDK | <https://github.com/cregis-cdk/openplatform-node> |
| Java SDK | <https://github.com/cregis-cdk/openplatform-java> |
| Go SDK | <https://github.com/cregis-cdk/openplatform-go> |
| Python SDK | <https://github.com/cregis-cdk/openplatform-python> |
| Ruby SDK | <https://github.com/cregis-cdk/openplatform-ruby> |
| Rust SDK | <https://github.com/cregis-cdk/openplatform-rust> |
| Web SDK | <https://github.com/cregis-cdk/openplatform-webkit> |

本地离线测试（无需 PHPUnit 与网络）：

```bash
php tests/run.php
```

代码规范检查：

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

CI（`.github/workflows/ci.yml`）在 PHP 8.1 / 8.2 / 8.3 / 8.4 上执行 lint、`composer validate` 与离线测试。

---

## License

MIT，详见 [LICENSE](LICENSE)。
