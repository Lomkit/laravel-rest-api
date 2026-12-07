<?php

namespace Lomkit\Rest\ApiVersions;

use Illuminate\Http\Request;
use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Http\Routing\Endpoint;

final readonly class ApiVersionContext
{
    /**
     * @internal
     *
     * @param  class-string<Resource>  $resource
     */
    public function __construct(
        public string $resource,
        public Endpoint $endpoint,
        public string $version,
        public Request $request,
        public ?int $status = null,
    ) {}
}
