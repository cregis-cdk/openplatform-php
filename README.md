# Cregis OpenPlatform PHP SDK

Cregis 托管开放平台官方 PHP SDK，覆盖 **OAuth 授权、财务单元（Treasury Unit）、地址、币种/资金控制/白名单、出金/归集、审批任务、商户/用户/Board、交易记录、回调验签** 全部 26 个第三方业务接口。

**当前版本：0.1.0**

- PHP >= 8.1（本地验证环境 PHP 8.4）
- 运行时零第三方依赖：仅使用 PHP 内置的 cURL、JSON、hash 扩展
- PSR-4：`CregisCdk\OpenPlatform\` → `src/`
- 自动签名：Basic 与 Resource 两类签名，递归排序 key，与 Node/Java SDK 及网关校验逻辑一致
- 统一异常模型 `SDKException`，保留原始业务码 `apiCode`、`traceId`、HTTP 状态及 custody 错误映射
- 回调验签：HMAC-SHA256、时间窗防重放、appId 绑定
- 可注入自定义 `HttpTransport`，方便离线测试

---

## 目录

- [安装](#安装)
- [快速开始](#快速开始)
- [配置](#配置)
- [认证与签名](#认证与签名)
- [API Reference](#api-reference)
  - [方法总览](#方法总览)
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
- [自定义 HTTP Transport](#自定义-http-transport)
- [环境](#环境)
- [测试与 CI](#测试与-ci)
- [注意事项与已知差异](#注意事项与已知差异)

---

## 安装

```bash
composer require cregis-cdk/openplatform-php
```

`composer.json` 要求：

```json
{
    "require": {
        "php": "^8.1",
        "ext-curl": "*",
        "ext-json": "*"
    }
}
```

本地开发或未发布时，可在项目的 `composer.json` 中配置 path repository：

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

```php
<?php

use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisSDK;

$sdk = new CregisSDK(new Config(
    baseUrl: 'https://custody-sit.cregis.ae/openplatform', // SIT
    appId: 'your-app-id-uuid',
    appSecret: 'your-app-secret',
));

// 1. 获取授权地址，交给前端打开
//    注意：当前网关把 permissions 序列化为 JSON，授权页却按逗号拆分，
//    传入非空数组会导致授权页初始化失败，因此这里省略 permissions。
$auth = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
]);

$authorizeUrl = $auth['authorizeUrl'];
// 把 authorizeUrl 交给前端打开授权页；授权成功后前端拿到 authorizeId。

// 2. 后续所有业务接口都使用 authorizeId（作为 authorizationId 参数）
$authorizationId = '<authorizeId 由授权页返回，请在你的后端保存>';

$accounts = $sdk->listUnitAccount($authorizationId, 80);
$payin = null;
foreach ($accounts as $account) {
    if (($account['type'] ?? null) === 'PAYIN') {
        $payin = $account;
        break;
    }
}

$addresses = $sdk->getUnitAddressByAccount($authorizationId, (int) $payin['id'], [
    'unitId' => 80,
    'accountType' => 'PAYIN',
    'coinId' => $payin['coinId'],
    'network' => $payin['network'],
]);

// 3. 发起出金（返回审批任务，需要签名后提交）
$task = $sdk->createPayout($authorizationId, [
    'unitId' => 80,
    'fromAccountId' => (int) $payin['id'],
    'fromAddress' => $addresses['records'][0]['address'],
    'orderId' => 'ORD-2026-0001',
    'payTo' => [
        ['to' => '0x0000000000000000000000000000000000000000', 'amount' => 100],
    ],
    'coinId' => $payin['coinId'],
    'network' => $payin['network'],
    'merchantType' => 'NON_FINANCIAL_CORPORATE',
]);

$sdk->submitTask($authorizationId, $task['taskId'], ['confirmed' => true]);
```

返回值均为 `json_decode(..., true)` 得到的关联数组（字段与 Node SDK `src/types.ts` 对齐）；无 `data` 时返回完整响应体，`data` 为 `null` 时返回 `null`。`submitTask` 无返回值。

---

## 配置

```php
use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisSDK;

$config = new Config(
    baseUrl: 'https://custody-sit.cregis.ae/openplatform',
    appId: 'your-app-id-uuid',
    appSecret: 'your-app-secret',
    timeout: 30,
    debug: false,
    callbackTimestampToleranceMs: 300000,
);

