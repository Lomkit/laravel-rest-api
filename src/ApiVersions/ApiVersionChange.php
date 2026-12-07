<?php

namespace Lomkit\Rest\ApiVersions;

use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Http\Routing\Endpoint;

abstract class ApiVersionChange
{
    abstract public function description(): string;

    /** @return list<Endpoint|string> */
    public function endpoints(): array
    {
        return Endpoint::cases();
    }

    /** @param class-string<Resource> $resource */
    public function appliesTo(string $resource): bool
    {
        return true;
    }

    /**
     * @param  array<array-key, mixed>  $body
     * @return array<array-key, mixed>
     */
    public function request(array $body, ApiVersionContext $context): array
    {
        return $body;
    }

    /**
     * @param  array<array-key, mixed>  $body
     * @return array<array-key, mixed>
     */
    public function response(array $body, ApiVersionContext $context): array
    {
        return $body;
    }
}
