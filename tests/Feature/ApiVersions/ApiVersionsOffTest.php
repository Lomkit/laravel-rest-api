<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions;

use Lomkit\Rest\Http\Middleware\EnforceExpectsJson;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\ChangeLog;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\SelectsWereFields;
use Lomkit\Rest\Tests\Feature\Authorization\HelpdeskTestCase;
use Orchestra\Testbench\Attributes\WithConfig;
use PHPUnit\Framework\Attributes\Test;

#[WithConfig('rest.api_versions.versions', ['2026-01-01' => [], '2026-06-01' => [SelectsWereFields::class]])]
final class ApiVersionsOffTest extends HelpdeskTestCase
{
    #[Test]
    public function it_changes_nothing_while_the_extension_is_not_listed(): void
    {
        ChangeLog::reset();

        foreach (['details', 'search', 'mutate', 'operate', 'metric', 'destroy'] as $endpoint) {
            $route = $this->app['router']
                ->getRoutes()
                ->getByName("tickets.{$endpoint}");

            $this->assertSame([EnforceExpectsJson::class], $route?->middleware());
        }

        $this->postJson('/api/tickets/search', ['search' => ['fields' => [['field' => 'id']]]], ['Api-Version' => '2026-01-01'])
            ->assertOk()
            ->assertHeaderMissing('Api-Version');
        $this->assertSame([], ChangeLog::$calls);
    }
}
