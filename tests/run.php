<?php

declare(strict_types=1);

use CregisCdk\OpenPlatform\CallbackService;
use CregisCdk\OpenPlatform\Config;
use CregisCdk\OpenPlatform\CregisCdkClient;
use CregisCdk\OpenPlatform\CurlTransport;
use CregisCdk\OpenPlatform\CustodyErrors;
use CregisCdk\OpenPlatform\HttpClient;
use CregisCdk\OpenPlatform\HttpRequest;
use CregisCdk\OpenPlatform\HttpResponse;
use CregisCdk\OpenPlatform\HttpTransport;
use CregisCdk\OpenPlatform\SDKErrorCode;
use CregisCdk\OpenPlatform\SDKException;
use CregisCdk\OpenPlatform\SdkInfo;
use CregisCdk\OpenPlatform\Signer;

// ---------------------------------------------------------------------------
// Zero-dependency autoloader (composer vendor/autoload is optional).
// ---------------------------------------------------------------------------
$composerAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}
spl_autoload_register(static function (string $class): void {
    $prefix = 'CregisCdk\\OpenPlatform\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relative) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// ---------------------------------------------------------------------------
// Minimal test runner + assertions
// ---------------------------------------------------------------------------
final class AssertionFailed extends RuntimeException
{
}

final class TestSuite
{
    private int $passed = 0;
    private int $failed = 0;

    /** @var list<array{name: string, error: Throwable}> */
    private array $failures = [];

    public function section(string $title): void
    {
        echo "\n== {$title} ==\n";
    }

    public function test(string $name, callable $fn): void
    {
        try {
            $fn();
            $this->passed++;
            echo "  PASS  {$name}\n";
        } catch (Throwable $e) {
            $this->failed++;
            $this->failures[] = ['name' => $name, 'error' => $e];
            echo "  FAIL  {$name}\n";
            echo '        ' . str_replace("\n", "\n        ", $e->getMessage()) . "\n";
            if (!$e instanceof AssertionFailed) {
                echo '        at ' . $e->getFile() . ':' . $e->getLine() . "\n";
            }
        }
    }

    public function summary(): int
    {
        $total = $this->passed + $this->failed;
        echo "\n----------------------------------------\n";
        echo "Tests: {$total}, Passed: {$this->passed}, Failed: {$this->failed}\n";
        if ($this->failures !== []) {
            echo "Failures:\n";
            foreach ($this->failures as $failure) {
                echo '  - ' . $failure['name'] . "\n";
            }
        }
        return $this->failed === 0 ? 0 : 1;
    }
}

/** @var TestSuite $suite */
$suite = new TestSuite();

function test(string $name, callable $fn): void
{
    global $suite;
    $suite->test($name, $fn);
}

function section(string $title): void
{
    global $suite;
    $suite->section($title);
}

function fail(string $message): never
{
    throw new AssertionFailed($message);
}

function exportValue(mixed $value): string
{
    if (is_string($value)) {
        return '"' . $value . '"';
    }
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if ($value === null) {
        return 'null';
    }
    if (is_array($value) || is_object($value)) {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $json === false ? gettype($value) : $json;
    }
    return (string) $value;
}

function assertTrue(bool $condition, string $message = ''): void
{
    if (!$condition) {
        fail($message !== '' ? $message : 'Expected true');
    }
}

function assertFalse(bool $condition, string $message = ''): void
{
    if ($condition) {
        fail($message !== '' ? $message : 'Expected false');
    }
}

function assertNull(mixed $value, string $message = ''): void
{
    if ($value !== null) {
        fail(($message !== '' ? $message . ': ' : '') . 'expected null, got ' . exportValue($value));
    }
}

function assertSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        fail(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . exportValue($expected) . ', got ' . exportValue($actual)
        );
    }
}

function assertNotSame(mixed $unexpected, mixed $actual, string $message = ''): void
{
    if ($unexpected === $actual) {
        fail(
            ($message !== '' ? $message . ': ' : '')
            . 'did not expect ' . exportValue($actual)
        );
    }
}

function assertInstanceOf(string $class, mixed $value, string $message = ''): void
{
    if (!$value instanceof $class) {
        fail(
            ($message !== '' ? $message . ': ' : '')
            . 'expected instance of ' . $class . ', got ' . get_debug_type($value)
        );
    }
}

function assertStringContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        fail(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . exportValue($haystack) . ' to contain ' . exportValue($needle)
        );
    }
}

function assertMatches(string $pattern, string $value, string $message = ''): void
{
    if (preg_match($pattern, $value) !== 1) {
        fail(
            ($message !== '' ? $message . ': ' : '')
            . 'expected ' . exportValue($value) . ' to match ' . $pattern
        );
    }
}

/**
 * Assert a callable throws an exception of the given class; optional checker
 * receives the exception.
 */
function assertThrows(string $class, callable $fn, ?callable $check = null, string $message = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            fail(
                ($message !== '' ? $message . ': ' : '')
                . 'expected ' . $class . ', got ' . get_class($e) . ': ' . $e->getMessage()
            );
        }
        if ($check !== null) {
            $check($e);
        }
        return $e;
    }
    fail(($message !== '' ? $message . ': ' : '') . 'expected ' . $class . ' to be thrown');
}

// ---------------------------------------------------------------------------
// Fixtures / helpers
// ---------------------------------------------------------------------------
const TEST_BASE_URL = 'https://custody-sit.example/openplatform';
const TEST_APP_ID = '00000000-0000-4000-8000-000000000000';
const TEST_APP_SECRET = 'test-app-secret';
const TEST_AUTHORIZATION_ID = '11111111-1111-4111-8111-111111111111';

/** @param array<string, mixed> $overrides */
function makeConfig(array $overrides = []): Config
{
    return new Config(
        $overrides['baseUrl'] ?? TEST_BASE_URL,
        $overrides['appId'] ?? TEST_APP_ID,
        $overrides['appSecret'] ?? TEST_APP_SECRET,
        $overrides['timeout'] ?? 30,
        $overrides['debug'] ?? false,
        $overrides['callbackTimestampToleranceMs'] ?? 300000,
        $overrides['transport'] ?? null,
    );
}

final class MockTransport implements HttpTransport
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var list<HttpResponse|Throwable> */
    private array $queue = [];

    /** @param list<HttpResponse|Throwable> $queue */
    public function __construct(array $queue = [])
    {
        $this->queue = $queue;
    }

    public function queue(HttpResponse|Throwable $response): self
    {
        $this->queue[] = $response;
        return $this;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        if ($this->queue === []) {
            throw new RuntimeException('MockTransport queue is empty');
        }
        $next = array_shift($this->queue);
        if ($next instanceof Throwable) {
            throw $next;
        }
        return $next;
    }

    public function lastRequest(): HttpRequest
    {
        if ($this->requests === []) {
            fail('No HTTP request was sent');
        }
        return $this->requests[count($this->requests) - 1];
    }
}

function jsonResponse(int $status, mixed $payload): HttpResponse
{
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) {
        fail('Failed to encode mock JSON response');
    }
    return new HttpResponse($status, $body);
}

/** @param array<string, mixed> $extra */
function okResponse(mixed $data = [], bool $includeData = true, int $status = 200, int $code = 0, ?string $traceId = 'trace-test', array $extra = []): HttpResponse
{
    $payload = ['code' => $code, 'message' => 'ok'];
    if ($includeData) {
        $payload['data'] = $data;
    }
    if ($traceId !== null) {
        $payload['traceId'] = $traceId;
    }
    foreach ($extra as $key => $value) {
        $payload[$key] = $value;
    }
    return jsonResponse($status, $payload);
}

/** @return array<string, mixed> */
function decodeBody(HttpRequest $request): array
{
    assertSame('POST', $request->method, 'request method');
    assertTrue($request->body !== null, 'request body must not be null');
    $decoded = json_decode((string) $request->body, true, 512, JSON_THROW_ON_ERROR);
    assertTrue(is_array($decoded), 'request body must be a JSON object');
    return $decoded;
}