$sdk = new CregisSDK($config);
```

| 参数 | 类型 | 必填 | 默认 | 说明 |
|------|------|------|------|------|
| `baseUrl` | `string` | 是 | — | 网关地址，如 `https://custody-sit.cregis.ae/openplatform` |
| `appId` | `string` | 是 | — | 应用 ID（UUID） |
| `appSecret` | `string` | 是 | — | 应用密钥 |
| `timeout` | `int\|float` | 否 | `30` | HTTP 请求超时，单位 **秒**（`0`/负数回退为 30） |
| `debug` | `bool` | 否 | `false` | 为 `true` 时通过 `error_log` 输出请求/回调调试信息 |
| `callbackTimestampToleranceMs` | `int` | 否 | `300000` | 回调 `X-Timestamp` 允许的时间偏差，单位 **毫秒**（5 分钟）；设为 `0` 关闭时间窗校验 |
| `transport` | `?HttpTransport` | 否 | `null` | 自定义 HTTP 传输实现（测试用） |

`Config` 构造时立即校验，非法配置抛出 `SDKException`：

| 情况 | `errorCode` |
|------|-------------|
| `baseUrl` 为空 | `CONFIG_MISSING_BASE_URL` |
| `appId` 为空 | `CONFIG_MISSING_APP_ID` |
| `appId` 不是合法 UUID | `CONFIG_INVALID_APP_ID` |
| `appSecret` 为空 | `CONFIG_MISSING_APP_SECRET` |

`$sdk->getConfig()` 返回 `baseUrl` / `appId` / `timeout` / `debug`，不包含 `appSecret`。

别名：`SdkConfig` 继承 `Config`；`CregisClient` 继承 `CregisSDK`，与 Java SDK 命名保持一致。

---

## 认证与签名

### 两类签名

SDK 自动计算，无需手动处理：

| 场景 | 签名串 | 使用接口 |
|------|--------|----------|
| Basic | `md5(appSecret + appId + timestamp + nonce + md5(sortedBusinessJSON))` | `getAuthorizationUrl`、`registerMerchant`（不传 `authorizationId`） |
| Resource | `md5(appSecret + appId + authorizationId + timestamp + nonce + md5(sortedBusinessJSON))` | 其他所有业务接口、`registerMerchant` 传入 `authorizationId` 时 |

- `timestamp`：Unix **秒**。
- `nonce`：每次请求随机生成的 32 位字母数字（`A-Za-z0-9`）。
- 请求体固定为 `{"basic": {...}, "business": {...}}`。`basic` 包含 `appId`、`timestamp`、`nonce`、`signature`，Resource 签名额外包含 `authorizationId`。

### sortedBusinessJSON 规则

`business` 在计算 MD5 前会递归排序：

- 对象 key 按字典序排序（与 JS `.sort()` 的 UTF-16 码元顺序一致；普通 ASCII key 即字符顺序）；
- 数组保持元素顺序，但数组内的对象同样递归排序；
- 对象的 `null` 属性会被丢弃；`null` 数组元素序列化为 `{}`；根部的 `null` / 空 `business` 序列化为 `{}`；
- JSON 输出与 JS `JSON.stringify` 对齐：不转义 `/`、中文、emoji、U+2028/U+2029；不添加多余空格；空数组为 `[]`，空对象为 `{}`。

示例：

```php
$sdk->createTreasuryUnit($authorizationId, [
    'unitName' => 'Treasury A',
    'businessScope' => 'DEDICATED_ACCOUNT',
    'topology' => 'ORBIT',
    'coinIds' => [['coinId' => 'CLCC', 'network' => 'ethereum-sepolia']],
    'primaryManager' => [],
    'payoutManager' => [],
]);
```

数组中对象 key 的书写顺序不会影响签名；数组元素顺序会影响签名。

**PHP 空数组注意**：PHP 无法区分空数组 `[]` 与空对象 `{}`。SDK 约定：

- 根部 `business` 始终按 JSON 对象处理，因此空 `business` 发送和签名均为 `{}`；
- 嵌套的空 PHP 数组按 JSON 数组 `[]` 处理；
- 如需表示嵌套的空 JSON 对象，请传入 `new stdClass()`（或已解码的 `stdClass`）。

