<?php

namespace Lomkit\Rest\ApiVersions;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Http\Routing\Endpoint;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

/** @internal */
final readonly class ApplyApiVersion
{
    public function __construct(
        private Repository $config,
        private Container $container,
        private Dispatcher $events,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     * @param  class-string<Resource>  $resource
     */
    public function handle(Request $request, Closure $next, string $endpoint, string $resource): Response
    {
        $versions = ApiVersionList::of($this->config);
        $requested = $this->requested($request, $versions);
        $version = $versions->resolve($requested);
        $endpoint = Endpoint::from($endpoint);

        $this->events->dispatch(new ApiVersionResolved($version, $requested !== null, $resource, $endpoint));

        $changes = $versions->changesAfter($version, $endpoint, $resource, $this->container);

        if ($changes !== []) {
            $this->rewrite($request, $changes, new ApiVersionContext($resource, $endpoint, $version, $request));
        }

        $response = $next($request);

        if ($changes !== []) {
            $this->shape($response, array_reverse($changes), $resource, $endpoint, $version, $request);
        }

        $response->headers->set($versions->header, $version);

        if ($versions->parameter === null) {
            $response->setVary($versions->header, false);
        }

        return $response;
    }

    private function requested(Request $request, ApiVersionList $versions): ?string
    {
        if ($versions->parameter === null) {
            $header = $request->headers->get($versions->header);

            return $header === null || $header === '' ? null : $header;
        }

        $route = $request->route();

        if (! $route instanceof Route) {
            return null;
        }

        $value = $route->parameter($versions->parameter);
        $route->forgetParameter($versions->parameter);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @param list<ApiVersionChange> $changes */
    private function rewrite(Request $request, array $changes, ApiVersionContext $context): void
    {
        $bag = match (true) {
            $request->isMethod('GET'), $request->isMethod('HEAD') => $request->query,
            $request->isJson() => $request->json(),
            default => $request->request,
        };

        $body = $bag->all();

        foreach ($changes as $change) {
            $body = $change->request($body, $context);
        }

        $bag->replace($body);
    }

    /**
     * @param  list<ApiVersionChange>  $changes
     * @param  class-string<Resource>  $resource
     */
    private function shape(Response $response, array $changes, string $resource, Endpoint $endpoint, string $version, Request $request): void
    {
        if (! $response instanceof JsonResponse) {
            return;
        }

        $body = self::toArray($response->getData());

        if (! is_array($body)) {
            return;
        }

        $context = new ApiVersionContext($resource, $endpoint, $version, $request, $response->getStatusCode());
        $shaped = $body;

        foreach ($changes as $change) {
            $shaped = $change->response($shaped, $context);
        }

        if ($shaped === $body) {
            return;
        }

        $response->setJson(json_encode($shaped, $response->getEncodingOptions() | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR));
    }

    private static function toArray(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $vars = get_object_vars($value);

            if ($vars === [] || array_is_list($vars)) {
                return $value;
            }

            $value = $vars;
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::toArray($item);
        }

        return $value;
    }
}
