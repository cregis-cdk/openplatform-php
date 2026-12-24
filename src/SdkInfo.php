<?php

declare(strict_types=1);

namespace CregisCdk\OpenPlatform;

/**
 * SDK identification constants, kept in one place so the User-Agent and
 * X-SDK-* headers stay in sync with composer.json.
 */
final class SdkInfo
{
    /** Composer package name */
    public const NAME = 'cregis-cdk/openplatform-php';

    /** Package version */
    public const VERSION = '0.1.0';

    /** Implementation language reported to the gateway */
    public const LANGUAGE = 'php';

    private function __construct()
    {
    }

    /** User-Agent header value, matching the Node/Java SDK format. */
    public static function userAgent(): string
    {
        return self::NAME . '/' . self::VERSION . ' (' . self::LANGUAGE . ')';
    }
}