### SDK 标识请求头

每个请求都会携带与 Node SDK 相同格式的标识头：

```text
Content-Type: application/json
Accept: application/json
User-Agent: cregis-cdk/openplatform-php/0.1.0 (php)
X-SDK-Name: cregis-cdk/openplatform-php
X-SDK-Version: 0.1.0
X-SDK-Language: php
```

---

## API Reference

### 方法总览

所有业务接口均为 `POST`。`$authorizationId` 通常来自授权页返回的 `authorizeId`。

| # | 方法 | 路径 | 签名 | 说明 |
|---|------|------|------|------|
| 1 | `getAuthorizationUrl(array $params): ?array` | `/api/thirdparty/oauth/authorizeUrl` | Basic | 获取授权 URL |
| 2 | `createTreasuryUnit(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/create` | Resource | 创建财务单元 |
| 3 | `createCustomUnit(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/create-custom` | Resource | 创建自定义财务单元 |
| 4 | `listTreasuryUnits(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/list` | Resource | 查询财务单元列表 |
| 5 | `getTreasuryUnitAddress(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/address` | Resource | 查询地址（旧接口，见地址管理说明） |
| 6 | `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array` | `/api/thirdparty/treasury/address-by-account/{cusAccountId}` | Resource | 按账户查询地址 |
| 7 | `pooling(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/pooling` | Resource | 发起归集 |
| 8 | `listUnitAccount(string $authorizationId, int $unitId): ?array` | `/api/thirdparty/treasury/list-unit-account/{unitId}` | Resource | 查询单元账户列表 |
| 9 | `createUnitAddress(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/create-unit-address/{unitId}/{accountType}/{network}/{coinId}/{number}` | Resource | 按账户类型创建地址 |
| 10 | `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array` | `/api/thirdparty/treasury/create-unit-address-by-account/{cusAccountId}/{number}` | Resource | 按账户创建地址 |
| 11 | `registerMerchant(array $request, ?string $authorizationId = null): ?array` | `/api/thirdparty/merchant/register` | Basic / Resource | 注册企业（可选 Resource） |
| 12 | `addUser(string $authorizationId, array $request): ?array` | `/api/thirdparty/user/add` | Resource | 添加企业用户 |
| 13 | `initBoard(string $authorizationId, array $request): ?array` | `/api/thirdparty/board/init` | Resource | 初始化 Board |
| 14 | `updateBoard(string $authorizationId, array $request): ?array` | `/api/thirdparty/board/update` | Resource | 修改 Board（返回审批任务） |
| 15 | `addCoins(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/add-coins` | Resource | 添加币种（返回审批任务数组） |
| 16 | `updateFundControl(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/fund-control-update` | Resource | 更新资金控制（返回审批任务） |
| 17 | `updateWhitelist(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/whitelist-update` | Resource | 更新白名单（返回审批任务） |
| 18 | `createPayout(string $authorizationId, array $request): ?array` | `/api/thirdparty/treasury/payout` | Resource | 创建出金（返回审批任务） |
| 19 | `listTransferOutOrders(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/transfer-out-orders` | Resource | 出金订单列表 |
| 20 | `listTransferInOrders(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/transfer-in-orders` | Resource | 入金订单列表 |
| 21 | `submitTask(string $authorizationId, string $taskId, array $request): void` | `/api/thirdparty/treasury/submit-task/{taskId}` | Resource | 提交审批（无返回值） |
| 22 | `listTasks(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/tasks` | Resource | 审批任务列表 |
| 23 | `getTaskDetail(string $authorizationId, array $query): ?array` | `/api/thirdparty/task/detail` | Resource | 获取任务详情（无分页包装） |
| 24 | `listActivities(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/activities` | Resource | 交易活动列表 |
| 25 | `listFundRecords(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/fund-records` | Resource | 账户级资金流水 |
| 26 | `listUnitFundRecords(string $authorizationId, array $options = []): ?array` | `/api/thirdparty/treasury/unit-fund-records` | Resource | 单元级资金流水 |

说明：

