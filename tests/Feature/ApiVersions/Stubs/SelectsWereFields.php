<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;
use Lomkit\Rest\Http\Routing\Endpoint;

final class SelectsWereFields extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'search.fields is now search.selects';
    }

    #[\Override]
    public function endpoints(): array
    {
        return [Endpoint::Search];
    }

    #[\Override]
    public function request(array $body, ApiVersionContext $context): array
    {
        ChangeLog::$calls[] = 'request '.self::class;
        ChangeLog::$contexts[] = $context;
        $search = $body['search'] ?? null;

        if (! is_array($search) || ! array_key_exists('fields', $search)) {
            return $body;
        }

        $search['selects'] = $search['fields'];
        unset($search['fields']);
        $body['search'] = $search;

        return $body;
    }

    #[\Override]
    public function response(array $body, ApiVersionContext $context): array
    {
        ChangeLog::$calls[] = 'response '.self::class;

        return $body;
    }
}
