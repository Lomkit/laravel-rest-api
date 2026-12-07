<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions\Stubs;

use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;
use Lomkit\Rest\Http\Routing\Endpoint;

final class IncludesTeam extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'A search includes the team of each ticket';
    }

    #[\Override]
    public function endpoints(): array
    {
        return [Endpoint::Search];
    }

    #[\Override]
    public function request(array $body, ApiVersionContext $context): array
    {
        return ['search' => ['includes' => [['relation' => 'team']]]];
    }
}