- 方法返回 `json_decode(..., true)` 的关联数组；`?array` 表示上游 `data` 可能为 `null`。
- `PaginatedResponse` 字段：`records`、`total`、`current`、`size`，部分接口可能包含 `pages`、`orders`。
- `QueryCondition`：`key`、`value`、`oper`（`=` / `!=` / `>` / `<` / `like`）、`join`（`and` / `or`）。
- 各请求字段为 PHP 关联数组，null/未提供字段按 Node SDK 语义省略（不参与签名与请求体）。

### OAuth 授权

#### `getAuthorizationUrl(array $params): ?array`

```php
$result = $sdk->getAuthorizationUrl([
    'state' => 'random-state-string',
    'callback' => 'https://your-app.com/oauth/callback',
    'token' => 'your-user-token',
    // 'permissions' => ['read'], // 当前实现建议省略，详见下方说明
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

> `POST /api/thirdparty/oauth/verify` 不是开发者接口，SDK 不提供对应方法。授权页 / Web SDK 会返回 `authorizeId`，后端保存后作为后续接口的 `authorizationId`。

### 财务单元 Treasury Unit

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

#### `getUnitAddressByAccount(string $authorizationId, int $cusAccountId, array $request = []): ?array`

按账户 ID 查询地址。请求字段：`unitId`、`accountType`（`AccountType`）、`pageNum`、`pageSize`、`coinId`、`network`。返回 `PaginatedResponse<ProjectUnitAccountAddress>`：`records[]` 包含 `id`、`address`、`cusAccountId`、`treasuryUnitId`、`coinId`、`network`、`status`、`available`、`holdAmount`、`holdFrozen`、`balance`（如返回）、`createTime`、`updateTime` 等。

> 不同版本的 custody 对 `coinId` / `network`、`balanceGt` 等字段支持可能不同；PHP SDK 原样转发请求数组，不限制额外字段。

#### `getTreasuryUnitAddress(string $authorizationId, array $request): ?array`

按旧接口查询地址（`unitId`、`accountType`、`pageSize`、`pageNum`、`coinId`、`network`）。返回同 `PaginatedResponse<ProjectUnitAccountAddress>`。

> 新接入建议优先使用 `getUnitAddressByAccount`；旧上游接口可能已下线，此方法仅为与 Node SDK 保持一致而保留。

#### `createUnitAddress(string $authorizationId, array $request): ?array`

请求字段：`unitId*`（int）、`accountType*`（string）、`network*`（string）、`coinId*`（string）、`number*`（int，生成数量）。路径参数会按 JS `encodeURIComponent` 规则编码。返回 `AccountAddressVO[]`：`id`、`address`、`cusAccountId`、`coinId`、`network`、`status`、`balance` 等。

#### `createUnitAddressByAccount(string $authorizationId, int $cusAccountId, int $number): ?array`

按账户 ID 创建地址。返回 `AccountAddressVO[]`（上游 `data:null` 时返回 `null`）。

### 商户 / 用户 / Board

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

- 不传 `authorizationId`：使用 Basic 签名。
- 传入非空 `authorizationId`：使用 Resource 签名，网关据此解析 `belongToResourceKey`。

返回 `MerchantRegisterResult`：`ecode`、`vaultCode`、`authorizedId`（首次注册返回，可作为后续 `authorizationId`）、`resourceAccessKey`、`alreadyExists`、`merchant`（企业详情）。

#### `addUser(string $authorizationId, array $request): ?array`

请求字段：`email*`、`password*`，可选 `publicKey`、`ecode`、`role`（`MERCHANT_STAFF` / `MERCHANT_OWNER` / `MERCHANT_ADMIN` / `MERCHANT_FUND_OPERATOR` / `MERCHANT_ANYCALL_OPERATOR`）。返回 `ConsoleUser`：`id`、`username`、`email`、`pk`、`state`、`ecode`、`apiFlag`、`createTime`、`updateTime` 等。

#### `initBoard(string $authorizationId, array $request): ?array`

请求字段：`guardians*`（`string[]`）、`threshold*`（int），可选 `lang`、`note`。返回 `MerchantBoard`：`id`、`ecode`、`projectId`、`userInfos[]`（`{userId, userName, userEmail, publicKey}`）、`threshold`、`status`、`creatorUserId`、`createTime`、`updateTime`。

#### `updateBoard(string $authorizationId, array $request): ?array`

请求字段均可选：`guardians`、`threshold`、`businessId`、`lang`、`note`、`validUntilTime`（签名有效期，单位 **分钟**，custody 默认 1440）。返回 `WCCIPCmdAuditTask`（`taskId`、`state`、`signContent`、`signers`、`threshold` 等）。

### 币种 / 资金控制 / 白名单

#### `addCoins(string $authorizationId, array $request): ?array`

请求字段：`treasuryUnitId*`、`coinIds*`（`CoinInfo[]`），可选 `accountFundControls`（`AccountFundControl[]`：`{accountId, fundControls}`）、`note`。返回 `WCCIPCmdAuditTask[]`。

#### `updateFundControl(string $authorizationId, array $request): ?array`

请求字段：`cusAccountId*`、`treasuryUnitId*`、`fundControls*`（`FundControl[]`），可选 `businessId`、`note`。返回 `WCCIPCmdAuditTask`（`taskOperation: FUND_FLOW`）。

#### `updateWhitelist(string $authorizationId, array $request): ?array`

请求字段：`treasuryUnitId*`、`cusAccountId*`，可选 `addItems` / `removeItems`（`WhiteListCreateRequest[]`：`{network, address, alias?}`）、`allowListEnabled`、`businessId`、`lang`、`note`。返回 `WCCIPCmdAuditTask`（`taskOperation: SET_WHITE_LIST`）。

### 出金 / 归集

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
| `travelRule` | `{referenceId?, payload?}` | 旅行规则信息，`payload` 字段见 Node `TravelRulePayload` |

返回 `WCCIPCmdAuditTask`。

#### `listTransferOutOrders(string $authorizationId, array $options = []): ?array`

`$options` 为分页查询：`pageIndex`、`pageSize`、`sortFields`、`queryList`（`QueryCondition[]`）。返回 `PaginatedResponse<ProjectUnitTransferOutOrder>`：`records[]` 包含 `orderId`、`orderState`、`payToList`、`txId`、`totalAmount`、`taskId`、`createTime`、`updateTime` 等。

#### `listTransferInOrders(string $authorizationId, array $options = []): ?array`

`$options` 同上。返回 `PaginatedResponse<ProjectUnitTransferInOrder>`：`orderId`、`orderState`、`cpAddress`、`amount`、`txId`、`coinId`、`network` 等。

### 审批任务

#### `submitTask(string $authorizationId, string $taskId, array $request): void`

请求字段：`confirmed*`（bool）、`signatures`（`array<string, string[]>`，例如 `['guardian-pubkey' => ['sig1']]`）。无返回值。

#### `listTasks(string $authorizationId, array $options = []): ?array`

`$options` 可选字段：`pageNum`、`pageSize`、`businessId`、`taskType`（`orders` / `issues`）、`taskId`、`state`（如 `AUDITING`）。返回 `PaginatedResponse<WCCIPCmdAuditTask>`。

#### `getTaskDetail(string $authorizationId, array $query): ?array`

请求字段：`businessId*`、`taskType*`（`orders` / `issues`）。返回 `WCCIPCmdAuditTask[]`，**无分页包装**。

### 交易记录

以下方法均接收分页查询 `$options`（`pageIndex`、`pageSize`、`sortFields`、`queryList`）：

| 方法 | 返回 |
|------|------|
| `listActivities(string $authorizationId, array $options = []): ?array` | `PaginatedResponse<ProjectUnitActivity>`：`direction`、`status`、`travelRuleStatus`、`kytStatus`、`amount`、`orderId` 等 |
| `listFundRecords(string $authorizationId, array $options = []): ?array` | `PaginatedResponse<ProjectUnitFundRecord>`：`txType`、`direction`、`fromAddr`、`toAddr`、`amount`、`preBalance`、`postBalance`、`fee` 等 |
| `listUnitFundRecords(string $authorizationId, array $options = []): ?array` | `PaginatedResponse<ProjectUnitLedgerFundRecord>`：`txType`、`ledgerId`、`amount`、`preBalance`、`postBalance`、`fee` 等 |

---

## 回调验签

回调元数据在 HTTP Header，业务数据在请求体。SDK 提供 `onCallback()` 完成全部校验后再执行业务处理：

```php
$headers = [
    'X-App-Id' => $_SERVER['HTTP_X_APP_ID'] ?? '',
    'X-Timestamp' => $_SERVER['HTTP_X_TIMESTAMP'] ?? '',
    'X-Signature' => $_SERVER['HTTP_X_SIGNATURE'] ?? '',
    'X-Event' => $_SERVER['HTTP_X_EVENT'] ?? '',
];