function assertSdkHeaders(HttpRequest $request): void
{
    assertSame('application/json', $request->headers['Content-Type'] ?? null, 'Content-Type');
    assertSame('cregis-cdk/openplatform-php/0.2.0 (php)', $request->headers['User-Agent'] ?? null, 'User-Agent');
    assertSame('cregis-cdk/openplatform-php', $request->headers['X-SDK-Name'] ?? null, 'X-SDK-Name');
    assertSame('0.2.0', $request->headers['X-SDK-Version'] ?? null, 'X-SDK-Version');
    assertSame('php', $request->headers['X-SDK-Language'] ?? null, 'X-SDK-Language');
}

/** @param array<string, mixed> $body */
function assertResourceSignature(array $body, string $authorizationId, string $context = ''): void
{
    assertTrue(isset($body['basic']) && is_array($body['basic']), $context . ' basic');
    assertTrue(array_key_exists('business', $body), $context . ' business');
    $basic = $body['basic'];
    assertSame(TEST_APP_ID, $basic['appId'] ?? null, $context . ' appId');
    assertSame($authorizationId, $basic['authorizationId'] ?? null, $context . ' authorizationId');
    assertTrue(is_int($basic['timestamp'] ?? null), $context . ' timestamp');
    assertMatches('/^[A-Za-z0-9]{32}$/', (string) ($basic['nonce'] ?? ''), $context . ' nonce');
    $expected = Signer::calculateResourceSignature(
        TEST_APP_SECRET,
        TEST_APP_ID,
        $authorizationId,
        (int) $basic['timestamp'],
        (string) $basic['nonce'],
        $body['business']
    );
    assertSame($expected, $basic['signature'] ?? null, $context . ' resource signature');
}

/** @param array<string, mixed> $body */
function assertBasicSignature(array $body, string $context = ''): void
{
    $basic = $body['basic'] ?? null;
    assertTrue(is_array($basic), $context . ' basic');
    assertSame(TEST_APP_ID, $basic['appId'] ?? null, $context . ' appId');
    assertFalse(array_key_exists('authorizationId', $basic), $context . ' must not carry authorizationId');
    $expected = Signer::calculateBasicSignature(
        TEST_APP_SECRET,
        TEST_APP_ID,
        (int) $basic['timestamp'],
        (string) $basic['nonce'],
        $body['business']
    );
    assertSame($expected, $basic['signature'] ?? null, $context . ' basic signature');
}

/**
 * Invoke a business method against a fresh mock transport and capture the
 * request. The mock returns `{"endpoint": <name>}` as `data`.
 *
 * @return array{request: HttpRequest, result: mixed}
 */
function captureBusinessCall(string $name, callable $invoke): array
{
    $transport = new MockTransport([okResponse(['endpoint' => $name])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $result = $invoke($sdk);
    return ['request' => $transport->lastRequest(), 'result' => $result];
}

// ---------------------------------------------------------------------------
// 1. Config / SDK info
// ---------------------------------------------------------------------------
section('Config and SDK identification');

test('SdkInfo constants and User-Agent', function (): void {
    assertSame('cregis-cdk/openplatform-php', SdkInfo::NAME);
    assertSame('0.2.0', SdkInfo::VERSION);
    assertSame('php', SdkInfo::LANGUAGE);
    assertSame('cregis-cdk/openplatform-php/0.2.0 (php)', SdkInfo::userAgent());
});

test('Config defaults and safe getConfig (never exposes appSecret)', function (): void {
    $sdk = new CregisCdkClient(makeConfig(['timeout' => 5000, 'debug' => true]));
    $config = $sdk->getConfig();
    assertSame([
        'baseUrl' => TEST_BASE_URL,
        'appId' => TEST_APP_ID,
        'timeout' => 5000,
        'debug' => true,
    ], $config);
    assertFalse(array_key_exists('appSecret', $config));
    assertFalse(str_contains((string) json_encode($config), TEST_APP_SECRET));

    $default = makeConfig();
    assertSame(30, $default->timeout);
    assertSame(false, $default->debug);
    assertSame(300000, $default->callbackTimestampToleranceMs);
    assertSame(30, makeConfig(['timeout' => 0])->timeout, 'timeout 0 falls back to default');
});

test('Config validation errors match Node error codes', function (): void {
    $cases = [
        ['baseUrl' => '', 'code' => SDKErrorCode::CONFIG_MISSING_BASE_URL, 'needle' => 'baseUrl'],
        ['appId' => '', 'code' => SDKErrorCode::CONFIG_MISSING_APP_ID, 'needle' => 'appId'],
        ['appId' => 'not-a-uuid', 'code' => SDKErrorCode::CONFIG_INVALID_APP_ID, 'needle' => 'UUID'],
        ['appSecret' => '', 'code' => SDKErrorCode::CONFIG_MISSING_APP_SECRET, 'needle' => 'appSecret'],
    ];
    foreach ($cases as $case) {
        $check = function (SDKException $e) use ($case): void {
            assertSame($case['code'], $e->getErrorCode());
            assertStringContains($case['needle'], $e->getMessage());
            assertNull($e->getHttpStatus());
        };
        assertThrows(SDKException::class, function () use ($case): void {
            $overrides = $case;
            unset($overrides['code'], $overrides['needle']);
            makeConfig($overrides);
        }, $check, 'config error ' . $case['code']);
    }
});

// ---------------------------------------------------------------------------
// 2. Signing
// ---------------------------------------------------------------------------
section('Signing utilities and vectors');

test('md5, nonce, timestamp, UUID and timestamp tolerance helpers', function (): void {
    assertSame('99914b932bd37a50b983c5e7c90ae93b', Signer::md5('{}'));
    assertSame('a7353f7cddce808de0032747a0b7be50', Signer::md5('{"key":"value"}'));

    $nonce = Signer::generateNonce();
    assertMatches('/^[A-Za-z0-9]{32}$/', $nonce);
    assertMatches('/^[A-Za-z0-9]{16}$/', Signer::generateNonce(16));
    assertNotSame($nonce, Signer::generateNonce(), 'nonces should differ');

    $ts = Signer::getTimestamp();
    assertTrue(abs($ts - time()) <= 1, 'timestamp should be Unix seconds');

    assertTrue(Signer::isValidUUID(TEST_APP_ID));
    assertFalse(Signer::isValidUUID('not-a-uuid'));
    assertFalse(Signer::isValidUUID(''));
    assertFalse(Signer::isValidUUID('00000000-0000-0000-8000-000000000000'), 'version nibble invalid');

    $now = Signer::getTimestamp();
    assertTrue(Signer::isTimestampValid($now));
    assertTrue(Signer::isTimestampValid($now - 300));
    assertFalse(Signer::isTimestampValid($now - 301));

    assertSame('basic', Signer::TYPE_BASIC);
    assertSame('resource', Signer::TYPE_RESOURCE);
});

test('Basic and Resource golden signatures match Node SDK', function (): void {
    $timestamp = 1742947200;
    $nonce = 'abc123def456';
    $business = ['key' => 'value'];

    $basic = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, $business);
    $resource = Signer::calculateResourceSignature(
        TEST_APP_SECRET,
        TEST_APP_ID,
        TEST_AUTHORIZATION_ID,
        $timestamp,
        $nonce,
        $business
    );

    assertSame('ef2f001fc1afbd56b4008bef79bda694', $basic);
    assertSame('68002763ce9a8b5ca6f5a2d9199056d6', $resource);
    assertNotSame($basic, $resource);
    assertSame($basic, Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, $business));

    $info = Signer::buildBasicInfo(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, $business);
    assertSame(TEST_APP_ID, $info['appId']);
    assertSame($timestamp, $info['timestamp']);
    assertSame($nonce, $info['nonce']);
    assertSame($basic, $info['signature']);

    $resourceInfo = Signer::buildBasicInfoWithAuthorization(
        TEST_APP_SECRET,
        TEST_APP_ID,
        TEST_AUTHORIZATION_ID,
        $timestamp,
        $nonce,
        $business
    );
    assertSame(TEST_AUTHORIZATION_ID, $resourceInfo['authorizationId']);
    assertSame($resource, $resourceInfo['signature']);
});

test('Java SDK golden signatures are also reproduced', function (): void {
    $appId = '550e8400-e29b-41d4-a716-446655440000';
    $secret = 'test-secret-key';
    $auth = '123e4567-e89b-12d3-a456-426614174000';
    $timestamp = 1742947200;
    $nonce = 'abc123def456';
    $business = ['key' => 'value'];

    assertSame(
        '41efb76d9da6762a71fa4e74b9b19065',
        Signer::calculateBasicSignature($secret, $appId, $timestamp, $nonce, $business)
    );
    assertSame(
        '6d9a8bf996f20f28c870f76c1394fdb6',
        Signer::calculateResourceSignature($secret, $appId, $auth, $timestamp, $nonce, $business)
    );
});

