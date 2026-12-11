<?php

namespace Lomkit\Rest\Tests\Feature\Scaffolding;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Lomkit\Rest\Exceptions\InvalidTextSearchException;
use Lomkit\Rest\Facades\Rest;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\FullTextVoucher;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\FullTextVoucherController;
use Lomkit\Rest\Tests\Feature\Text\Engine\Stubs\FullTextVoucherResource;
use Lomkit\Rest\Tests\Fixtures\Ledger\Ledger;
use Lomkit\Rest\Tests\ScaffoldingTestCase;
use Orchestra\Testbench\Attributes\WithConfig;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('scout')]
#[WithConfig('auth.guards.sanctum', ['driver' => 'session', 'provider' => 'users'])]
#[WithConfig('scout.driver', 'database')]
final class CheckTypedWordsEngineTest extends ScaffoldingTestCase
{
    #[\Override]
    protected function fixtures(): array
    {
        return [new Ledger];
    }

    #[Test]
    public function it_reports_the_typed_words_on_a_model_that_searches_full_text_columns(): void
    {
        Route::prefix('api')->group(fn () => Rest::resource('full-text-vouchers', FullTextVoucherController::class)->middleware('auth:sanctum')->register());

        $exitCode = Artisan::call('rest:check', ['controllers' => [FullTextVoucherController::class], '--json' => true], $output = new BufferedOutput);

        $this->assertSame(1, $exitCode);
        $this->assertContains(
            FullTextVoucherResource::class.': '.InvalidTextSearchException::fullTextTypedWords(FullTextVoucherResource::class, FullTextVoucher::class)->getMessage(),
            json_decode($output->fetch(), true)['rows']['problems'],
        );
    }
}
