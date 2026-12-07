<?php

namespace Lomkit\Rest\Tests\Feature\ApiVersions;

use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Lomkit\Rest\ApiVersions\ApiVersionResolved;
use Lomkit\Rest\ApiVersions\ApiVersions;
use Lomkit\Rest\Exceptions\InvalidConfigException;
use Lomkit\Rest\Facades\Rest;
use Lomkit\Rest\Http\Routing\Endpoint;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\ChangeLog;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\ErrorsWereProblems;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\IncludesTeam;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\MetaWasInfo;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\RowsWereItems;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\SelectsWereFields;
use Lomkit\Rest\Tests\Feature\ApiVersions\Stubs\WithWasInclude;
use Lomkit\Rest\Tests\Feature\Authorization\HelpdeskTestCase;
use Lomkit\Rest\Tests\Fixtures\Helpdesk\Ticket;
use Lomkit\Rest\Tests\Fixtures\Helpdesk\TicketController;
use Lomkit\Rest\Tests\Fixtures\Helpdesk\TicketResource;
use Orchestra\Testbench\Attributes\WithConfig;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;

#[WithConfig('rest.extensions', [ApiVersions::class])]
#[WithConfig('rest.api_versions.versions', [
    '2026-01-01' => [],
    '2026-06-01' => [SelectsWereFields::class, RowsWereItems::class, MetaWasInfo::class, WithWasInclude::class],
    '2027-01-01' => [ErrorsWereProblems::class],
])]
final class ApiVersionsTest extends HelpdeskTestCase
{
    private const array SEARCH = ['search' => ['selects' => [['field' => 'id']], 'sorts' => [['field' => 'id']]]];

    private const array OLD_SEARCH = ['search' => ['fields' => [['field' => 'id']], 'sorts' => [['field' => 'id']]]];

    /** @var list<array{id: int}> */
    private array $rows = [];

