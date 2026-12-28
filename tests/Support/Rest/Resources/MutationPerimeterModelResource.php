<?php

namespace Lomkit\Rest\Tests\Support\Rest\Resources;

use Lomkit\Rest\Http\Requests\RestRequest;
use Lomkit\Rest\Relations\BelongsToMany;
use Lomkit\Rest\Relations\HasMany;

class MutationPerimeterModelResource extends ModelResource
{
    /**
     * A tenant-like perimeter shaped as "mine or shared".
     */
    public function mutateQuery(RestRequest $request, \Illuminate\Contracts\Database\Eloquent\Builder $query)
    {
        $query->where('string', 'mine')->orWhere('string', 'shared');

        return $query;
    }

    public function relations(RestRequest $request): array
    {
        return [
            HasMany::make('hasManyRelation', MutationPerimeterHasManyResource::class),
            BelongsToMany::make('belongsToManyRelation', MutationPerimeterBelongsToManyResource::class),
        ];
    }
}
