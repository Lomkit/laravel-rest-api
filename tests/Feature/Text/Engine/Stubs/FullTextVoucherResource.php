<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Stubs;

use Lomkit\Rest\Tests\Fixtures\Ledger\VoucherResource;
use Lomkit\Rest\Text\ScoutEngine;
use Lomkit\Rest\Text\TextSearch;

class FullTextVoucherResource extends VoucherResource
{
    public static string $model = FullTextVoucher::class;

    #[\Override]
    public function text(): ?TextSearch
    {
        return ScoutEngine::make()
            ->withoutPerimeter()
            ->keepsTypedWords();
    }
}