$rawBody = file_get_contents('php://input') ?: '{}';
$body = json_decode($rawBody, true) ?? [];

try {
    $sdk->onCallback(
        ['headers' => $headers, 'body' => $body],
        function (array $payload, ?string $event): void {
            // 验签通过，处理业务逻辑
        }
    );
} catch (\CregisCdk\OpenPlatform\SDKException $e) {
    http_response_code(400);
    // $e->getErrorCode() === SDKErrorCode::SIGNATURE_INVALID
}
```

校验顺序（与 Node SDK 一致）：

1. `X-Signature` / `X-Timestamp` / `X-App-Id` 必须存在；
2. `X-App-Id` 必须等于配置中的 `appId`；
3. `X-Timestamp`（Unix **毫秒**）必须落在 `callbackTimestampToleranceMs` 时间窗内（默认 5 分钟，设为 `0` 关闭）；
4. 使用 HMAC-SHA256 校验签名；
5. 校验通过后调用回调，参数为 `($payload, $event)`；`X-Event` 缺失时 `$event` 为 `null`。

签名算法：

```text
无 event：HMAC-SHA256(appSecret, appId + "." + timestamp + "." + md5(sortedJSON(data)))
有 event：HMAC-SHA256(appSecret, appId + "." + event + "." + timestamp + "." + md5(sortedJSON(data)))
```

- `X-Signature` 可带 `sha256=` 前缀，SDK 会自动去除；
- 回调数据使用独立的排序规则（保留 `null` 属性，`null` 数组元素仍为 `null`），与请求签名的“丢弃 null”不同；
- 签名基于解析后的请求体，调用前**不要**修改 `body`（不要做类型转换、字段过滤、null 清除）。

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

`onCallback` 额外负责 appId 绑定与时间窗防重放，生产环境建议直接使用 `onCallback`。

---

## 错误处理

所有 SDK 错误、HTTP 错误、API 业务错误统一抛出 `CregisCdk\OpenPlatform\SDKException`（继承 `RuntimeException`）。

```php
use CregisCdk\OpenPlatform\SDKException;
use CregisCdk\OpenPlatform\SDKErrorCode;