test('empty business / null root serialize as {} and match Node signatures', function (): void {
    $timestamp = 1742947200;
    $nonce = 'abc123def456';

    assertSame('{}', Signer::serializeWithSortedKeys([]));
    assertSame('{}', Signer::serializeWithSortedKeys(null));

    assertSame(
        '11f5841b8eb4f208434e765342afe9e6',
        Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, [])
    );
    assertSame(
        'dd5b79dac46baffa14d7509c210cb552',
        Signer::calculateResourceSignature(
            TEST_APP_SECRET,
            TEST_APP_ID,
            TEST_AUTHORIZATION_ID,
            $timestamp,
            $nonce,
            []
        )
    );
});

test('sorting is order-independent and recursively sorts objects inside arrays', function (): void {
    $timestamp = 1742947200;
    $nonce = 'abc123def456';

    $a = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, ['a' => 1, 'b' => 2]);
    $b = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, ['b' => 2, 'a' => 1]);
    assertSame($a, $b);
    assertSame('5d9577282e915ff2a479acec9045c55a', $a);

    $nestedA = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, [
        'coinIds' => [['coinId' => 'CLCC', 'network' => 'ethereum-sepolia']],
        'primaryManager' => [['unitId' => 1, 'coinId' => 'CLCC']],
    ]);
    $nestedB = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, [
        'primaryManager' => [['coinId' => 'CLCC', 'unitId' => 1]],
        'coinIds' => [['network' => 'ethereum-sepolia', 'coinId' => 'CLCC']],
    ]);
    assertSame($nestedA, $nestedB);
    assertSame('49395423222ac27f16f1ca2df539a78f', $nestedA);
    assertSame(
        'b4aec2a6ff393f5686d861bc0d09d5e5',
        Signer::calculateResourceSignature(
            TEST_APP_SECRET,
            TEST_APP_ID,
            TEST_AUTHORIZATION_ID,
            $timestamp,
            $nonce,
            [
                'coinIds' => [['coinId' => 'CLCC', 'network' => 'ethereum-sepolia']],
                'primaryManager' => [['unitId' => 1, 'coinId' => 'CLCC']],
            ]
        )
    );

    // Array element order is meaningful.
    $itemsA = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, [
        'items' => [['i' => 1], ['i' => 2]],
    ]);
    $itemsB = Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $nonce, [
        'items' => [['i' => 2], ['i' => 1]],
    ]);
    assertSame('584f4ab0174d8de271f26ecaeded35ce', $itemsA);
    assertNotSame($itemsA, $itemsB);
});

test('null handling: object nulls dropped, array nulls -> {}, empty object vs array', function (): void {
    $value = [
        'z' => null,
        'emptyObj' => new stdClass(),
        'emptyArr' => [],
        'nestedNull' => ['x' => null, 'y' => 1],
        'arr' => [null, ['z' => 1, 'a' => 2], []],
    ];
    $expected = '{"arr":[{},{"a":2,"z":1},[]],"emptyArr":[],"emptyObj":{},"nestedNull":{"y":1}}';
    assertSame($expected, Signer::serializeWithSortedKeys($value));

    $sorted = Signer::sortKeys(['b' => null, 'a' => [null]], true);
    assertTrue($sorted instanceof stdClass);
    assertSame('{"a":[{}]}', Signer::encodeJson($sorted));
});

test('JSON encoding matches JS JSON.stringify (unicode, slash, emoji, U+2028/U+2029)', function (): void {
    $complex = [
        'z' => '中文/斜杠',
        'a' => [1, ['b' => 2, 'a' => 1]],
        'nested' => ['y' => null, 'x' => 'a/b', 'inner' => ['k' => '值', 'p' => null]],
        'emptyArr' => [],
        'emptyObj' => new stdClass(),
        'nul' => null,
        'arrNull' => [null, ['b' => 2, 'a' => 1], [['d' => 4, 'c' => 3]], []],
        'special' => "quote\" back\\ newline\n tab\t</script>",
        'line' => "before\u{2028}after\u{2029}end",
        'emoji' => '😀',
        'bool' => true,
        'num' => 1.5,
    ];

    $json = Signer::serializeWithSortedKeys($complex);
    $expected = '{"a":[1,{"a":1,"b":2}],"arrNull":[{},{"a":1,"b":2},[{"c":3,"d":4}],[]],"bool":true,'
        . '"emoji":"😀","emptyArr":[],"emptyObj":{},"line":"before' . "\u{2028}" . 'after' . "\u{2029}" . 'end",'
        . '"nested":{"inner":{"k":"值"},"x":"a/b"},"num":1.5,'
        . '"special":"quote\" back\\\\ newline\n tab\t</script>","z":"中文/斜杠"}';
    assertSame($expected, $json);
    assertSame('70cfc8513fad6f63b158f9603eb1dc1f', Signer::md5($json));

    assertSame(
        '1194e3b1b14595d4670e4d32378be19a',
        Signer::calculateBasicSignature(TEST_APP_SECRET, TEST_APP_ID, 1742947200, 'abc123def456', $complex)
    );
    assertSame(
        'e16870be1df2ba2b041b65706236d5e2',
        Signer::calculateResourceSignature(
            TEST_APP_SECRET,
            TEST_APP_ID,
            TEST_AUTHORIZATION_ID,
            1742947200,
            'abc123def456',
            $complex
        )
    );
});

test('object key ordering matches JS UTF-16 code unit sort', function (): void {
    $value = [
        "\u{E000}" => 4,
        '😀' => 3,
        '中' => 2,
        'a' => 1,
    ];
    // JS default sort(): "a" < "中" < "😀" (D83D DE00) < U+E000.
    assertSame('{"a":1,"中":2,"😀":3,"' . "\u{E000}" . '":4}', Signer::serializeWithSortedKeys($value));
});

test('encodeURIComponent matches JS for path segments', function (): void {
    assertSame('TRC20', Signer::encodeURIComponent('TRC20'));
    assertSame("A%20B%2F%E4%B8%AD%E6%96%87!*'()~-._", Signer::encodeURIComponent("A B/中文!*'()~-._"));
});

// ---------------------------------------------------------------------------
// 3. Callback service and onCallback
// ---------------------------------------------------------------------------
section('Callback verification');

test('CallbackService.buildSignature matches Node vectors', function (): void {
    $service = new CallbackService();
    $timestamp = '1713600000000';

    assertSame(
        '1418db42445cf53606fb05baacec486621429de735625512317d0f73243672bc',
        $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp)
    );
    assertSame(
        'a659d13486dfc8c85498c6cb071cba7f222ebbd3d2dadfdb96e4706055ed6ec6',
        $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, 'transaction.completed')
    );
    assertSame(
        '4bda12fd307c9af58791d4ea8c1393429d83fef6b3f9e4632c6a61ad3179a126',
        $service->buildSignature(
            TEST_APP_SECRET,
            TEST_APP_ID,
            $timestamp,
            'transaction.completed',
            ['taskId' => 'T-1', 'amount' => '100']
        )
    );
});

test('CallbackService complex data keeps null properties and matches Node', function (): void {
    $service = new CallbackService();
    $data = [
        'z' => '中文/斜杠',
        'a' => [null, ['b' => 2, 'a' => 1]],
        'emptyArr' => [],
        'emptyObj' => new stdClass(),
        'nul' => null,
        'nested' => ['y' => null, 'x' => 'a/b'],
    ];
    assertSame(
        '5f1afb38775703c233a810518db76c3dd534bfb4fc0ac57c705b22adbba4b69f',
        $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, '1713600000000', 'authorization.created', $data)
    );
});

