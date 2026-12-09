<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Typesense;

use Illuminate\Support\Facades\Route;
use Lomkit\Rest\Facades\Rest;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\SymbolVoucher;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\SymbolVoucherController;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\TypedWordVoucherController;
use Lomkit\Rest\Tests\Fixtures\Ledger\Voucher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('scout')]
#[Group('typesense')]
class TypesenseTypedWordsTest extends TypesenseTestCase
{
    private const array SYMBOL_SCHEMA = [
        'collection-schema' => [
            'symbols_to_index' => ['-'],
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
        $this->collections->drop($this->collection);
        SymbolVoucher::query()
            ->withTrashed()
            ->get()
            ->searchable();
    }

    #[\Override]
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('scout.typesense.model-settings.'.SymbolVoucher::class, self::SYMBOL_SCHEMA);
    }

    #[\Override]
    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        Route::prefix('api')->group(function (): void {
            Rest::resource('symbol-vouchers', SymbolVoucherController::class);
            Rest::resource('typed-word-vouchers', TypedWordVoucherController::class);
        });
    }

    #[Test]
    public function it_finds_a_typed_word_whole_when_the_engine_keeps_typed_words(): void
    {
        $response = $this->search('typed-word-vouchers', ['text' => ['value' => 'INV-2026-41']]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', [7])
            ->assertJsonPath('total', 1);
    }

    #[Test]
    public function it_matches_the_terms_of_a_typed_word_across_fields_by_default(): void
    {
        $response = $this->search('symbol-vouchers', ['text' => ['value' => 'INV-2026-41']]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', [8])
            ->assertJsonPath('total', 1);
    }

    /** @param list<int> $ids */
    #[Test]
    #[DataProvider('hyphens')]
    public function it_keeps_a_leading_hyphen_in_the_word_when_the_collection_indexes_it(string $text, array $ids): void
    {
        $response = $this->search('typed-word-vouchers', ['text' => ['value' => $text]]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', $ids)
            ->assertJsonPath('total', count($ids));
    }

    /** @return array<string, array{string, list<int>}> */
    public static function hyphens(): array
    {
        return [
            'a hyphenated word alone' => ['-report', [8, 7, 5, 4, 3, 1]],
            'a word and a hyphenated word' => ['INV-2026-41 -report', [7]],
        ];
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