try {
    $sdk->listUnitAccount($authorizationId, 80);
} catch (SDKException $e) {
    $e->getErrorCode();     // SDK 分类，如 CUSTODY_STATE_ERROR
    $e->errorCode;          // 同上（属性）
    $e->code;               // 同上（Node 风格属性访问）
    $e->getApiCode();       // 原始业务码，如 400030
    $e->apiCode;            // 同上
    $e->getTraceId();       // 网关 traceId
    $e->getHttpStatus();    // HTTP 状态码；网络错误为 0
    $e->getApiConstant();   // custody 常量，如 BOARD_NOT_EXIST
    $e->getConstant();      // 同上
    $e->getCategory();      // VALIDATION / AUTH / STATE / CAPACITY / INFRA
    $e->getApiMeaning();    // custody 英文含义
    $e->isCustodyError();   // 是否已登记的 custody 业务码
    $e->isRetryable();      // 是否适合直接重试
    $e->isCustodyErrorRetryable();
    $e->getDetails();       // ['traceId' => ..., 'apiCode' => ...]
}
```

辅助：

- `SDKException::isRetryableError($e)`：静态判断是否可重试。
- `CustodyErrors::isCustodyError($e)`：静态判断是否为 custody 业务错误。
- `CustodyErrors::info($code)` / `CustodyErrors::getInfo($code)`：查询 custody 业务码元数据。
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

## 自定义 HTTP Transport

默认使用 `CurlTransport`。测试或自定义网络层时，可实现 `HttpTransport` 并注入到 `CregisSDK` 或 `Config`：

```php
use CregisCdk\OpenPlatform\CregisSDK;
use CregisCdk\OpenPlatform\Config;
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

