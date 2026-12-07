<?php

namespace Lomkit\Rest\ApiVersions;

use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Http\Routing\Endpoint;

final readonly class ApiVersionResolved
{
    /**
     * @internal
     *
     * @param  class-string<Resource>  $resource
     */
    public function __construct(
        public string $version,
        public bool $requested,
        public string $resource,
        public Endpoint $endpoint,
    ) {}
}