test('CallbackService verifies valid signatures and rejects tampering/wrong secret', function (): void {
    $service = new CallbackService();
    $data = ['taskId' => 'T-1', 'amount' => '100'];
    $timestamp = '1713600000000';
    $event = 'transaction.completed';

    $sigNoEvent = $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp);
    assertTrue($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'timestamp' => $timestamp,
        'signature' => $sigNoEvent,
    ]), 'no event/data');

    $sigEvent = $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $event);
    assertTrue($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'event' => $event,
        'timestamp' => $timestamp,
        'signature' => $sigEvent,
    ]), 'with event');

    $sigData = $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, $event, $data);
    assertTrue($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'event' => $event,
        'timestamp' => $timestamp,
        'signature' => $sigData,
        'data' => $data,
    ]), 'with event + data');

    assertFalse($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'event' => $event,
        'timestamp' => $timestamp,
        'signature' => $sigData,
        'data' => ['taskId' => 'T-1', 'amount' => '999'],
    ]), 'tampered data');

    assertFalse($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'timestamp' => $timestamp,
        'signature' => 'invalid-signature-hex',
    ]), 'invalid signature');

    $wrongSecret = $service->buildSignature('wrong-secret', TEST_APP_ID, $timestamp);
    assertFalse($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'timestamp' => $timestamp,
        'signature' => $wrongSecret,
    ]), 'wrong secret');

    assertFalse($service->verifySignature([
        'appSecret' => TEST_APP_SECRET,
        'appId' => TEST_APP_ID,
        'timestamp' => $timestamp,
    ]), 'missing signature');

    // Data digest key order is irrelevant.
    $ordered = $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, null, ['a' => 1, 'b' => 2]);
    $reordered = $service->buildSignature(TEST_APP_SECRET, TEST_APP_ID, $timestamp, null, ['b' => 2, 'a' => 1]);
    assertSame($ordered, $reordered);
});

function nowMs(): string
{
    return (string) (int) floor(microtime(true) * 1000);
}

/**
 * @param array<string, mixed> $data
 * @return array{headers: array<string, string>, body: array<string, mixed>}
 */
function callbackRequest(
    array $data,
    ?string $event = null,
    ?string $timestamp = null,
    ?string $signature = null,
    string $appId = TEST_APP_ID,
    bool $withPrefix = true
): array {
    $ts = $timestamp ?? nowMs();
    if ($signature === null) {
        $signature = (new CallbackService())->buildSignature(
            TEST_APP_SECRET,
            $appId,
            $ts,
            $event,
            $data
        );
    }
    $headers = [
        'x-app-id' => $appId,
        'x-timestamp' => $ts,
        'x-signature' => ($withPrefix ? 'sha256=' : '') . $signature,
    ];
    if ($event !== null) {
        $headers['x-event'] = $event;
    }
    return ['headers' => $headers, 'body' => $data];
}

test('onCallback accepts a valid callback and passes payload + event', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $data = ['unitId' => 123, 'orderId' => 'ORD-001'];
    $event = 'transaction.completed';

    $seenData = null;
    $seenEvent = 'sentinel';
    $sdk->onCallback(callbackRequest($data, $event), function ($payload, $eventName) use (&$seenData, &$seenEvent): void {
        $seenData = $payload;
        $seenEvent = $eventName;
    });
    assertSame($data, $seenData);
    assertSame($event, $seenEvent);

    $seenEvent = 'sentinel';
    $sdk->onCallback(callbackRequest($data), function ($payload, $eventName) use (&$seenEvent): void {
        $seenEvent = $eventName;
    });
    assertNull($seenEvent, 'missing X-Event passes null');
});

test('onCallback accepts uppercase headers, no sha256 prefix, and sha256= prefix', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $data = ['unitId' => 1];

    $request = callbackRequest($data, null, null, null, TEST_APP_ID, false);
    $request['headers'] = [
        'X-App-Id' => $request['headers']['x-app-id'],
        'X-Timestamp' => $request['headers']['x-timestamp'],
        'X-Signature' => $request['headers']['x-signature'],
    ];
    $called = false;
    $sdk->onCallback($request, function () use (&$called): void {
        $called = true;
    });
    assertTrue($called, 'callback should be invoked');
});

test('onCallback rejects missing required headers', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $baseHeaders = [
        'x-app-id' => TEST_APP_ID,
        'x-timestamp' => nowMs(),
        'x-signature' => 'sha256=some',
    ];
    foreach (['x-app-id', 'x-timestamp', 'x-signature'] as $missing) {
        $headers = $baseHeaders;
        unset($headers[$missing]);
        assertThrows(SDKException::class, function () use ($sdk, $headers): void {
            $sdk->onCallback(['headers' => $headers, 'body' => []], static function (): void {
            });
        }, function (SDKException $e): void {
            assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
            assertStringContains('Missing required', $e->getMessage());
        }, 'missing ' . $missing);
    }
});

test('onCallback rejects foreign appId and reports appId message', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $otherAppId = '22222222-2222-4222-8222-222222222222';
    $request = callbackRequest(['unitId' => 1], null, null, null, $otherAppId);
    $called = false;
    $e = assertThrows(SDKException::class, function () use ($sdk, $request, &$called): void {
        $sdk->onCallback($request, function () use (&$called): void {
            $called = true;
        });
    });
    assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
    assertStringContains('appId', $e->getMessage());
    assertFalse($called);
});

test('onCallback enforces timestamp replay window, custom tolerance and disabled window', function (): void {
    $data = ['unitId' => 1];

    // 10 minutes old -> rejected by default 5 minute window.
    $staleTs = (string) ((int) floor(microtime(true) * 1000) - 10 * 60 * 1000);
    $staleRequest = callbackRequest($data, null, $staleTs);
    $sdk = new CregisCdkClient(makeConfig());
    $e = assertThrows(SDKException::class, function () use ($sdk, $staleRequest): void {
        $sdk->onCallback($staleRequest, static function (): void {
        });
    });
    assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
    assertStringContains('timestamp', $e->getMessage());

    // Custom 15 minute tolerance accepts it.
    $sdkWide = new CregisCdkClient(makeConfig(['callbackTimestampToleranceMs' => 15 * 60 * 1000]));
    $called = false;
    $sdkWide->onCallback($staleRequest, function () use (&$called): void {
        $called = true;
    });
    assertTrue($called);

    // tolerance 0 disables the window.
    $oldTs = (string) ((int) floor(microtime(true) * 1000) - 24 * 60 * 60 * 1000);
    $oldRequest = callbackRequest($data, null, $oldTs);
    $sdkNoWindow = new CregisCdkClient(makeConfig(['callbackTimestampToleranceMs' => 0]));
    $called = false;
    $sdkNoWindow->onCallback($oldRequest, function () use (&$called): void {
        $called = true;
    });
    assertTrue($called);

    // Non-numeric timestamp is rejected when the window is enabled.
    $badTsRequest = callbackRequest($data, null, 'not-a-number');
    assertThrows(SDKException::class, function () use ($sdk, $badTsRequest): void {
        $sdk->onCallback($badTsRequest, static function (): void {
        });
    }, function (SDKException $e): void {
        assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
        assertStringContains('timestamp', $e->getMessage());
    });
});

test('onCallback rejects tampered body and invalid signatures', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $ts = nowMs();
    $signature = (new CallbackService())->buildSignature(
        TEST_APP_SECRET,
        TEST_APP_ID,
        $ts,
        null,
        ['taskId' => 'TSK-001']
    );
    $request = [
        'headers' => [
            'x-app-id' => TEST_APP_ID,
            'x-timestamp' => $ts,
            'x-signature' => 'sha256=' . $signature,
        ],
        'body' => ['taskId' => 'TSK-999'],
    ];
    $called = false;
    $e = assertThrows(SDKException::class, function () use ($sdk, $request, &$called): void {
        $sdk->onCallback($request, function () use (&$called): void {
            $called = true;
        });
    });
    assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
    assertStringContains('Invalid callback signature', $e->getMessage());
    assertFalse($called);

    $invalid = callbackRequest(['unitId' => 1], null, null, 'invalid');
    assertThrows(SDKException::class, function () use ($sdk, $invalid): void {
        $sdk->onCallback($invalid, static function (): void {
        });
    }, function (SDKException $e): void {
        assertSame(SDKErrorCode::SIGNATURE_INVALID, $e->getErrorCode());
    });
});

// ---------------------------------------------------------------------------
// 4. Error model
// ---------------------------------------------------------------------------
section('Error model and custody error mapping');