$sdk = new CregisSDK(
    new Config(
        baseUrl: 'http://localhost:1000',
        appId: '00000000-0000-4000-8000-000000000000',
        appSecret: 'test-app-secret',
    ),
    new FakeTransport()
);

// 或者通过 Config 的 transport 参数注入：
$sdk = new CregisSDK(new Config(
    baseUrl: 'http://localhost:1000',
    appId: '00000000-0000-4000-8000-000000000000',
    appSecret: 'test-app-secret',
    transport: new FakeTransport(),
));
```

`HttpRequest` 提供 `method`、`url`、`headers`、`body`（JSON 字符串）、`timeout`（秒）；`HttpResponse` 接收 `statusCode`、`body`、`headers`（可选，用于读取响应头）。

---

## 环境

| 环境 | `baseUrl` |
|------|-----------|
| 本地 | `http://127.0.0.1:1000` |
| SIT | `https://custody-sit.cregis.ae/openplatform` |
| 生产 | `https://custody.cregis.ae/openplatform` |

---

## 测试与 CI

无需 PHPUnit，也不需要网络：

```bash
php tests/run.php
```

测试覆盖：

- Basic / Resource 签名黄金向量（Node、Java SDK 一致性）及复杂嵌套排序、null 处理、空对象/空数组、中文/斜杠/emoji/U+2028 等 JSON 序列化；
- 回调签名生成与校验（合法、篡改、错误密钥、过期时间戳、自定义时间窗、关闭时间窗、appId 不匹配、缺失 Header）；
- `SDKException` 错误模型、网关业务码映射、35 个 custody 业务码常量/分类/可重试标记；
- 26 个业务接口的 URL、签名类型、请求体、签名计算、返回解包；
- 使用 `MockTransport` 的 HTTP 流程（响应 envelope、HTTP 状态错误、畸形 2xx、超时/网络异常、Transport 注入）。

CI（`.github/workflows/ci.yml`）在 PHP 8.1 / 8.2 / 8.3 / 8.4 上执行：

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 -P4 php -l
php tests/run.php
```

本地 lint：

```bash
find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

---

## 注意事项与已知差异

1. **`timeout` 单位为秒**：默认 `30`。Node SDK 使用毫秒（默认 `30000`）；本 SDK 面向 PHP/cURL 习惯，使用秒。
2. **`SDKException` 的错误码访问方式**：PHP 的 `Exception::getCode()` 是 `final` 且返回 `int`，无法重写为字符串分类。请使用：
   - `$e->getErrorCode()` / `$e->errorCode` / `$e->code`（Node 风格属性）读取 SDK 分类；
   - `$e->getApiCode()` 读取原始业务码；
   - `$e->getHttpStatus()` 读取 HTTP 状态；`$e->getTraceId()` 读取 traceId。
3. **`getCode()`** 仅在直接构造 `SDKException` 且 `errorCode` 为 int 时返回该数值；字符串分类时返回 `0`。
4. **空对象/空数组**：PHP 数组无法区分 `{}` 与 `[]`。请求根 `business` 强制为对象；嵌套空对象请使用 `new stdClass()`。回调 `body` 若来自 `json_decode($raw, true)`，嵌套空对象会变成空数组；对包含空对象的回调负载，可在调用 `onCallback` 时传入 `json_decode($raw, false)`（`stdClass`）以保留结构（回调参数类型支持 `array|object`）。
5. **`submitTask` 返回 `void`**：调用结果为 `null`，与 Node SDK 的 `Promise<void>` 一致。
6. **响应 `data: null`**：方法返回 `null`（`?array`），与 Node SDK 解包行为一致。
7. **`getTreasuryUnitAddress`**：为与 Node SDK 保持接口完整而保留；新接入建议使用 `getUnitAddressByAccount`。
8. **`registerMerchant` 的 `authorizationId`**：为空字符串或 `null` 时使用 Basic 签名；非空字符串使用 Resource 签名。
9. **回调时间窗**：默认 300000 毫秒（5 分钟），设为 `0` 可关闭；`onCallback` 的 `X-App-Id` 必须与配置一致。
10. **`redirectUri` 已废弃**：`getAuthorizationUrl` 不会发送 `redirectUri`，请使用 `callback`。

---

## License

MIT，详见 [LICENSE](LICENSE)。
