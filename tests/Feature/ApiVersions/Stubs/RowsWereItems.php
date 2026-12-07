<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;

final class RowsWereItems extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'A search page lists its rows under data instead of items';
    }

    #[\Override]
    public function endpoints(): array
    {
        return ['search'];
    }

    #[\Override]
    public function response(array $body, ApiVersionContext $context): array
    {
        ChangeLog::$calls[] = 'response '.self::class;
        ChangeLog::$contexts[] = $context;

        if ($context->status !== 200 || ! array_key_exists('data', $body)) {
            return $body;
        }

        $body['items'] = $body['data'];
        unset($body['data']);

        return $body;
    }
}