test('SDKException exposes code/API code/trace/HTTP status and retryable helpers', function (): void {
    $err = new SDKException(SDKErrorCode::API_ERROR, 'boom', 500, ['traceId' => 't1']);
    assertSame('SDKException', $err->__get('name'));
    assertSame(SDKErrorCode::API_ERROR, $err->errorCode);
    assertSame(SDKErrorCode::API_ERROR, $err->getErrorCode());
    assertSame(SDKErrorCode::API_ERROR, $err->code);
    assertSame('boom', $err->getMessage());
    assertSame(500, $err->httpStatus);
    assertSame(500, $err->getHttpStatus());
    assertSame('t1', $err->traceId);
    assertSame('t1', $err->getTraceId());
    assertNull($err->apiCode);
    assertSame(['traceId' => 't1'], $err->details);
    assertTrue($err->isRetryable());
    assertTrue(SDKException::isRetryableError($err));
    assertFalse($err->isCustodyError());
    assertInstanceOf(RuntimeException::class, $err);

    $bad = new SDKException(SDKErrorCode::API_ERROR, 'bad', 400);
    assertFalse($bad->isRetryable());

    $timeout = new SDKException(SDKErrorCode::HTTP_TIMEOUT, 'Request timeout', 408);
    assertTrue($timeout->isRetryable());
    $timeoutNoStatus = new SDKException(SDKErrorCode::HTTP_TIMEOUT, 'timeout');
    assertTrue($timeoutNoStatus->isRetryable());

    $array = $err->toArray();
    assertSame(SDKErrorCode::API_ERROR, $array['code']);
    assertSame('SDKException', $array['name']);
    assertSame(500, $array['httpStatus']);
    assertSame(true, $array['isRetryable']);
    $decoded = json_decode($err->toJson(), true);
    assertSame('SDKException', $decoded['name']);
    assertSame('boom', $decoded['message']);
});

test('gateway business codes map to SDK classifications', function (): void {
    $err = SDKException::fromApiResponse(40001, 'missing unitId', 400, 'trace-9');
    assertSame(SDKErrorCode::VALIDATION_MISSING_REQUIRED, $err->getErrorCode());
    assertSame('Missing required parameter: missing unitId', $err->getMessage());
    assertSame(40001, $err->getApiCode());
    assertSame('trace-9', $err->getTraceId());
    assertSame(400, $err->getHttpStatus());
    assertSame(['traceId' => 'trace-9', 'apiCode' => 40001], $err->getDetails());
    assertNull($err->getApiConstant());
    assertFalse($err->isRetryable());

    assertSame(SDKErrorCode::VALIDATION_INVALID_FORMAT, SDKException::fromApiResponse(40002, 'x', 400)->getErrorCode());
    foreach ([40101, 40102, 40103, 40104, 40105, 40106, 40107] as $code) {
        assertSame(SDKErrorCode::API_UNAUTHORIZED, SDKException::fromApiResponse($code, 'x', 401)->getErrorCode());
    }
    assertSame(SDKErrorCode::API_FORBIDDEN, SDKException::fromApiResponse(40301, 'x', 403)->getErrorCode());
    assertSame(SDKErrorCode::API_NOT_FOUND, SDKException::fromApiResponse(40401, 'x', 404)->getErrorCode());
    foreach ([40901, 40902] as $code) {
        assertSame(SDKErrorCode::API_CONFLICT, SDKException::fromApiResponse($code, 'x', 409)->getErrorCode());
    }
    $rate = SDKException::fromApiResponse(42901, 'slow down', 429);
    assertSame(SDKErrorCode::API_RATE_LIMITED, $rate->getErrorCode());
    assertStringContains('Rate limit exceeded: slow down', $rate->getMessage());
    assertTrue($rate->isRetryable());

    $gateway500 = SDKException::fromApiResponse(500, 'Request failed with status code 502', 500);
    assertSame(SDKErrorCode::API_SERVER_ERROR, $gateway500->getErrorCode());
    assertStringContains('Upstream failure', $gateway500->getMessage());
    assertNull($gateway500->getApiConstant());
    assertTrue($gateway500->isRetryable());

    assertSame(SDKErrorCode::API_SERVER_ERROR, SDKException::fromApiResponse(50001, 'x', 500)->getErrorCode());
    assertSame(SDKErrorCode::API_SERVER_ERROR, SDKException::fromApiResponse(50301, 'x', 503)->getErrorCode());

    $unknown = SDKException::fromApiResponse(45000, 'custom', 400, 't');
    assertSame(SDKErrorCode::API_ERROR, $unknown->getErrorCode());
    assertStringContains('[45000]', $unknown->getMessage());
});

test('custody codes map to categories, constants and retryable flags', function (): void {
    $err = SDKException::fromApiResponse(400030, 'BOARD_NOT_EXIST', 200, 't');
    assertSame(SDKErrorCode::CUSTODY_STATE_ERROR, $err->getErrorCode());
    assertSame(400030, $err->getApiCode());
    assertSame('BOARD_NOT_EXIST', $err->getApiConstant());
    assertSame('BOARD_NOT_EXIST', $err->getConstant());
    assertSame('STATE', $err->getCategory());
    assertStringContains('BOARD_NOT_EXIST', $err->getMessage());
    assertStringContains('Custody error [400030]', $err->getMessage());
    assertFalse($err->isRetryable());
    assertTrue($err->isCustodyError());
    assertTrue(CustodyErrors::isCustodyError($err));
    assertTrue($err->getCustodyErrorInfo() !== null);
    assertSame('BOARD_NOT_EXIST', $err->getCustodyErrorInfo()['constant']);

    $acct = SDKException::fromApiResponse(400006, 'ACCOUNT_NOT_EXIST', 200);
    assertSame(SDKErrorCode::CUSTODY_STATE_ERROR, $acct->getErrorCode());
    assertStringContains('does not belong to this company', $acct->getMessage());
    assertStringContains('账户不存在', (string) CustodyErrors::info(400006)['meaningZh']);

    $resource = SDKException::fromApiResponse(400103, 'THIRD_PARTY_RESOURCE_KEY_NOT_EXISTS', 200);
    assertSame(SDKErrorCode::CUSTODY_RESOURCE_NOT_EXISTS, $resource->getErrorCode());
    assertSame('AUTH', $resource->getCategory());

    foreach ([300004, 400440] as $code) {
        assertSame(SDKErrorCode::CUSTODY_INSUFFICIENT_FUNDS, SDKException::fromApiResponse($code, 'X', 200)->getErrorCode());
    }

    $validation = SDKException::fromApiResponse(400216, 'NETWORK_NOT_SUPPORT', 200);
    assertSame(SDKErrorCode::CUSTODY_VALIDATION_ERROR, $validation->getErrorCode());
    $validation2 = SDKException::fromApiResponse(120042, 'ONLY_ACQUIRING_ACCOUNT_ALLOWED', 200);
    assertSame(SDKErrorCode::CUSTODY_VALIDATION_ERROR, $validation2->getErrorCode());

    $infra = SDKException::fromApiResponse(400441, 'ADDRESS_BALANCE_CHECK_FAILED', 200);
    assertSame(SDKErrorCode::CUSTODY_BUSINESS_ERROR, $infra->getErrorCode());
    assertSame('INFRA', $infra->getCategory());
    assertTrue($infra->isRetryable());
    assertTrue($infra->isCustodyErrorRetryable());
    assertTrue(CustodyErrors::isCustodyError($infra));
    assertTrue(SDKException::isRetryableError($infra));

    $custom = SDKException::fromApiResponse(400030, 'custom reason', 200);
    assertStringContains('Custody error [400030] BOARD_NOT_EXIST: custom reason', $custom->getMessage());

    assertFalse(CustodyErrors::isCustodyError(SDKException::fromApiResponse(40102, 'x', 401)));
    assertFalse(CustodyErrors::isCustodyError(new RuntimeException('x')));
    assertNull(CustodyErrors::info(999999));
    assertNull(CustodyErrors::constantName(999999));
});