    #[Before]
    #[After]
    public function resetTheLog(): void
    {
        ChangeLog::reset();
    }

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->rows = array_map(fn (Ticket $ticket): array => ['id' => $ticket->id], array_values($this->seedTickets()));
    }

    #[Test]
    public function it_serves_the_oldest_version_to_a_request_without_a_version(): void
    {
        $this->postJson('/api/tickets/search', self::OLD_SEARCH)
            ->assertOk()
            ->assertHeader('Api-Version', '2026-01-01')
            ->assertHeader('Vary', 'Api-Version')
            ->assertJsonMissingPath('data')
            ->assertJsonPath('items', $this->rows);
    }

    #[Test]
    public function it_runs_requests_oldest_first_and_responses_newest_first(): void
    {
        $this->postJson('/api/tickets/search', self::OLD_SEARCH, ['Api-Version' => '2026-01-01'])->assertOk();

        $this->assertSame([
            'request '.SelectsWereFields::class,
            'response '.ErrorsWereProblems::class,
            'response '.RowsWereItems::class,
            'response '.SelectsWereFields::class,
        ], ChangeLog::$calls);
        $this->assertSame([TicketResource::class, Endpoint::Search, '2026-01-01', null], [
            ChangeLog::$contexts[0]->resource,
            ChangeLog::$contexts[0]->endpoint,
            ChangeLog::$contexts[0]->version,
            ChangeLog::$contexts[0]->status,
        ]);
        $this->assertSame(200, ChangeLog::$contexts[1]->status);
    }

    #[Test]
    public function it_runs_no_change_for_the_current_version(): void
    {
        $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2027-01-01'])
            ->assertOk()
            ->assertHeader('Api-Version', '2027-01-01')
            ->assertJsonPath('data', $this->rows);

        $this->assertSame([], ChangeLog::$calls);
    }

    #[Test]
    public function it_runs_only_the_changes_of_later_versions(): void
    {
        $this->postJson('/api/tickets/search', ['search' => ['selects' => [['field' => 'secret']]]], ['Api-Version' => '2026-06-01'])
            ->assertUnprocessable()
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('problems', ['search.selects.0.field' => ['The selected search.selects.0.field is invalid.']]);

        $this->assertSame(['response '.ErrorsWereProblems::class], ChangeLog::$calls);
    }

    #[Test]
    public function it_returns_a_response_that_no_change_altered_as_the_package_rendered_it(): void
    {
        $current = $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2027-01-01'])->getContent();
        $previous = $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2026-06-01'])->getContent();

        $this->assertStringContainsString('"meta":{}', (string) $current);
        $this->assertSame($current, $previous);
    }

    #[Test]
    public function it_keeps_an_empty_object_that_a_change_moved(): void
    {
        $content = (string) $this->postJson('/api/tickets/search', self::OLD_SEARCH)->getContent();

        $this->assertStringContainsString('"items":', $content);
        $this->assertStringContainsString('"info":{}', $content);
        $this->assertStringNotContainsString('"meta":', $content);
    }

    #[Test]
    public function it_keeps_serving_the_oldest_version_when_a_version_is_added(): void
    {
        $before = $this->postJson('/api/tickets/search', self::OLD_SEARCH)->getContent();

        config(['rest.api_versions.versions.2028-01-01' => [ErrorsWereProblems::class]]);

        $this->assertSame($before, $this->postJson('/api/tickets/search', self::OLD_SEARCH)->getContent());
    }

    #[Test]
    public function it_serves_the_default_version_to_a_request_without_a_version(): void
    {
        config(['rest.api_versions.default' => '2027-01-01']);

        $this->postJson('/api/tickets/search', self::SEARCH)
            ->assertOk()
            ->assertHeader('Api-Version', '2027-01-01')
            ->assertJsonPath('data', $this->rows);
    }

    #[Test]
    public function it_refuses_an_unknown_version(): void
    {
        $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2025-01-01'])
            ->assertStatus(400)
            ->assertExactJson([
                'message' => 'The API version 2025-01-01 is not supported.',
                'versions' => ['2026-01-01', '2026-06-01', '2027-01-01'],
            ]);

        $this->assertSame([], $this->tickets->calls);
    }

    #[Test]
    public function it_reads_the_version_from_a_custom_header(): void
    {
        config(['rest.api_versions.header' => 'X-Rest-Version']);

        $this->postJson('/api/tickets/search', self::SEARCH, ['X-Rest-Version' => '2027-01-01'])
            ->assertOk()
            ->assertHeader('X-Rest-Version', '2027-01-01')
            ->assertHeaderMissing('Api-Version');
    }

    #[Test]
    public function it_reads_the_version_from_a_route_parameter(): void
    {
        config(['rest.api_versions.route_parameter' => 'version']);
        Route::prefix('{version}')->name('versioned.')->group(function (): void {
            Rest::resource('tickets', TicketController::class)->only('search')->register();
        });

        $this->postJson('/2026-01-01/tickets/search', self::OLD_SEARCH, ['Api-Version' => '2027-01-01'])
            ->assertOk()
            ->assertHeader('Api-Version', '2026-01-01')
            ->assertJsonPath('items', $this->rows);
        $this->postJson('/2027-01-01/tickets/search', self::SEARCH)
            ->assertOk()
            ->assertJsonPath('data', $this->rows);
        $this->postJson('/2025-01-01/tickets/search', self::SEARCH)->assertStatus(400);
    }

    #[Test]
    public function it_rewrites_the_query_of_a_get_endpoint_for_the_resources_a_change_applies_to(): void
    {
        $this->getJson('/api/teams?include=gates')
            ->assertOk()
            ->assertJsonPath('data.gates', ['view', 'create', 'update', 'delete']);
        $this->getJson('/api/tickets?include=gates')
            ->assertOk()
            ->assertJsonMissingPath('data.gates');
    }

    #[Test]
    public function it_sets_the_version_header_on_an_error_response(): void
    {
        $this->tickets->answers['viewAny'] = Response::deny('Tickets are not listed.');

        $this->postJson('/api/tickets/search', ['search' => ['selects' => [['field' => 'secret']]]])
            ->assertForbidden()
            ->assertHeader('Api-Version', '2026-01-01')
            ->assertExactJson(['message' => 'Tickets are not listed.']);
    }

    #[Test]
    public function it_authorizes_the_translated_request(): void
    {
        config(['rest.api_versions.versions.2028-01-01' => [IncludesTeam::class]]);
        $this->teams->answers['viewAny'] = Response::deny('Teams are not listed.');

        $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2027-01-01'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'Teams are not listed.']);
    }

    #[Test]
    public function it_dispatches_the_resolved_version(): void
    {
        Event::fake([ApiVersionResolved::class]);

        $this->postJson('/api/tickets/search', self::SEARCH, ['Api-Version' => '2027-01-01'])->assertOk();
        $this->postJson('/api/tickets/search', self::OLD_SEARCH)->assertOk();

        Event::assertDispatchedTimes(ApiVersionResolved::class, 2);
        Event::assertDispatched(ApiVersionResolved::class, fn (ApiVersionResolved $event): bool => $event->version === '2027-01-01'
            && $event->requested
            && $event->resource === TicketResource::class
            && $event->endpoint === Endpoint::Search);
        Event::assertDispatched(ApiVersionResolved::class, fn (ApiVersionResolved $event): bool => $event->version === '2026-01-01' && ! $event->requested);
    }

    #[Test]
    public function it_dispatches_a_resolved_version_that_a_queued_listener_can_serialize(): void
    {
        $event = new ApiVersionResolved('2026-01-01', false, TicketResource::class, Endpoint::Search);

        $this->assertEquals($event, unserialize(serialize($event)));
    }

    #[Test]
    public function it_refuses_a_default_that_is_not_a_version(): void
    {
        config(['rest.api_versions.default' => '2025-01-01']);

        $this->withoutExceptionHandling();
        $this->expectExceptionObject(InvalidConfigException::mustBe('rest.api_versions.default', 'null or one of the versions'));

        $this->postJson('/api/tickets/search', self::SEARCH);
    }

    #[Test]
    public function it_refuses_a_change_that_is_not_an_api_version_change(): void
    {
        config(['rest.api_versions.versions.2028-01-01' => [TicketResource::class]]);

        $this->withoutExceptionHandling();
        $this->expectExceptionObject(InvalidConfigException::mustBe('rest.api_versions.versions.2028-01-01', 'a list of ApiVersionChange classes'));

        $this->postJson('/api/tickets/search', self::SEARCH);
    }

    #[Test]
    public function it_refuses_an_empty_version_list(): void
    {
        config(['rest.api_versions.versions' => []]);

        $this->withoutExceptionHandling();
        $this->expectExceptionObject(InvalidConfigException::mustBe('rest.api_versions.versions', 'a non-empty map of version names to lists of ApiVersionChange classes'));

        $this->postJson('/api/tickets/search', self::SEARCH);
    }

    #[Test]
    public function it_refuses_a_version_named_by_an_integer(): void
    {
        config(['rest.api_versions.versions' => ['1' => [], '2' => [ErrorsWereProblems::class]]]);

        $this->withoutExceptionHandling();
        $this->expectExceptionObject(InvalidConfigException::mustBe('rest.api_versions.versions', 'a non-empty map of version names to lists of ApiVersionChange classes, with names that are not integers'));

        $this->postJson('/api/tickets/search', self::SEARCH);
    }
}
