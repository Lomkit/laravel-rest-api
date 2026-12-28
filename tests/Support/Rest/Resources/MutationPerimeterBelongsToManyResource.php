<?php

namespace Lomkit\Rest\Tests\Support\Rest\Resources;

use Lomkit\Rest\Http\Requests\RestRequest;

class MutationPerimeterBelongsToManyResource extends BelongsToManyResource
{
    public function mutateQuery(RestRequest $request, \Illuminate\Contracts\Database\Eloquent\Builder $query)
    {
        $query->where('number', '<', 100);

        return $query;
    }
}