test('custody error registry is complete and consistent', function (): void {
    $codes = CustodyErrors::codes();
    assertSame(35, count($codes), 'custody error count');
    foreach ($codes as $code) {
        $info = CustodyErrors::info($code);
        assertTrue($info !== null, 'info for ' . $code);
        assertSame($info['constant'], CustodyErrors::constantName($code));
        assertTrue($info['meaning'] !== '');
        assertTrue($info['meaningZh'] !== '');
        assertTrue(in_array($info['category'], ['VALIDATION', 'AUTH', 'STATE', 'CAPACITY', 'INFRA'], true));
        assertTrue(is_bool($info['retryable']));
    }
    foreach (['treasury-payout', 'board-init', 'merchant-register'] as $route) {
        assertTrue(isset(CustodyErrors::ROUTES[$route]), 'route ' . $route);
    }
    assertTrue(in_array(CustodyErrors::ACCOUNT_BALANCE_NOT_ENOUGH, CustodyErrors::ROUTES['treasury-payout'], true));
    assertTrue(in_array(CustodyErrors::SIGNER_NOT_EXIST_OR_NOT_ENOUGH, CustodyErrors::ROUTES['board-init'], true));
});

test('SDKErrorCode has a message for every code', function (): void {
    $reflection = new ReflectionClass(SDKErrorCode::class);
    $messages = SDKErrorCode::messages();
    foreach ($reflection->getConstants() as $name => $value) {
        assertTrue(isset($messages[$value]), 'missing message for ' . $name);
    }
    assertSame('API request failed', SDKErrorCode::messageFor(SDKErrorCode::API_ERROR));
    assertNull(SDKErrorCode::messageFor(123));
});

// ---------------------------------------------------------------------------
// 5. HTTP flows via mock transport
// ---------------------------------------------------------------------------
section('HTTP flows (mock transport)');

test('HTTP headers, timeout, URL joining and Basic Authorization are sent', function (): void {
    $transport = new MockTransport([okResponse(['authorizeUrl' => 'https://auth.example/x', 'expiresIn' => 7200])]);
    $sdk = new CregisCdkClient(makeConfig(['baseUrl' => TEST_BASE_URL . '/', 'timeout' => 5]), $transport);
    $result = $sdk->getAuthorizationUrl(['state' => 's', 'callback' => 'cb', 'token' => 'tk']);

    assertSame(['authorizeUrl' => 'https://auth.example/x', 'expiresIn' => 7200], $result);
    $request = $transport->lastRequest();
    assertSame('POST', $request->method);
    assertSame(TEST_BASE_URL . '/api/thirdparty/oauth/authorizeUrl', $request->url);
    assertSame(5, $request->timeout);
    assertSdkHeaders($request);
    $body = decodeBody($request);
    assertSame(['state' => 's', 'callback' => 'cb', 'token' => 'tk'], $body['business']);
    assertBasicSignature($body, 'getAuthorizationUrl');
});

