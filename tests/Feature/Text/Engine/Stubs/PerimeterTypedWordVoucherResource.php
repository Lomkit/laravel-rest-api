<?php

namespace Lomkit\Rest\Tests\Feature\Text\Engine\Stubs;

use Lomkit\Rest\Fields\ID;
use Lomkit\Rest\Fields\Integer;
use Lomkit\Rest\Fields\Text;
use Lomkit\Rest\Http\Resource;
use Lomkit\Rest\Text\Engine\EngineQuery;
use Lomkit\Rest\Text\ScoutEngine;
use Lomkit\Rest\Text\TextSearch;

class PerimeterTypedWordVoucherResource extends Resource
{
    public static string $model = CodedVoucher::class;

    #[\Override]
    public function fields(): array
    {
        return [ID::make('id'), Text::make('code'), Text::make('title'), Integer::make('number')];
    }

    #[\Override]
    public function text(): ?TextSearch
    {
        return ScoutEngine::make()
            ->filterable(['number'])
            ->perimeter(fn (EngineQuery $query): EngineQuery => $query->whereIn('team', ['red']))
            ->indexAttributes([Text::make('team')])
            ->keepsTypedWords();
    }
}
