<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Typesense;

use Illuminate\Support\Facades\Route;
use Lomkit\Rest\Facades\Rest;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\CodedVoucher;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\CodedVoucherController;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\TypedWordVoucherController;
use Lomkit\Rest\Tests\Fixtures\Ledger\Voucher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('scout')]
#[Group('typesense')]
class TypesenseTypedWordsTest extends TypesenseTestCase
{
    /** The default tokenisation of Typesense: no `symbols_to_index`, no `token_separators`. */
    private const array CODED_SCHEMA = [
        'collection-schema' => [
            'fields' => [
                ['name' => 'code', 'type' => 'string', 'sort' => true],
                ['name' => 'title', 'type' => 'string'],
                ['name' => '__soft_deleted', 'type' => 'int32'],
            ],
        ],
        'search-parameters' => ['query_by' => 'code,title'],
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Voucher::query()->create(['id' => 7, 'code' => 'INV-2026-41', 'number' => 7, 'team' => 'red', 'title' => 'Report 87745', 'price' => 2, 'active' => true]);
        Voucher::query()->create(['id' => 8, 'code' => 'INV-2026-50', 'number' => 8, 'team' => 'red', 'title' => 'Report 41120', 'price' => 3, 'active' => true]);
        Voucher::query()->create(['id' => 9, 'code' => 'INV-2026-4100', 'number' => 9, 'team' => 'red', 'title' => 'Jean-Pierre', 'price' => 4, 'active' => true]);
        $this->collections->drop($this->collection);
        CodedVoucher::query()
            ->withTrashed()
            ->get()
            ->searchable();
    }

    #[\Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('scout.typesense.model-settings.'.CodedVoucher::class, self::CODED_SCHEMA);
    }

    #[\Override]
    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        Route::prefix('api')->group(function (): void {
            Rest::resource('coded-vouchers', CodedVoucherController::class);
            Rest::resource('typed-word-vouchers', TypedWordVoucherController::class);
        });
    }

    /** @param list<int> $ids */
    #[Test]
    #[DataProvider('querySyntax')]
    public function it_lets_the_engine_read_its_query_syntax_in_the_typed_words(string $text, array $ids): void
    {
        $response = $this->search('typed-word-vouchers', ['text' => ['value' => $text]]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', $ids)
            ->assertJsonPath('total', count($ids));
    }

    /** @return array<string, array{string, list<int>}> */
    public static function querySyntax(): array
    {
        return [
            'a code, its last part matched as a prefix' => ['INV-2026-41', [7, 9]],
            'a code in quotes, matched exactly' => ['"INV-2026-41"', [7]],
            'a hyphen inside a word' => ['jean-pierre', [9]],
            'a leading hyphen, which excludes the word' => ['-report', [9, 2]],
            'a code in quotes and an exclusion' => ['"INV-2026-41" -report', []],
        ];
    }

    #[Test]
    public function it_sends_the_terms_without_the_query_syntax_by_default(): void
    {
        $response = $this->search('coded-vouchers', ['text' => ['value' => '-report']]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', [8, 7, 5, 4, 3, 1])
            ->assertJsonPath('total', 6);
    }

    #[Test]
    #[DataProvider('termless')]
    public function it_matches_nothing_without_searching_for_a_text_without_terms_when_the_engine_keeps_typed_words(string $text): void
    {
        $this->collections->drop($this->collection);

        $response = $this->search('typed-word-vouchers', ['text' => ['value' => $text]]);

        $response->assertOk()->assertExactJson($this->sqlPage([], 0));
        $this->assertFalse($this->collections->exists($this->collection));
    }

    /** @return array<string, array{string}> */
    public static function termless(): array
    {
        return [
            'a hyphen' => ['-'],
            'an asterisk' => ['*'],
            'symbols between spaces' => [' - * '],
        ];
    }
}
