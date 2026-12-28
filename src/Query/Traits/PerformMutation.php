<?php

namespace Lomkit\Rest\Query\Traits;

use Illuminate\Database\Eloquent\Model;
use Lomkit\Rest\Http\Requests\MutateRequest;
use Lomkit\Rest\Http\Requests\RestRequest;

trait PerformMutation
{
    /**
     * A map of verbose mutation operations to their actual operation names.
     *
     * @var array
     */
    protected $mutateOperationsVerbose = [
        'create' => 'created',
        'update' => 'updated',
    ];

    /**
     * Mutate the model based on the provided parameters.
     *
     * @param array $parameters An array of mutation parameters.
     *
     * @return array An array containing 'created' and 'updated' operations with affected model keys.
     */
    public function mutate(array $parameters = [])
    {
        $operations = [
            'created' => [],
            'updated' => [],
        ];

        foreach ($parameters['mutate'] as $parameter) {
            $operations[$this->mutateOperationsVerbose[$parameter['operation']]][] = $this->applyMutation($parameter)->getKey();
        }

        return $operations;
    }

    /**
     * Apply a mutation to the model based on the provided mutation parameters.
     *
     * @param array $mutation   An array of mutation parameters.
     * @param array $attributes Additional attributes to apply to the model.
     *
     * @return Model The mutated model.
     */
    public function applyMutation(array $mutation = [], $attributes = [], $key = null)
    {
        $allAttributes = array_merge($attributes, $mutation['attributes'] ?? []);

        if ($mutation['operation'] === 'create') {
            $model = $this->resource::newModel();
        } else {
            $model = $this->mutationQuery()->findOrFail($key ?? $mutation['key']);
        }

        $this->resource->authorizeTo(
            $this->mutationAbility($mutation),
            $model
        );

        return $this->mutateModel(
            $model,
            $allAttributes,
            $mutation
        );
    }

    /**
     * Build the query that resolves the models a mutation reaches, within the resource's perimeter.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function mutationQuery()
    {
        $resource = $this->resource;

        // The perimeter runs in a subquery so that an "or" inside it cannot swallow the
        // key constraint appended afterwards, which binds tighter than it does
        return $resource::newModel()::query()
            ->where(function ($query) use ($resource) {
                $resource->mutateQuery(app(MutateRequest::class), $query);
            });
    }

    /**
     * Resolve the ability required to perform the given mutation.
     *
     * sync and toggle persist caller-supplied attributes onto the related model,
     * so they must authorize as an update rather than a view.
     *
     * @param array $mutation An array of mutation parameters.
     *
     * @return string The ability to authorize.
     */
    protected function mutationAbility(array $mutation)
    {
        return match (true) {
            $mutation['operation'] === 'create' => 'create',
            $mutation['operation'] === 'update' => 'update',
            !empty($mutation['attributes'])     => 'update',
            default                             => 'view',
        };
    }

    /**
     * Apply a mutation to the model based on the provided mutation parameters.
     *
     * @param array $mutation   An array of mutation parameters.
     * @param array $attributes Additional attributes to apply to the model.
     *
     * @return array<Model> The mutated model.
     */
    public function mutations(array $mutation = [], $attributes = [])
    {
        $keys = $mutation['key'] ?? [];
        $keys = is_array($keys) ? $keys : [$keys];

        return array_map(
            fn ($key) => $this->applyMutation($mutation, $attributes, $key),
            $keys
        );
    }

    /**
     * Mutate the model by applying attributes and relations.
     *
     * @param Model $model      The Eloquent model to mutate.
     * @param array $attributes The attributes to mutate.
     * @param array $mutation   The mutation array.
     *
     * @return Model The mutated model.
     */
    public function mutateModel(Model $model, array $attributes, array $mutation)
    {
        $relations = $mutation['relations'] ?? [];

        $restRelations = array_filter(
            $this->resource
                ->getRelations(
                    app()->make(RestRequest::class)
                ),
            function ($relation) use ($relations) {
                return isset($relations[$relation->relation]);
            }
        );

        foreach ($restRelations as $restRelation) {
            $restRelation->beforeMutating($model, $restRelation, $relations);
        }

        $this
            ->resource
            ->mutating(app(MutateRequest::class), $mutation, $model);

        $model
            ->forceFill($attributes)
            ->save();

        foreach ($restRelations as $restRelation) {
            $restRelation->afterMutating($model, $restRelation, $relations);
        }

        $this
            ->resource
            ->mutated(app(MutateRequest::class), $mutation, $model);

        return $model;
    }
}
