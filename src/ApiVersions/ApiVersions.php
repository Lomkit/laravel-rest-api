<?php

namespace Lomkit\Rest\ApiVersions;

use Lomkit\Rest\Extensions\Contexts\RouteMiddlewareContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AddsRouteMiddleware;

final class ApiVersions extends Extension implements AddsRouteMiddleware
{
    #[\Override]
    public static function name(): string
    {
        return 'api_versions';
    }

    #[\Override]
    public function routeMiddleware(RouteMiddlewareContext $context): array
    {
        return [ApplyApiVersion::class.':'.$context->endpoint->value.','.$context->resource];
    }
}