test('registerMerchant uses Basic signing by default and Resource when authorizationId is given', function (): void {
    $req = ['legalName' => 'Acme', 'appId' => TEST_APP_ID];

    $transport = new MockTransport([okResponse(['alreadyExists' => false])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $sdk->registerMerchant($req);
    $body = decodeBody($transport->lastRequest());
    assertBasicSignature($body, 'registerMerchant basic');
    assertSame($req, $body['business']);

    $transport2 = new MockTransport([okResponse(['alreadyExists' => false])]);
    $sdk2 = new CregisCdkClient(makeConfig(), $transport2);
    $sdk2->registerMerchant($req, TEST_AUTHORIZATION_ID);
    $body2 = decodeBody($transport2->lastRequest());
    assertResourceSignature($body2, TEST_AUTHORIZATION_ID, 'registerMerchant resource');
    assertSame($req, $body2['business']);
});

test('empty business is sent as {} (not []) and signed as {}', function (): void {
    $transport = new MockTransport([okResponse([])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 7);
    $request = $transport->lastRequest();
    assertSame(TEST_BASE_URL . '/api/thirdparty/treasury/list-unit-account/7', $request->url);
    assertStringContains('"business":{}', (string) $request->body);
    $body = decodeBody($request);
    assertSame([], $body['business']);
    assertResourceSignature($body, TEST_AUTHORIZATION_ID, 'listUnitAccount');
    assertSame(
        Signer::calculateResourceSignature(
            TEST_APP_SECRET,
            TEST_APP_ID,
            TEST_AUTHORIZATION_ID,
            (int) $body['basic']['timestamp'],
            (string) $body['basic']['nonce'],
            []
        ),
        $body['basic']['signature']
    );
});

test('createUnitAddress encodes path segments like JS encodeURIComponent', function (): void {
    $transport = new MockTransport([okResponse([])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $sdk->createUnitAddress(TEST_AUTHORIZATION_ID, [
        'unitId' => 1,
        'accountType' => 'PAYOUT',
        'network' => 'TRC 20/中文',
        'coinId' => 'USDT',
        'number' => 3,
    ]);
    $request = $transport->lastRequest();
    assertSame(
        TEST_BASE_URL . '/api/thirdparty/treasury/create-unit-address/1/PAYOUT/TRC%2020%2F%E4%B8%AD%E6%96%87/USDT/3',
        $request->url
    );
    $body = decodeBody($request);
    assertSame([], $body['business']);
    assertResourceSignature($body, TEST_AUTHORIZATION_ID, 'createUnitAddress');
});

test('query options preserve pageIndex=0 and omit empty option fields like Node', function (): void {
    $transport = new MockTransport([okResponse(['records' => [], 'total' => 0, 'current' => 1, 'size' => 10])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $sdk->listTransferOutOrders(TEST_AUTHORIZATION_ID, [
        'pageIndex' => 0,
        'pageSize' => 10,
        'sortFields' => 'createTime_d',
        'queryList' => [['key' => 'coinId', 'value' => 'USDT', 'oper' => '=', 'join' => 'and']],
    ]);
    $body = decodeBody($transport->lastRequest());
    assertSame([
        'pageIndex' => 0,
        'pageSize' => 10,
        'sortFields' => 'createTime_d',
        'queryList' => [['key' => 'coinId', 'value' => 'USDT', 'oper' => '=', 'join' => 'and']],
    ], $body['business']);
    assertResourceSignature($body, TEST_AUTHORIZATION_ID, 'listTransferOutOrders');

    $transportEmpty = new MockTransport([okResponse([])]);
    $sdkEmpty = new CregisCdkClient(makeConfig(), $transportEmpty);
    $sdkEmpty->listTransferOutOrders(TEST_AUTHORIZATION_ID, []);
    $bodyEmpty = decodeBody($transportEmpty->lastRequest());
    assertSame([], $bodyEmpty['business']);
    assertStringContains('"business":{}', (string) $transportEmpty->lastRequest()->body);
});

test('all 26 business endpoints: URL, method, business payload and signature', function (): void {
    $treasuryReq = [
        'unitName' => 'U',
        'businessScope' => 'DEDICATED_ACCOUNT',
        'topology' => 'ORBIT',
        'coinIds' => [],
        'primaryManager' => [],
        'payoutManager' => [],
    ];
    $customReq = ['unitName' => 'C', 'coinIds' => [], 'fundControls' => []];
    $addressReq = ['unitId' => 1, 'accountType' => 'PRIMARY'];
    $poolingReq = [
        'unitId' => 1,
        'fromAccountId' => 2,
        'address' => '0xabc',
        'amount' => 100,
        'coinId' => 'USDT',
        'network' => 'TRC20',
    ];
    $payoutReq = [
        'payTo' => [['to' => '0xabc', 'amount' => 100]],
        'fromAccountId' => 2,
        'unitId' => 1,
        'coinId' => 'USDT',
        'network' => 'TRC20',
        'fromAddress' => '0xfrom',
        'orderId' => 'O-1',
        'merchantType' => 'NON_FINANCIAL_CORPORATE',
    ];
    $submitReq = ['confirmed' => true];
    $merchantReq = ['legalName' => 'Acme', 'appId' => TEST_APP_ID];
    $userReq = ['email' => 'u@example.com', 'password' => 'Password1!'];
    $boardReq = ['guardians' => ['g1'], 'threshold' => 1];
    $updateBoardReq = ['threshold' => 2, 'validUntilTime' => 1440];
    $addCoinsReq = ['treasuryUnitId' => 1, 'coinIds' => [['coinId' => 'CLCC', 'network' => 'ethereum-sepolia']]];
    $fundControlReq = ['treasuryUnitId' => 1, 'cusAccountId' => 2, 'fundControls' => [], 'businessId' => 'B-1'];
    $whitelistReq = ['treasuryUnitId' => 1, 'cusAccountId' => 2, 'addItems' => [], 'businessId' => 'B-1'];
    $queryOptions = ['pageIndex' => 0, 'pageSize' => 10, 'sortFields' => 'createTime_d', 'queryList' => []];
    $taskOptions = [
        'pageNum' => 1,
        'pageSize' => 10,
        'businessId' => 'B-1',
        'taskType' => 'orders',
        'taskId' => 'T-1',
        'state' => 'AUDITING',
    ];

    /**
     * @var list<array{
     *   name: string,
     *   invoke: callable(CregisCdkClient): mixed,
     *   path: string,
     *   auth: string|null,
     *   business: array<mixed>,
     *   void?: bool
     * }> $specs
     */
    $specs = [
        [
            'name' => 'getAuthorizationUrl',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->getAuthorizationUrl([
                'permissions' => ['read'],
                'state' => 's',
                'callback' => 'https://cb.example/x',
                'token' => 'tk',
                'redirectUri' => 'https://ignored.example/x',
            ]),
            'path' => '/api/thirdparty/oauth/authorizeUrl',
            'auth' => null,
            'business' => ['permissions' => ['read'], 'state' => 's', 'callback' => 'https://cb.example/x', 'token' => 'tk'],
        ],
        [
            'name' => 'createTreasuryUnit',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->createTreasuryUnit(TEST_AUTHORIZATION_ID, $treasuryReq),
            'path' => '/api/thirdparty/treasury/create',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $treasuryReq,
        ],
        [
            'name' => 'createCustomUnit',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->createCustomUnit(TEST_AUTHORIZATION_ID, $customReq),
            'path' => '/api/thirdparty/treasury/create-custom',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $customReq,
        ],
        [
            'name' => 'listTreasuryUnits',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listTreasuryUnits(TEST_AUTHORIZATION_ID, [
                'pageSize' => 10,
                'pageNum' => 1,
                'sortFields' => 'createTime_d',
            ]),
            'path' => '/api/thirdparty/treasury/list',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => ['pageSize' => 10, 'pageNum' => 1, 'sortFields' => 'createTime_d'],
        ],
        [
            'name' => 'getTreasuryUnitAddress',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->getTreasuryUnitAddress(TEST_AUTHORIZATION_ID, $addressReq),
            'path' => '/api/thirdparty/treasury/address',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $addressReq,
        ],
        [
            'name' => 'getUnitAddressByAccount',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->getUnitAddressByAccount(TEST_AUTHORIZATION_ID, 42, ['accountType' => 'PAYOUT']),
            'path' => '/api/thirdparty/treasury/address-by-account/42',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => ['accountType' => 'PAYOUT'],
        ],
        [
            'name' => 'pooling',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->pooling(TEST_AUTHORIZATION_ID, $poolingReq),
            'path' => '/api/thirdparty/treasury/pooling',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $poolingReq,
        ],
        [
            'name' => 'listUnitAccount',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 7),
            'path' => '/api/thirdparty/treasury/list-unit-account/7',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => [],
        ],
        [
            'name' => 'createUnitAddress',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->createUnitAddress(TEST_AUTHORIZATION_ID, [
                'unitId' => 1,
                'accountType' => 'PAYOUT',
                'network' => 'TRC20',
                'coinId' => 'USDT',
                'number' => 3,
            ]),
            'path' => '/api/thirdparty/treasury/create-unit-address/1/PAYOUT/TRC20/USDT/3',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => [],
        ],
        [
            'name' => 'createUnitAddressByAccount',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->createUnitAddressByAccount(TEST_AUTHORIZATION_ID, 5, 2),
            'path' => '/api/thirdparty/treasury/create-unit-address-by-account/5/2',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => [],
        ],
        [
            'name' => 'registerMerchant',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->registerMerchant($merchantReq),
            'path' => '/api/thirdparty/merchant/register',
            'auth' => null,
            'business' => $merchantReq,
        ],
        [
            'name' => 'addUser',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->addUser(TEST_AUTHORIZATION_ID, $userReq),
            'path' => '/api/thirdparty/user/add',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $userReq,
        ],
        [
            'name' => 'initBoard',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->initBoard(TEST_AUTHORIZATION_ID, $boardReq),
            'path' => '/api/thirdparty/board/init',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $boardReq,
        ],
        [
            'name' => 'updateBoard',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->updateBoard(TEST_AUTHORIZATION_ID, $updateBoardReq),
            'path' => '/api/thirdparty/board/update',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $updateBoardReq,
        ],
        [
            'name' => 'addCoins',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->addCoins(TEST_AUTHORIZATION_ID, $addCoinsReq),
            'path' => '/api/thirdparty/treasury/add-coins',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $addCoinsReq,
        ],
        [
            'name' => 'updateFundControl',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->updateFundControl(TEST_AUTHORIZATION_ID, $fundControlReq),
            'path' => '/api/thirdparty/treasury/fund-control-update',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $fundControlReq,
        ],
        [
            'name' => 'updateWhitelist',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->updateWhitelist(TEST_AUTHORIZATION_ID, $whitelistReq),
            'path' => '/api/thirdparty/treasury/whitelist-update',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $whitelistReq,
        ],
        [
            'name' => 'createPayout',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->createPayout(TEST_AUTHORIZATION_ID, $payoutReq),
            'path' => '/api/thirdparty/treasury/payout',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $payoutReq,
        ],
        [
            'name' => 'listTransferOutOrders',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listTransferOutOrders(TEST_AUTHORIZATION_ID, $queryOptions),
            'path' => '/api/thirdparty/treasury/transfer-out-orders',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $queryOptions,
        ],
        [
            'name' => 'listTransferInOrders',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listTransferInOrders(TEST_AUTHORIZATION_ID, $queryOptions),
            'path' => '/api/thirdparty/treasury/transfer-in-orders',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $queryOptions,
        ],
        [
            'name' => 'submitTask',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->submitTask(TEST_AUTHORIZATION_ID, 'task-1', $submitReq),
            'path' => '/api/thirdparty/treasury/submit-task/task-1',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $submitReq,
            'void' => true,
        ],
        [
            'name' => 'listTasks',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listTasks(TEST_AUTHORIZATION_ID, $taskOptions),
            'path' => '/api/thirdparty/treasury/tasks',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $taskOptions,
        ],
        [
            'name' => 'getTaskDetail',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->getTaskDetail(TEST_AUTHORIZATION_ID, ['businessId' => 'B-1', 'taskType' => 'issues']),
            'path' => '/api/thirdparty/task/detail',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => ['businessId' => 'B-1', 'taskType' => 'issues'],
        ],
        [
            'name' => 'listActivities',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listActivities(TEST_AUTHORIZATION_ID, $queryOptions),
            'path' => '/api/thirdparty/treasury/activities',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => $queryOptions,
        ],
        [
            'name' => 'listFundRecords',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listFundRecords(TEST_AUTHORIZATION_ID, ['pageSize' => 20]),
            'path' => '/api/thirdparty/treasury/fund-records',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => ['pageSize' => 20],
        ],
        [
            'name' => 'listUnitFundRecords',
            'invoke' => fn (CregisCdkClient $sdk) => $sdk->listUnitFundRecords(TEST_AUTHORIZATION_ID),
            'path' => '/api/thirdparty/treasury/unit-fund-records',
            'auth' => TEST_AUTHORIZATION_ID,
            'business' => [],
        ],
    ];

    assertSame(26, count($specs), 'all business endpoints covered');

    foreach ($specs as $spec) {
        $capture = captureBusinessCall($spec['name'], $spec['invoke']);
        $request = $capture['request'];
        $context = $spec['name'];

        assertSame('POST', $request->method, $context . ' method');
        assertSame(TEST_BASE_URL . $spec['path'], $request->url, $context . ' URL');
        assertSdkHeaders($request);

        $body = decodeBody($request);
        assertSame($spec['business'], $body['business'], $context . ' business');

        if ($spec['auth'] === null) {
            assertBasicSignature($body, $context);
        } else {
            assertResourceSignature($body, $spec['auth'], $context);
        }

        if (!empty($spec['void'])) {
            assertNull($capture['result'], $context . ' returns void/null');
        } else {
            assertSame(['endpoint' => $spec['name']], $capture['result'], $context . ' result data');
        }
    }
});

test('listTasks sends empty business when no filters are given', function (): void {
    $capture = captureBusinessCall('listTasks-empty', fn (CregisCdkClient $sdk) => $sdk->listTasks(TEST_AUTHORIZATION_ID));
    $body = decodeBody($capture['request']);
    assertSame([], $body['business']);
    assertStringContains('"business":{}', (string) $capture['request']->body);
    assertResourceSignature($body, TEST_AUTHORIZATION_ID, 'listTasks empty');
});

test('HttpClient unwraps code 0 / code 200 / missing data', function (): void {
    $transport = new MockTransport([
        okResponse(['id' => 1]),
        okResponse([1, 2], true, 200, 200),
        okResponse([], false, 200, 0, null),
        okResponse(null, true, 200, 0, null),
    ]);
    $http = new HttpClient(makeConfig(), $transport);

    assertSame(['id' => 1], $http->post('/x', ['a' => 1]));
    assertSame([1, 2], $http->post('/x', ['a' => 1]));
    $whole = $http->post('/x', ['a' => 1]);
    assertSame(['code' => 0, 'message' => 'ok'], $whole);
    assertNull($http->post('/x', ['a' => 1]));

    // GET / PUT / DELETE paths also unwrap the envelope.
    $transport->queue(okResponse(['a' => 1]));
    $transport->queue(okResponse(['updated' => true]));
    $transport->queue(okResponse(['deleted' => true]));
    assertSame(['a' => 1], $http->get('/x', ['q' => 'v']));
    assertSame(['updated' => true], $http->put('/x', ['a' => 1]));
    assertSame(['deleted' => true], $http->delete('/x', ['q' => 'v']));

    $requests = $transport->requests;
    $getRequest = $requests[4];
    assertSame('GET', $getRequest->method);
    assertSame(TEST_BASE_URL . '/x?q=v', $getRequest->url);
    assertNull($getRequest->body);
    $deleteRequest = $requests[6];
    assertSame('DELETE', $deleteRequest->method);
    assertSame(TEST_BASE_URL . '/x?q=v', $deleteRequest->url);
});

test('HTTP error envelopes are mapped to SDKException with traceId and HTTP status', function (): void {
    $transport = new MockTransport([
        jsonResponse(400, [
            'code' => 40001,
            'message' => 'missing unitId',
            'traceId' => 'trace-9',
        ]),
    ]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $e = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::VALIDATION_MISSING_REQUIRED, $e->getErrorCode());
    assertSame(400, $e->getHttpStatus());
    assertSame(40001, $e->getApiCode());
    assertSame('trace-9', $e->getTraceId());
    assertSame('Missing required parameter: missing unitId', $e->getMessage());
    assertSame(['traceId' => 'trace-9', 'apiCode' => 40001], $e->getDetails());
    assertFalse($e->isRetryable());

    $transport->queue(okResponse([], true, 200, 400030, 'trace-custody', ['message' => 'BOARD_NOT_EXIST']));
    $e2 = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::CUSTODY_STATE_ERROR, $e2->getErrorCode());
    assertSame(200, $e2->getHttpStatus());
    assertSame(400030, $e2->getApiCode());
    assertSame('BOARD_NOT_EXIST', $e2->getApiConstant());
    assertSame('trace-custody', $e2->getTraceId());
    assertTrue($e2->isCustodyError());
    assertFalse($e2->isRetryable());

    $transport->queue(okResponse([], true, 200, 400441, null, ['message' => 'ADDRESS_BALANCE_CHECK_FAILED']));
    $e3 = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::CUSTODY_BUSINESS_ERROR, $e3->getErrorCode());
    assertTrue($e3->isRetryable());
    assertSame('INFRA', $e3->getCategory());
});

test('HTTP status errors without envelope are mapped like Node', function (): void {
    $transport = new MockTransport([
        new HttpResponse(502, 'gateway down'),
        new HttpResponse(404, 'not here'),
        new HttpResponse(500, json_encode(['code' => 500, 'message' => 'internal', 'traceId' => 't-500'])),
    ]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);

    $e502 = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::API_SERVER_ERROR, $e502->getErrorCode());
    assertSame('Bad gateway', $e502->getMessage());
    assertSame(502, $e502->getHttpStatus());
    assertNull($e502->getApiCode());
    assertTrue($e502->isRetryable());

    $e404 = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::API_ERROR, $e404->getErrorCode());
    assertSame('Not found', $e404->getMessage());
    assertSame(404, $e404->getHttpStatus());
    assertFalse($e404->isRetryable());

    $e500 = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::API_SERVER_ERROR, $e500->getErrorCode());
    assertSame('Upstream failure (gateway dropped custody body): internal', $e500->getMessage());
    assertSame(500, $e500->getHttpStatus());
    assertSame(500, $e500->getApiCode());
    assertSame('t-500', $e500->getTraceId());
    assertTrue($e500->isRetryable());
});

test('malformed 2xx responses throw HTTP_REQUEST_FAILED', function (): void {
    $transport = new MockTransport([
        new HttpResponse(200, 'not-json'),
        new HttpResponse(200, ''),
        jsonResponse(200, ['message' => 'no code']),
    ]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);

    foreach ([1, 2, 3] as $i) {
        $e = assertThrows(SDKException::class, function () use ($sdk): void {
            $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
        }, null, 'malformed response ' . $i);
        assertSame(SDKErrorCode::HTTP_REQUEST_FAILED, $e->getErrorCode());
        assertSame(200, $e->getHttpStatus());
    }
});

test('transport timeout / network exceptions propagate and are retryable', function (): void {
    $transport = new MockTransport([
        new SDKException(SDKErrorCode::HTTP_TIMEOUT, 'Request timeout', 408),
        new SDKException(SDKErrorCode::HTTP_NETWORK_ERROR, 'Network error: connection refused', 0),
    ]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);

    $timeout = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::HTTP_TIMEOUT, $timeout->getErrorCode());
    assertTrue($timeout->isRetryable());

    $network = assertThrows(SDKException::class, function () use ($sdk): void {
        $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 1);
    });
    assertSame(SDKErrorCode::HTTP_NETWORK_ERROR, $network->getErrorCode());
    assertSame(0, $network->getHttpStatus());
    assertTrue($network->isRetryable());
});

