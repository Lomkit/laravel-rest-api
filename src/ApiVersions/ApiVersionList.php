<?php

namespace Lomkit\Rest\ApiVersions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Lomkit\Rest\Config\ConfigValue;
use Lomkit\Rest\Exceptions\InvalidConfigException;
use Lomkit\Rest\Exceptions\UnsupportedApiVersion;
use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Http\Routing\Endpoint;

/** @internal */
final readonly class ApiVersionList
{
    private const string KEY = 'rest.api_versions';

    /** @param array<string, list<class-string<ApiVersionChange>>> $versions */
    private function __construct(
        public string $header,
        public ?string $parameter,
        private ?string $default,
        private array $versions,
    ) {}

    public static function of(Repository $config): self
    {
        $versions = self::versions($config->get(self::KEY.'.versions', []));
        $default = ConfigValue::of($config, self::KEY.'.default')->nullableString();

        if ($default !== null && ! isset($versions[$default])) {
            throw InvalidConfigException::mustBe(self::KEY.'.default', 'null or one of the versions');
        }

        return new self(
            ConfigValue::of($config, self::KEY.'.header', 'Api-Version')->string(),
            ConfigValue::of($config, self::KEY.'.route_parameter')->nullableString(),
            $default,
            $versions,
        );
    }

    public function resolve(?string $requested): string
    {
        $version = $requested ?? $this->default ?? (string) array_key_first($this->versions);

        if (! isset($this->versions[$version])) {
            throw new UnsupportedApiVersion($version, array_keys($this->versions));
        }

        return $version;
    }

    /**
     * @param  class-string<Resource>  $resource
     * @return list<ApiVersionChange>
     */
    public function changesAfter(string $version, Endpoint $endpoint, string $resource, Container $container): array
    {
        $changes = [];
        $after = false;

        foreach ($this->versions as $name => $classes) {
            if ($after) {
                foreach ($classes as $class) {
                    $change = $container->make($class);

                    if ($change instanceof ApiVersionChange && in_array($endpoint, Endpoint::list($change->endpoints()), true) && $change->appliesTo($resource)) {
                        $changes[] = $change;
                    }
                }
            }

            $after = $after || $name === $version;
        }

        return $changes;
    }

    /** @return array<string, list<class-string<ApiVersionChange>>> */
    private static function versions(mixed $value): array
    {
        if (! is_array($value) || $value === [] || array_is_list($value)) {
            throw InvalidConfigException::mustBe(self::KEY.'.versions', 'a non-empty map of version names to lists of ApiVersionChange classes');
        }

        $versions = [];

        foreach ($value as $name => $classes) {
            if (! is_string($name)) {
                throw InvalidConfigException::mustBe(self::KEY.'.versions', 'a non-empty map of version names to lists of ApiVersionChange classes, with names that are not integers');
            }

            $key = self::KEY.'.versions.'.$name;

            if (! is_array($classes) || ! array_is_list($classes)) {
                throw InvalidConfigException::mustBe($key, 'a list of ApiVersionChange classes');
            }

            foreach ($classes as $class) {
                if (! is_string($class) || ! is_subclass_of($class, ApiVersionChange::class)) {
                    throw InvalidConfigException::mustBe($key, 'a list of ApiVersionChange classes');
                }
            }

            /** @var list<class-string<ApiVersionChange>> $classes */
            $versions[$name] = $classes;
        }

        return $versions;
    }
}
