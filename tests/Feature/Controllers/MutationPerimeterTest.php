<?php

namespace Lomkit\Rest\Tests\Feature\Controllers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Lomkit\Rest\Tests\Feature\TestCase;
use Lomkit\Rest\Tests\Support\Database\Factories\BelongsToManyRelationFactory;
use Lomkit\Rest\Tests\Support\Database\Factories\HasManyRelationFactory;
use Lomkit\Rest\Tests\Support\Database\Factories\ModelFactory;
use Lomkit\Rest\Tests\Support\Models\BelongsToManyRelation;
use Lomkit\Rest\Tests\Support\Models\HasManyRelation;
use Lomkit\Rest\Tests\Support\Models\Model;
use Lomkit\Rest\Tests\Support\Policies\GreenPolicy;

class MutationPerimeterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Gate::policy(Model::class, GreenPolicy::class);
        Gate::policy(HasManyRelation::class, GreenPolicy::class);
        Gate::policy(BelongsToManyRelation::class, GreenPolicy::class);
    }

    public function test_updating_a_model_inside_the_mutate_query(): void
    {
        $mine = ModelFactory::new()->createOne(['string' => 'mine', 'number' => 1]);
        $shared = ModelFactory::new()->createOne(['string' => 'shared', 'number' => 2]);

        $response = $this->mutate([
            ['operation' => 'update', 'key' => $mine->getKey(), 'attributes' => ['number' => 10]],
            ['operation' => 'update', 'key' => $shared->getKey(), 'attributes' => ['number' => 20]],
        ]);

        $response->assertStatus(200);
        $this->assertSame(10, $mine->fresh()->number);
        $this->assertSame(20, $shared->fresh()->number);
    }

    public function test_updating_a_model_outside_an_or_mutate_query_is_not_found(): void
    {
        $mine = ModelFactory::new()->createOne(['string' => 'mine', 'number' => 1]);
        $theirs = ModelFactory::new()->createOne(['string' => 'theirs', 'number' => 2]);

        $response = $this->mutate([
            ['operation' => 'update', 'key' => $theirs->getKey(), 'attributes' => ['number' => 30]],
        ]);

        $response->assertStatus(404);
        $this->assertSame(2, $theirs->fresh()->number);
        $this->assertSame(1, $mine->fresh()->number);
    }

    public function test_creating_a_model_is_not_constrained_by_the_mutate_query(): void
    {
        $response = $this->mutate([
            ['operation' => 'create', 'attributes' => ['name' => 'created', 'number' => 50]],
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('models', ['name' => 'created', 'number' => 50]);
    }

    public function test_a_failed_lookup_rolls_back_the_whole_mutation(): void
    {
        $mine = ModelFactory::new()->createOne(['string' => 'mine', 'number' => 1]);
        $theirs = ModelFactory::new()->createOne(['string' => 'theirs', 'number' => 2]);

        $response = $this->mutate([
            ['operation' => 'update', 'key' => $mine->getKey(), 'attributes' => ['number' => 60]],
            ['operation' => 'update', 'key' => $theirs->getKey(), 'attributes' => ['number' => 61]],
        ]);

        $response->assertStatus(404);
        $this->assertSame(1, $mine->fresh()->number);
        $this->assertSame(2, $theirs->fresh()->number);
    }

    public function test_updating_a_has_many_child_inside_the_related_mutate_query(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $child = HasManyRelationFactory::new()->for($parent)->createOne(['number' => 5]);

        $response = $this->mutateNested($parent, 'hasManyRelation', [
            'operation' => 'update', 'key' => $child->getKey(), 'attributes' => ['number' => 7],
        ]);

        $response->assertStatus(200);
        $this->assertSame(7, $child->fresh()->number);
    }

    public function test_updating_a_has_many_child_outside_the_related_mutate_query_is_not_found(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $otherParent = ModelFactory::new()->createOne(['string' => 'theirs']);
        $child = HasManyRelationFactory::new()->for($otherParent)->createOne(['number' => 900]);

        $response = $this->mutateNested($parent, 'hasManyRelation', [
            'operation' => 'update', 'key' => $child->getKey(), 'attributes' => ['number' => 7],
        ]);

        $response->assertStatus(404);
        $this->assertSame(900, $child->fresh()->number);
        $this->assertSame($otherParent->getKey(), $child->fresh()->model_id);
    }

    public function test_attaching_a_has_many_child_outside_the_related_mutate_query_is_not_found(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $otherParent = ModelFactory::new()->createOne(['string' => 'theirs']);
        $child = HasManyRelationFactory::new()->for($otherParent)->createOne(['number' => 900]);

        $response = $this->mutateNested($parent, 'hasManyRelation', [
            'operation' => 'attach', 'key' => $child->getKey(),
        ]);

        $response->assertStatus(404);
        $this->assertSame($otherParent->getKey(), $child->fresh()->model_id);
    }

    public function test_attaching_a_belongs_to_many_model_inside_the_related_mutate_query(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $related = BelongsToManyRelationFactory::new()->createOne(['number' => 5]);

        $response = $this->mutateNested($parent, 'belongsToManyRelation', [
            'operation' => 'attach', 'key' => $related->getKey(),
        ]);

        $response->assertStatus(200);
        $this->assertSame(1, $parent->belongsToManyRelation()->count());
    }

    public function test_attaching_a_belongs_to_many_model_outside_the_related_mutate_query_is_not_found(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $related = BelongsToManyRelationFactory::new()->createOne(['number' => 900]);

        $response = $this->mutateNested($parent, 'belongsToManyRelation', [
            'operation' => 'attach', 'key' => $related->getKey(),
        ]);

        $response->assertStatus(404);
        $this->assertSame(0, $parent->belongsToManyRelation()->count());
    }

    public function test_syncing_a_belongs_to_many_model_outside_the_related_mutate_query_is_not_found(): void
    {
        $parent = ModelFactory::new()->createOne(['string' => 'mine']);
        $related = BelongsToManyRelationFactory::new()->createOne(['number' => 900]);

        $response = $this->mutateNested($parent, 'belongsToManyRelation', [
            'operation' => 'sync', 'key' => $related->getKey(), 'attributes' => ['number' => 7],
        ]);

        $response->assertStatus(404);
        $this->assertSame(0, $parent->belongsToManyRelation()->count());
        $this->assertSame(900, $related->fresh()->number);
    }

    protected function mutate(array $mutations): TestResponse
    {
        return $this->post(
            '/api/mutation-perimeter-models/mutate',
            ['mutate' => $mutations],
            ['Accept' => 'application/json']
        );
    }

    protected function mutateNested(Model $parent, string $relation, array $nested): TestResponse
    {
        return $this->mutate([
            [
                'operation'  => 'update',
                'key'        => $parent->getKey(),
                'attributes' => [],
                'relations'  => [$relation => [$nested]],
            ],
        ]);
    }
}