test('custom transport can be injected through Config', function (): void {
    $transport = new MockTransport([okResponse([['id' => 9]])]);
    $sdk = new CregisCdkClient(makeConfig(['transport' => $transport]));
    $result = $sdk->listUnitAccount(TEST_AUTHORIZATION_ID, 7);
    assertSame([['id' => 9]], $result);
    assertSame(1, count($transport->requests));
    assertInstanceOf(CurlTransport::class, new CurlTransport());
});

test('getAuthorizationUrl omits optional fields that are not supplied', function (): void {
    $capture = captureBusinessCall('auth-no-optional', fn (CregisCdkClient $sdk) => $sdk->getAuthorizationUrl(['state' => 's']));
    $body = decodeBody($capture['request']);
    assertSame(['state' => 's'], $body['business']);
    assertFalse(array_key_exists('permissions', $body['business']));
    assertFalse(array_key_exists('redirectUri', $body['business']));
    assertBasicSignature($body, 'getAuthorizationUrl minimal');
});

test('submitTask calls endpoint and returns void (no result)', function (): void {
    $transport = new MockTransport([okResponse(['ignored' => true])]);
    $sdk = new CregisCdkClient(makeConfig(), $transport);
    $result = $sdk->submitTask(TEST_AUTHORIZATION_ID, 'task-9', ['confirmed' => true]);
    assertNull($result);
    $request = $transport->lastRequest();
    assertSame(TEST_BASE_URL . '/api/thirdparty/treasury/submit-task/task-9', $request->url);
    $body = decodeBody($request);
    assertSame(['confirmed' => true], $body['business']);
    assertResourceSignature($body, TEST_AUTHORIZATION_ID, 'submitTask');
});

test('CregisCdkClient onCallback returns handler exceptions to caller after verification', function (): void {
    $sdk = new CregisCdkClient(makeConfig());
    $request = callbackRequest(['x' => 1]);
    $thrown = assertThrows(RuntimeException::class, function () use ($sdk, $request): void {
        $sdk->onCallback($request, static function (): void {
            throw new RuntimeException('handler failed');
        });
    });
    assertSame('handler failed', $thrown->getMessage());
});

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
exit($suite->summary());
