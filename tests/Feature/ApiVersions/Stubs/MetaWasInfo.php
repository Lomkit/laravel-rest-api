<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;
use Lomkit\Rest\Http\Routing\Endpoint;

final class MetaWasInfo extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'A search page holds its meta under info instead of meta';
    }

    #[\Override]
    public function endpoints(): array
    {
        return [Endpoint::Search];
    }

    #[\Override]
    public function response(array $body, ApiVersionContext $context): array
    {
        if (! array_key_exists('meta', $body)) {
            return $body;
        }

        $body['info'] = $body['meta'];
        unset($body['meta']);

        return $body;
    }
}
