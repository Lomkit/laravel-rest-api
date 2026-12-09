<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Stubs;

use Lomkit\Rest\Attributes\WithoutPerimeter;
use Lomkit\Rest\Fields\ID;
use Lomkit\Rest\Fields\Text;
use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Text\ScoutEngine;
use Lomkit\Rest\Text\TextSearch;

#[WithoutPerimeter]
class SymbolVoucherResource extends Resource
{
    public static string $model = SymbolVoucher::class;

    #[\Override]
    public function fields(): array
    {
        return [ID::make('id'), Text::make('code'), Text::make('title')];
    }

    #[\Override]
    public function text(): ?TextSearch
    {
        return ScoutEngine::make()->withoutPerimeter();
    }
}
