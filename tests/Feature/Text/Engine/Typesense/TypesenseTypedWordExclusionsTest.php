<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Typesense;

use Illuminate\Support\Facades\Route;
use Lomkit\Rest\Facades\Rest;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\TypedWordLedgerVoucherController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('scout')]
#[Group('typesense')]
class TypesenseTypedWordExclusionsTest extends TypesenseTestCase
{
    #[\Override]
    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        Route::prefix('api')->group(fn () => Rest::resource('typed-word-ledger-vouchers', TypedWordLedgerVoucherController::class));
    }

    /** @param list<int> $ids */
    #[Test]
    #[DataProvider('exclusions')]
    public function it_lets_the_engine_exclude_a_word_that_starts_with_a_hyphen(string $text, array $ids): void
    {
        $response = $this->search('typed-word-ledger-vouchers', ['text' => ['value' => $text]]);

        $response->assertOk()
            ->assertJsonPath('data.*.id', $ids)
            ->assertJsonPath('total', count($ids));
    }

    /** @return array<string, array{string, list<int>}> */
    public static function exclusions(): array
    {
        return [
            'an exclusion alone matches every other row' => ['-report', [2]],
            'a word and its exclusion' => ['budget -budget', []],
        ];
    }
}
