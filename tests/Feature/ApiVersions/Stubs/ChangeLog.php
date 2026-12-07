<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionContext;

final class ChangeLog
{
    /** @var list<string> */
    public static array $calls = [];

    /** @var list<ApiVersionContext> */
    public static array $contexts = [];

    public static function reset(): void
    {
        self::$calls = [];
        self::$contexts = [];
    }
}
