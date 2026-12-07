<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;
use Lomkit\Rest\Http\Routing\Endpoint;
use Lomkit\Rest\Tests\Fixtures\Helpdesk\TeamResource;

final class WithWasInclude extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'The details query parameter include is now with';
    }

    #[\Override]
    public function endpoints(): array
    {
        return [Endpoint::Details];
    }

    #[\Override]
    public function appliesTo(string $resource): bool
    {
        return $resource === TeamResource::class;
    }

    #[\Override]
    public function request(array $body, ApiVersionContext $context): array
    {
        if (! array_key_exists('include', $body)) {
            return $body;
        }

        $body['with'] = $body['include'];
        unset($body['include']);

        return $body;
    }
}
