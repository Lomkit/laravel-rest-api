---
name: laravel-rest-api
description: Use this skill when working with the `lomkit/laravel-rest-api` package — building or modifying Resources, Controllers, Actions, Metrics, Instructions, registering REST routes via `Rest::resource()`, or writing client payloads for the `search`, `mutate`, `operate`, `metric`, `details`, `destroy`, `restore` and `force` endpoints. Triggers include the `Lomkit\Rest\` namespace, the `Rest` facade, the `rest:*` artisan commands, and `app/Rest/Resources` / `app/Rest/Controllers` directories.
---

# Laravel Rest API (lomkit/laravel-rest-api)

`lomkit/laravel-rest-api` exposes Eloquent models through a small, fixed set of POST-driven endpoints. Instead of writing one controller per use case, you declare a **Resource** (what is exposed and how it can be queried/mutated) and a thin **Controller** that binds the resource to a route prefix. The package wires CRUD, search, batch mutations, custom actions, soft-delete handling, policy-based authorization and OpenAPI documentation on top of that pair.

Requirements: PHP 8.3+, Laravel 13.30+.

Official documentation: https://laravel-rest-api.lomkit.com/

## When to use this skill

Use this skill when working with the `lomkit/laravel-rest-api` package — building or modifying Resources, Controllers, Actions, Metrics, Instructions, registering REST routes via `Rest::resource()`, or writing client payloads for the `search`, `mutate`, `operate`, `metric`, `details`, `destroy`, `restore` and `force` endpoints. Triggers include the `Lomkit\Rest\` namespace, the `Rest` facade, the `rest:*` artisan commands, and `app/Rest/Resources` / `app/Rest/Controllers` directories.

## Features

- **Resource**: declares the shape of an Eloquent model's API (fields, relations, scopes, validation, lifecycle hooks). Generate with:

  ```bash
  php artisan rest:resource UserResource --model=User
  ```

- **Controller**: a thin binding between a route prefix and a Resource (`$resource`); it has no hooks: endpoint events live on the resource. Generate with:

  ```bash
  php artisan rest:controller UsersController --resource=UserResource
  ```

- **Routing**: register all REST endpoints (`details`, `search`, `mutate`, `operate`, `metric`, `destroy`, optional `restore`/`force`) for a model with a single call:

  ```php
  Rest::resource('users', \App\Rest\Controllers\UsersController::class);
  ```

- **Search**: filterable, sortable, paginated reads with nested relation includes, aggregates, scopes, per-row policy gates and an opt-in text search (`LIKE`, the full-text index of the database, or a Laravel Scout search engine) via `POST /{resource}/search`.
- **Searching outside HTTP**: `Rest::search(TicketResource::class)->as($user)->payload($search)` replays a client search payload from a job or a command, with the validation, perimeter and policies of the endpoint; `page()` returns the models, `render()` the endpoint body, `lazy()` every rendered row by chunks (exports).
- **Mutate**: batched create/update plus relation operations (`attach`, `detach`, `sync`, `toggle`, `delete` of child rows) in one request via `POST /{resource}/mutate`, which can return the written rows (`response`) and refuse an update of a row changed since the client read it (`versioned()`, `409`).
- **Actions**: custom mutators exposed under `/{resource}/actions/{uriKey}`, runnable on the models that `search` matches, on an explicit list of ids, or on no model (`ActionTarget`). Generate with:

  ```bash
  php artisan rest:action SendWelcomeNotificationAction
  ```

- **Instructions**: custom query refinements invoked from the `search` payload's `instructions` key. Generate with:

  ```bash
  php artisan rest:instruction OddEvenIdInstruction
  ```

- **Soft-delete endpoints**: opt-in `restore` and `force` routes via `->withSoftDeletes()` chained on `Rest::resource(...)`.
- **Authorization**: automatic per-model Policy checks (`viewAny`, `view`, `create`, `update`, `delete`, `restore`, `forceDelete`, and the link abilities a relation declares) plus client-requested per-row `gates`, with the abilities that a resource declares in `gates()`. Class-level checks (`viewAny` of every reached resource, `create`) run before validation, so a denied check answers `403` before any `422`. Row checks of `mutate` run in one batch before the first write.
- **Custom Response**: override the output shape per Resource via `public static string $response = UserResponse::class;`. Generate with:

  ```bash
  php artisan rest:response UserResponse
  ```

- **OpenAPI documentation**: Scramble documents every endpoint of the resources; the package registers its documentation itself.
- **Precognition**: live form validation (`Precognition: true` header) short-circuits the request after validation when `rest.precognition.enabled = true`.
- **Request size limits**: each list of a request accepts a limited number of entries, filters nest up to 1 level and includes and relation operations up to 3 levels, four totals bound one search and one request, and a filter value takes a limited number of characters, all set in `rest.limits` (`config/rest.php`): `sizes` for the lists, `depths` for the nesting of filters, includes and relations, `totals` for the four totals, `lengths` for the patterns and the other string values, and `sizes.rows` for the rows of one search page or mutation response. A value over its length is a `422` on that value. A list over its limit is one `422` on that list. `sizes.groups` bounds a response instead: the parts of a partition and the splits of a trend, 100 by default.
- **UTF-8**: every string value and every key of a request, query string included, must be valid UTF-8: another one is a `422` on its path (`The mutate.0.attributes.name field must be valid UTF-8.`; a key shows `?` in place of its invalid bytes), answered alone, before the rules of the request read the input.

## If the package is installed

- **Default to extending it** for new endpoints — generate a `Resource` + `Controller` and register with `Rest::resource(...)` rather than adding a plain Laravel controller for the same model.
- **Match existing patterns** in `app/Rest/` — base classes (`app/Rest/Resources/Resource.php`), naming, hook overrides, and the project's `perimeterQuery` conventions usually carry tenant or visibility constraints that you must preserve.
- **Don't mix paradigms for the same model.** If `UserResource` is already exposed via this package, don't add `Route::apiResource('users', ...)` alongside it — the two authorization models will diverge.
- **Prefer Actions/Instructions over custom controller methods.** See "Working conventions and gotchas" below.

If the package is **not** installed and the user explicitly asks for it, install per "Installation & bootstrapping" below. Otherwise, don't push it on a project that hasn't opted in — recommend it only when the use case (rich filtering, batch mutations, schema introspection) clearly matches.

## When to reach for this package

- The app needs rich filterable/sortable list endpoints with nested relation loading.
- You want batch create/update/attach/detach/sync in a single request.
- You want custom mutators (`actions`) and query refiners (`instructions`) exposed in a uniform way.
- You want policies + gates surfaced automatically to the client.

## Installation & bootstrapping

```bash
composer require lomkit/laravel-rest-api
php artisan vendor:publish --tag="rest-config"   # publishes config/rest.php
php artisan rest:quick-start                     # optional: asks which models to expose, then writes their resources, controllers, policies that allow every ability and routes behind auth:sanctum (or --guard)
```

`rest:quick-start` protects its routes with the `sanctum` guard, or with `--guard=<name>`: `api` means Laravel Passport when `config/auth.php` does not define it or gives it the `passport` driver, any other guard of `config/auth.php` is used as it is, and an undefined guard stops the command before any write. It runs `php artisan install:api` (Laravel Sanctum), or `install:api --passport` for Laravel Passport, when `routes/api.php` is missing, or when it adds routes and the package of the guard is missing (no `sanctum` guard, no `Laravel\Passport\Passport` class), after a confirmation or with `--install-api`. With another guard and no `routes/api.php`, it runs `install:api`, which also installs Laravel Sanctum. When an install is needed and `--guard` is not passed, it first asks `Which guard should protect the API routes?` (default `sanctum`), also with `--install-api`, which only skips the install confirmation: pass `--guard` to skip the guard question. After `install:api --passport`, define the `api` guard with the `passport` driver in `config/auth.php`: the command says so and never edits that file. With an existing `routes/api.php`, `install:api` keeps the file and prints `API routes file already exists.`, and the run goes on when it exits 0. Without interaction, name the models: `php artisan rest:quick-start -n --model=Post --model=Tag --install-api`. A related model that is not chosen is skipped, with the `--model` option to add. Without a terminal (CI, scripts, agents), pass `--model` and `--install-api` too: the command never answers its own questions. It stops before any write when the routes are cached (run `php artisan route:clear` first), when existing routes already use the URIs or names of the new ones (for example `Route::apiResource('posts', ...)`), or when the routes it adds for two chosen models would get the same resource name (for example `App\Models\Note` and `App\Models\Archive\Note`, both `notes`): expose them in separate runs, or rename one. It also stops before any write when Gate would not discover the policy it generates for a model, such as a model outside the application namespace: register that model's policy with `Gate::policy()` first. A run that adds no route reads the guard of its outro from the `->middleware('auth:<guard>')` of the existing routes, or uses `sanctum`. The command keeps existing files, never edits the user model (add the `HasApiTokens` trait of Laravel Sanctum or Laravel Passport yourself), checks the routes and policies in a fresh process and exits 1 when something blocks. The generated policies let signed-in users do everything: edit them before production.

The `RestServiceProvider` and `Rest` facade are auto-registered via composer's `extra.laravel`.

### Translations

Every message that the package writes for a client (its validation texts, the action caps, the default denial, the 409 conflict) is a line under the `rest` namespace: `rest::validation.*`, `rest::actions.*`, `rest::errors.*`. The package ships `en` only and follows the locale of the request. `php artisan vendor:publish --tag="rest-lang"` copies the files to `lang/vendor/rest` to reword them; translate them in `lang/vendor/rest/<locale>`, for example `lang/vendor/rest/fr`. Exception messages for developers stay English, and field labels stay the request paths unless `label()` or `attributes()` names them.

## Core concepts

### 1. Resource — `app/Rest/Resources/{Name}Resource.php`

A Resource declares the **shape of what the API exposes** for an Eloquent model. Generate one with:

```bash
php artisan rest:resource UserResource --model=User
php artisan rest:resource UserResource --model=User --generate   # one field per column of the users table, plus the relations that have a resource
```

Override these methods. They take no argument: a list that depends on the user reads `$this->request()->user()`. `fields()`, `relations()`, `scopes()`, `limits()`, `actions()`, `instructions()`, `text()` and `gates()` run once per request, the first time the package reads them, and the resource keeps nothing between requests:

- `fields()` — list of typed `Lomkit\Rest\Fields\*` objects the client may select / filter / sort / mutate on: `ID`, `Text`, `Number`, `Integer`, `Boolean`, `Date`, `DateTime`, `Enum`, `Json`, or an app type extending `Field`. Strings and duplicate names throw `InvalidFieldException`. `$this->definition()->fields()` returns a `FieldSet`; `->names()` gives the list of names. A `DateTime` value with an offset (`2026-10-12T08:00:00+02:00`) is converted to `config('app.timezone')` in filters, writes (pivot fields too) and inputs; a value without an offset is read in that zone, and a `Date` value keeps the day as sent.

  ```php
  use Lomkit\Rest\Fields\{ID, Integer, Text};

  public function fields(): array
  {
      return [ID::make('id'), Text::make('name'), Integer::make('price'), Text::make('note')->nullable()];
  }
  ```

  How a search reads a field depends on its declaration:

  ```php
  use Illuminate\Contracts\Database\Eloquent\Builder;

  ID::make('id')->sortable(false),                     // returned, 422 in sorts and aggregates
  Text::make('api_token')->writeOnly(),                // never returned, 422 in selects, sorts, filters and aggregates
  Text::make('delivery_address')->inputOnly(),         // never returned, 422 in selects, sorts, filters and aggregates
  DateTime::make('created_at')->selectable(false),     // not returned, 422 in selects, sorts, filters, min/max/avg/sum
  Json::make('settings'),                              // returned, 422 in sorts, filters, min/max/avg/sum
  Text::make('summary')->nullable(),                   // the Text operators, plus is null and is not null
  Text::make('slug')->filterable(false),               // 422 in filters
  Text::make('full_name')
      ->virtual()                                      // not returned, 422 in selects and aggregates
      ->sortUsing(fn (Builder $query, string $direction) => $query
          ->orderBy('last_name', $direction)
          ->orderBy('first_name', $direction))
      ->filterable(['=', 'like'])                      // these operators only
      ->filterUsing(fn (Builder $query, string $operator, mixed $value) => $query
          ->where('first_name', $operator, $value)
          ->orWhere('last_name', $operator, $value)),
  ```

  - Selectable fields (not `writeOnly()` or `inputOnly()`, not `selectable(false)`, and not `virtual()` unless it declares `resolveUsing()`) are the only ones `selects` accepts and the ones a row returns without `selects`, at every include level. `resolveUsing(fn (Model $model): mixed => ...)` gives a field its value: the callback receives the model of the row, runs once per returned row, and its value is sent in the type of the field, as a column value is (a `Json` field does not decode it). `requires(['first_name', 'last_name'])` lists the columns the callback reads; they load when the field is returned. A field that is not a column must be `virtual()`, and `$appends` never reach a row: return an appended value through `resolveUsing()`.
  - Sortable fields are the only ones `sorts` accepts: `Json`, `sortable(false)`, `writeOnly()` and `inputOnly()` fields and `virtual()` fields without `sortUsing()` are refused, and so are `selectable(false)` fields not declared `sortable()`. `sortUsing()` replaces the column order of its field (and makes a virtual or write-only field sortable); its callback receives the Eloquent query, on an include as well, and `asc` or `desc`. The other fields order by their qualified column (`posts.views`).
  - Filterable fields are the only ones `filters` accepts: `Json`, `filterable(false)` and `inputOnly()` fields, and `virtual()` or `writeOnly()` fields without `filterUsing()` are refused, and so are `selectable(false)` fields not declared `filterable()` (`The selected search.filters.0.field is invalid.`). The operators come from the field type, `nullable()` adds `is null` and `is not null`, and `filterable([...])` narrows them (an operator the type does not have throws `InvalidFieldException`). `filterUsing()`, a closure or a `Lomkit\Rest\Contracts\Filter` object, replaces the column condition of its field, also at the end of a relation path (`author.full_name`): it receives the Eloquent query, the operator as a string and the value as sent, and its conditions stay in their own group. The other fields compare their qualified column (`posts.views`, or the pivot table for a pivot field).
  - Searchable fields (`searchable()`) are the ones a text search reads, see "Text search" below. Only `Text` fields (and app types extending `Text`) can be searchable; `searchable()` on another type, a `virtual()`, a `writeOnly()` or an `inputOnly()` field throws `InvalidFieldException`, in any order of the calls.

  How a mutation writes a field depends on its declaration too (see the `mutate` payload below):

  ```php
  use Illuminate\Database\Eloquent\Model;
  use Illuminate\Support\Str;

  ID::make('id'),                                      // refused on create and update
  ID::make('uuid')->creatable(),                       // a key the client sends on create
  Text::make('title')
      ->rules('max:255')
      ->creationRules('required')
      ->updateRules('filled'),
  Number::make('rating')->nullable(),                  // a number or null
  DateTime::make('created_at')->readonly(),            // refused on create and update
  Text::make('slug')->updatable(false),                // written on create only
  Text::make('delivery_address')->inputOnly(),         // validated, handed to the hooks, never written
  Enum::make('status')->offered([PostStatus::Draft, PostStatus::Published]), // the other cases are read and filtered, refused on writes
  Text::make('full_name')
      ->virtual()                                      // written through its callback only
      ->fillUsing(function (Model $author, mixed $value): void {
          $author->forceFill(['first_name' => Str::before((string) $value, ' '), 'last_name' => Str::after((string) $value, ' ')]);
      }),
  ```

  `inputOnly()` declares a resource field that is not a column: `mutate` validates its value by its type and rules, `creatable()`, `updatable()` and `readonly()` apply, and the value reaches `$entry->attributes` in `mutating()` and `mutated()` and the `Changes` of the `update` policy (`update`, `sync`, `toggle`), never the model (the draft of a `create` check does not hold it: refuse a value with rules or in `mutating()`). An entry that only sends input-only values runs its hooks and writes no column unless a hook sets one (no query, `updated_at` unchanged). The field is never selected, sorted, filtered, searched, aggregated or returned; `/details` and the OpenAPI document show it as a write-only field. It takes no `fillUsing()`, `resolveUsing()`, `filterUsing()`, `sortUsing()`, `searchable()`, `filterable()`, `sortable()` or `selectable()` (`InvalidFieldException`, in any order of the calls; `filterable(false)`, `sortable(false)` and `selectable(false)` are accepted); `virtual(false)` and `writeOnly(false)` do not undo it, `inputOnly(false)` does. `default()` does nothing on it, as on every resource field, and it has no effect on action, instruction or scope fields.

  `Enum::make(...)->offered()` takes a list of cases or a closure (`fn (PostStatus $status): bool => $status !== PostStatus::Archived`); without it, every case is offered. A case left out (a withdrawn case that old rows still hold) stays readable, filterable and sortable, and writes refuse it with `The selected {key} is invalid.` on its key: `mutate` attributes at every level, pivot fields, action, instruction and scope fields, Precognition included. The document lists the offered cases in the create, update, pivot and input schemas and every case in the records and filters; details add `offered` next to `values`. A case of another enum or a list that offers no case throws `InvalidFieldException` when the offered cases are first read. An app field type documents the values that writes accept with `toWriteSchema()` (`toSchema()` by default).

  `label()` names a field in validation messages, and `messages()` replaces Laravel's text for its rules, keyed by rule name (a rule object by its snake class name, such as `enum`). They apply to `mutate` attributes at every level, pivot fields, action and instruction fields and scope parameters; error keys do not change. The package uses them as given: pass `__()` to translate them. A key is named by the request's `attributes()`, then the field's `label()`, a `validation.attributes` line of the full key or of a pattern, for an action or instruction field `validation.attributes.{name}` or else its name in snake case with spaces, and then, for a key the package parses, the key as written. A rule's text comes from the request's `messages()` for the key and the rule (`mutate.*.attributes.email.unique`), then the field's `messages()`, a request message keyed by the rule or the key alone, a `validation.custom` line and Laravel's line. For a rule object (an `Enum` field's rule, a `ValidationRule` class, a closure), a request message keyed by the key alone, the class name or `{key}.{class name}` comes before the field's message, and no `validation.custom` line applies.

  ```php
  Text::make('email')
      ->label(__('email address'))                     // "The email address field is required."
      ->creationRules('required', 'unique:users,email')
      ->messages(['unique' => __('This :attribute is already registered.')]),
  ```
- `relations()` — array of `Lomkit\Rest\Relations\*` instances declared with `::make('relationName', TargetResource::class)`. Only declared relations are includable/mutatable.
- `scopes()` — `Lomkit\Rest\Scopes\Scope` objects naming the model's local scopes (`scopeX()` methods or `#[Scope]` methods) the client may invoke. Builder methods and macros such as `withTrashed` cannot be called as scopes. `fields()` declares the scope parameters, in the order of the scope method's arguments; strings throw `InvalidScopeException`.

  ```php
  use Lomkit\Rest\Fields\{Date, Integer};
  use Lomkit\Rest\Scopes\Scope;

  public function scopes(): array
  {
      return [
          Scope::make('publishedSince')->fields([Date::make('since')]),           // scopePublishedSince(Builder $query, CarbonImmutable $since)
          Scope::make('popular')
              ->fields([Integer::make('min_views')->default(100)])
              ->meta(['label' => 'Popular']),
      ];
  }
  ```
- `limits()` — allowed `limit` values (default `[10, 25, 50]`). The `$defaultLimit` property (`50`) sizes a page sent without `limit`, and `$includeLimit` (`10`) the rows of each parent row in an include of this resource sent without `limit`. Both must be values of `limits()`, or the resource throws `InvalidResourceException` when its limits are first read. `$maxTotal` (`null`: exact count) caps the count of a SQL search: with `public ?int $maxTotal = 10000;` the count reads at most 10,001 rows, and the pages answer `"total_capped": true` after `total` (then `10000`) when more rows match, `false` otherwise; it must be at least the largest value of `limits()`.
- `actions()` — `Lomkit\Rest\Actions\Action` classes (`CloseTickets::class`) or instances, each with its own route `/actions/{uriKey}`; read when the routes register, so keep the list the same for every user.
- `instructions()` — `Lomkit\Rest\Instructions\Instruction` classes (`HeldByInstruction::class`), or instances for one built with arguments or reused with other settings, exposed under the `instructions` search key; the container builds every class of the list the first time a request reads the instructions of the resource.
- `text(): ?\Lomkit\Rest\Text\TextSearch` — the text search strategy of `search.text` (`Contains::make()`, `FullText::make()` or `ScoutEngine::make()`), `null` by default (no text search). See "Text search" and "Search engines" below.
- `gates(): array` — the names of extra policy methods that `search.gates` accepts next to the built-in abilities, `[]` by default. See "2. Gates" below.
- `alwaysSelect(): array` — the columns of the table that every search of the resource loads without returning them (`[]` by default): the columns that a policy, an accessor, an observer, a hook or `map()` reads.
- `rules(): array`, `createRules(): array`, `updateRules(): array` — resource-level rules applied during mutate, for rules that compare attributes and for nested keys (`metadata.source`). Put the rules of one attribute on its field instead. Each key gets one list: the field rules, then `createRules()` (on `create`) or `updateRules()` (on `update`, `sync`, `toggle`), then `rules()`; pipe strings are split first. The three methods are read once per request, so every entry shares the rule objects they return. For a rule that depends on the entry, use `\Lomkit\Rest\Mutations\Contextual::rule(fn (MutationContext $mutation) => Rule::unique(Post::class, 'title')->ignore($mutation->key))` or a rule object that implements `\Lomkit\Rest\Mutations\MutationAwareRule` (`setMutation(MutationContext $mutation): static`, called on a clone per entry); `MutationContext` holds the `operation`, `key` and `depth` of the entry. A `Rule::when()` condition reads the attributes of its entry. The same holds for field rules.
- `defaultOrderBy()` — default sort (defaults to the model key in descending order, `[$model->getKeyName() => 'desc']`); a column may name its table (`posts.views`).
- `detailsMeta(): array` — keys that the details response returns under `meta` (`{}` by default), computed on each details request for its user. See "`details` endpoint" below.
- `searchMeta(SearchContext $search, LengthAwarePaginator $page): array` — keys that a search page returns in its `meta` (`[]` by default), after `searched()`. See "Response" in the `search` payload below.
- Resource hooks (model-lifecycle), inside the endpoint's transaction: `mutating(MutationNode $entry, Model $model): void` and `mutated()` receive the entry of `payload()` (`operation`, `key`, `attributes`, `pivot`, `withoutDetaching`, `relations`, `type`), whose `attributes` hold the values of `inputOnly()` fields, which the model never receives. The attributes that the client sends are written after `mutating()`: a column that the hook fills must not also be a writable field, or the sent value overwrites the value of the hook; declare that column `readonly()`, `creatable(false)` or `updatable(false)`, or leave it out of `fields()`. The other hooks: `destroying(Model $model): void`, `destroyed`, `restoring`, `restored`, `forceDestroying`, `forceDestroyed` receive the row. They take no request: read it with `$this->request()`. `mutating`/`mutated` run for each row that an entry writes, at every level, on the resource of that row: a `create`, an `update`, an entry with `attributes`, and an `attach`/`detach`/`sync`/`toggle` entry whose own `relations` change. They do not run for a target that is only linked (no `attributes`, no `relations`).
- Endpoint events (one per endpoint moment, typed payload, return `void`): `describing()`, `described(array $details)`, `searching(SearchContext $search)` (also for the search of an action or a metric; throw `ValidationException` for a 422 before any query), `searched(LengthAwarePaginator $page)` (on a search engine page, the rows can hold a row that the `RestrictsQueries` restrictions would exclude while the index still matches it), `mutatingAll(array $entries)` (`MutationNode` list) and `mutatedAll(array $operations)` inside the mutate transaction, `operating(Action $action, ActionFields $fields)` and `operated(Action $action, ActionFields $fields, int $impacted)` around the chunks (inside the transaction of `ActionTransaction::Whole`; `respond()` after), `destroyingAll(Collection $models)` / `destroyedAll()` and the `restoring`/`forceDestroying` twins inside the deletion transaction. They run after the entry checks and validation, the events that receive rows after the row checks; a throw inside a transaction rolls it back. Read the request with `$this->request()`.
- Laravel events (`Lomkit\Rest\Events`, `Event::listen()`, every resource; filter with `$event->resource === TicketResource::class`): `ResourceMutated` (`resource`, `operations` as arrays), `ResourceDestroyed` / `ResourceForceDestroyed` (`resource`, `model` class, `keys`), `ResourceRestored` (`resource`, `models`), `ActionOperated` (`resource`, `action` class, `uriKey`, `fields` values by name, `impacted`, `batch`); `resource` is the class of the resource. Dispatched once per request after the commit (`ShouldDispatchAfterCommit`): never for a rolled-back write or a retried attempt; `ActionOperated` after a run that ends without error (a queued action: in the request, once the jobs are queued). Read-only: refuse a write in the resource events. A listener may implement `ShouldQueue`: the events serialize (`ResourceRestored` reloads its rows in the worker). `KeysOutOfReach` (`resource`, `model`, `endpoint` as an `Endpoint` case, `keys` and their payload `paths` such as `mutate.0.relations.tags.1.key`, at most 50 each with `capped`, `guard`, `user` identifier) is dispatched at once, during validation, when keys of a request are not in the `perimeterQuery()` of their resource (`mutate` entry and relation keys, the `resources` of an action, `destroy`, `restore`, `forceDestroy`, Precognition included): once per resource and request, before the `422`, which it does not change; keys refused for their type or a repeat dispatch nothing.

**Recording each written row**: write the record (a history row, say) from the resource hooks, which run inside the transaction of the endpoint: a throw in a hook or later in the request rolls back the write and the record together, and a deadlock retry (`rest.transactions.attempts`) runs the hooks again after rolling back what the failed attempt wrote. On `mutate`, use `mutated()`: `$entry->attributes` and `$entry->relations` (the nodes of each relation: `operation`, `key`, `pivot`, `relations`) say what the request changed for `$model`, whose row and relations are written by then; read the relation in `mutated()` for the rows now attached. Record a link to a target that is only linked, a moved child and a child `delete` from the entry of the parent row, since they run no hook of their own. On `destroy`, `restore` and `forceDestroy`, use `destroyed()`, `restored()` and `forceDestroyed()`, once per row. In an action, write the records inside `handle()`, in the transaction of its chunk or run (`ActionTransaction::None` opens none). The Laravel events run after the commit: keep them for work outside the database. An extension records the writes of every resource with `ObservesWrites`, after the commit (see Extensions).

A model that uses `Laravel\Scout\Searchable` gives its resource no text search by itself: declare `text()` with `ScoutEngine::make()`, see "Search engines" below.

The Resource also has typed static properties (PHP requires the `string` type when you redeclare them):
- `public static string $model = Post::class;` — the Eloquent class (required: a resource without it throws `InvalidResourceException`). Read it with `PostResource::modelClass()`.
- `public static string $response = \Lomkit\Rest\Http\Response::class;` — override with a subclass of `Lomkit\Rest\Http\Response` to customise output (see "Custom Response").

Resources extending `app/Rest/Resources/Resource.php` (generated via `rest:base-resource`) may override:
- `perimeterQuery` — the rows that exist for the client (tenant scoping, soft-visibility, etc.), on every endpoint: apply the constraints to `$query` itself and return it; the package ignores the returned builder. It applies to searches and actions, at every level (a text search on a search engine takes its rows from the index perimeter instead), and limits the keys that `mutate` accepts, at the root and under relations, and the keys of the deletion endpoints: they are checked during validation, with one query per resource class, a key it leaves out is a `422` (`The selected mutate.0.key is invalid.`), and the rows it returns are the rows that the write changes. It reads the endpoint's request with `$this->request()`: branch on `$this->request()->endpoint()` to let one endpoint reach rows that the others leave out. A row the client may see but not change is a policy matter (`403`), not a perimeter one. A resource that does not override it shows every row to users who pass `viewAny`: `rest:check` reports it, unless the class (or a parent) carries `#[\Lomkit\Rest\Attributes\WithoutPerimeter]`.

  ```php
  use Illuminate\Contracts\Database\Eloquent\Builder;

  public function perimeterQuery(Builder $query): Builder
  {
      return $query->where('team_id', $this->request()->user()->team_id);
  }
  ```
- `performDelete(Model $model): void`, `performRestore(Model $model): void`, `performForceDelete(Model $model): void` — override the actual operation on a model.

**Anything not declared in `fields()` / `relations()` / `scopes()` / `actions()` / `instructions()` is rejected.** This is the security model — don't bypass it.

### 2. Controller — `app/Rest/Controllers/{Name}sController.php`

```bash
php artisan rest:controller UsersController --resource=UserResource
```

Generated controllers are intentionally tiny:

```php
use App\Rest\Resources\UserResource;

class UsersController extends Controller
{
    public static string $resource = UserResource::class;
}
```

`$resource` keeps its `string` type. A controller without it throws `InvalidControllerException` when `Rest::resource()` registers its routes; read it with `UsersController::resourceClass()`.

Controllers have no hooks. Put request-level code in the resource's endpoint events (above): `searching(SearchContext $search)` refuses a search with a `ValidationException` (a 422): `$search->filtersOn()`, `sortsOn()` (a field, a relation path such as `author.last_name`, or an aggregate key), `scopes()` and `includes()` read the validated search, nested groups flattened and relation group filters prefixed (`posts.status`, with `exists`). Editing the request input in an event changes nothing.

### 3. Routing

In `routes/api.php`:

```php
use Lomkit\Rest\Facades\Rest;

Rest::resource('users', \App\Rest\Controllers\UsersController::class);

// Opt into soft-delete routes (off by default):
Rest::resource('posts', \App\Rest\Controllers\PostsController::class)->withSoftDeletes(); // both restore + force
// or selectively:
Rest::resource('posts', \App\Rest\Controllers\PostsController::class)->withSoftDeletes('restore');
```

The name must be one URI segment (letters, digits, `-`, `_`). Dotted names (`users.posts`) and slashed names (`admin/users`) throw `InvalidResourceRouteException`: wrap the call in `Route::prefix('admin')` instead. `Rest::resource()` takes two arguments.

`Rest::resource()` returns a builder with these options. Endpoint keys are `details`, `search`, `mutate`, `operate`, `metric`, `destroy`, `restore`, `forceDestroy` and `batch` (or the `Lomkit\Rest\Http\Routing\Endpoint` cases); an unknown key throws. The result does not depend on the call order.

```php
Rest::resource('posts', PostsController::class)
    ->withSoftDeletes('restore')                 // restore and/or forceDestroy; none = both
    ->withBatchProgress()                        // GET /posts/actions/{action}/batches/{batch}
    ->except('destroy')                          // or ->only('details', 'search')
    ->names('blog.posts')                        // name prefix; ->names([...]) or ->name('search', 'posts.find') for exact names
    ->middleware('verified')                     // added after the package middleware
    ->middlewareFor('operate', 'throttle:5,1')   // added after the resource middleware, before each action's own
    ->withoutMiddleware('verified')              // or ->withoutMiddlewareFor('details', 'verified')
    ->register();                                // optional: routes register when the builder is released
```

`Rest::resource()` registers these routes. `Route::resourceVerbs()` changes the verbs through the keys `search`, `mutate`, `actions`, `metrics`, `restore` and `forceDestroy` (each must be one URI segment):

| Method | URI | Endpoint | Purpose |
| --- | --- | --- | --- |
| `GET` | `/users` | `details` | Schema for the resource: fields, limits and meta, the rest (relations, scopes, actions, metrics, instructions, rules, text search, gates, confirmations, authorizations) with `?with=` |
| `POST` | `/users/search` | `search` | Filterable/sortable/paginated read |
| `POST` | `/users/mutate` | `mutate` | Batch create/update + relation operations |
| `POST` | `/users/actions/{uriKey}` | `operate` | Run a custom action: one route per action, named `{name}.operate.{uriKey}`, with the action's own middleware |
| `POST` | `/users/actions/{action}` | `operate` | Unknown keys: `403` without `viewAny`, else `404` (named `{name}.operate`) |
| `POST` | `/users/metrics/{uriKey}` | `metric` | Compute a metric: one route per metric, named `{name}.metric.{uriKey}`, with the metric's own middleware |
| `POST` | `/users/metrics/{metric}` | `metric` | Unknown keys: `403` without `viewAny`, else `404` (named `{name}.metric`) |
| `DELETE` | `/users` | `destroy` | Batch (soft-)delete |
| `POST` | `/users/restore` | `restore` | Opt-in via `withSoftDeletes()` |
| `DELETE` | `/users/force` | `forceDestroy` | Opt-in via `withSoftDeletes()` |
| `GET` | `/users/actions/{action}/batches/{batch}` | `batch` | Opt-in via `withBatchProgress()`: progress of a batched action |

Every route carries the `EnforceExpectsJson` middleware, which adds `application/json` to the `Accept` header, so errors come back as JSON. Group middleware runs before it. Route names only have to be unique within one resource; two resources with the same name or URI still overwrite each other, as with Laravel routes. Laravel Precognition is supported when `rest.precognition.enabled = true` — clients send `Precognition: true` and the request returns `204` after validation without touching the controller body, or `422` with errors. The checks made before validation still run, so a denied check answers `403` first.

## `details` endpoint

`GET /api/artworks` describes the resource. It lists what the declarations of the resource (`fields()`, `relations()`, `scopes()`, `actions()`, `metrics()`, `instructions()`, the rules methods, `text()` and `gates()`) return for the current request, which can depend on `$this->request()->user()`. It checks `viewAny`, then answers a base: `fields` (each with `name`, `label`, `type`, `nullable`, and `values` for an `Enum`, plus `offered` when `offered()` leaves cases out), `limits` and `meta`:

```json
{"data": {
  "fields": [
    {"name": "id", "label": null, "type": "id", "nullable": false},
    {"name": "title", "label": "Title", "type": "text", "nullable": false},
    {"name": "medium", "label": null, "type": "enum", "nullable": false, "values": ["oil", "ink", "watercolor"]}],
  "limits": [10, 25, 50],
  "meta": {}
}}
```

The query parameter `with` adds the rest, as a comma-separated list of sections (`actions`) and parts of a section (`actions.authorized`). A part adds its section with its base keys. A repeated value counts once, and an empty `with` answers the base. Any other value, a third level (`actions.fields.rules`) or a list (`with[]=`) answers `422` on `with`, with the accepted values in the message. Nothing that is not asked for is computed: without `authorizations`, `actions.authorized` or `metrics.authorized`, details calls no policy but `viewAny`.

| `with` | Adds |
| --- | --- |
| `fields.capabilities` | `select`, `sort`, `group`, `measures`, `create`, `update` on each field |
| `fields.filter` | `filter.operators` on each field |
| `fields.rules` | `rules` (`all`, `create`, `update`) on each field |
| `fields.meta` | `meta` on each field |
| `relations` | each relation: `resource`, `relation`, `name` (plus `types` and `morph` on a `MorphTo`) |
| `relations.constraints` | `constraints` |
| `relations.operations` | `operations` |
| `relations.pivot_fields` | `pivot_fields`, on many-to-many relations only, with every key of a field entry |
| `actions` | each action: `name`, `uriKey`, `target`, `destructive`, `confirm`, `confirmation` |
| `actions.fields` | `fields`, the input entries of the action |
| `actions.authorized` | `authorized` (a policy call per ability of the actions) |
| `actions.meta` | `meta` |
| `metrics` | each metric: `name`, `uriKey`, `type`, `ranges` |
| `metrics.authorized` | `authorized` (a policy call per ability of the metrics) |
| `metrics.meta` | `meta` |
| `instructions` | each instruction: `name`, `uriKey`, `text` |
| `instructions.fields` | `fields`, the input entries of the instruction |
| `instructions.meta` | `meta` |
| `scopes` | each scope: `name` |
| `scopes.fields` | `fields`, the input entries of the scope |
| `scopes.meta` | `meta` |
| `rules` | the rules of the resource |
| `text` | the text search (`null` without one) |
| `gates` | the names that `search.gates` accepts |
| `confirmations` | `mutate`, `destroy`, `restore`, `forceDestroy` (these two when the model uses `SoftDeletes`): `true` when the resource declares the confirmation hook of that write |
| `authorizations` | the class-level abilities, for the user of the request (policy calls) |

Ask for what the screen shows:

```
GET /api/orders?with=fields.capabilities,fields.filter,scopes.fields,actions.authorized
GET /api/orders?with=fields.capabilities,fields.rules,relations.operations,relations.constraints,authorizations
GET /api/orders?with=actions.fields,actions.authorized
```

The first one serves a list screen (sortable and filterable columns, scopes, bulk action buttons), the second a create or edit form, the third the window of an action. With every value, and a `collector` morph-map alias:

```json
{"data": {
  "actions": [{"name": "Retire Artworks", "uriKey": "retire-artworks", "target": "search",
    "fields": [{"name": "notify", "label": null, "type": "boolean", "nullable": false, "default": false, "rules": ["boolean"], "meta": {}}],
    "meta": {}, "destructive": false, "confirm": null, "confirmation": false, "authorized": true}],
  "metrics": [{"name": "Artworks By Medium", "uriKey": "artworks-by-medium", "type": "partition", "ranges": [], "meta": {}, "authorized": true}],
  "instructions": [{"name": "By Medium", "uriKey": "by-medium",
    "fields": [{"name": "medium", "label": null, "type": "enum", "nullable": false, "default": null, "rules": ["enum", "required"], "meta": {}, "values": ["oil", "ink", "watercolor"]}],
    "meta": {}, "text": true}],
  "fields": [
    {"name": "id", "label": null, "type": "id", "nullable": false, "select": true, "sort": true, "group": false, "measures": [], "filter": {"operators": ["=", "!=", "in", "not in"]}, "create": false, "update": false, "rules": {"all": ["integer"], "create": [], "update": []}, "meta": {}},
    {"name": "title", "label": "Title", "type": "text", "nullable": false, "select": true, "sort": true, "group": false, "measures": [], "filter": {"operators": ["=", "!=", "like", "not like", "ilike", "not ilike", "in", "not in"]}, "create": true, "update": true, "rules": {"all": ["string", "max:120"], "create": ["required"], "update": ["filled"]}, "meta": {}},
    {"name": "medium", "label": null, "type": "enum", "nullable": false, "select": true, "sort": true, "group": false, "measures": [], "filter": {"operators": ["=", "!=", "in", "not in"]}, "create": true, "update": true, "rules": {"all": ["enum"], "create": [], "update": []}, "meta": {}, "values": ["oil", "ink", "watercolor"]},
    {"name": "dimensions", "label": null, "type": "json", "nullable": true, "select": true, "sort": false, "group": false, "measures": [], "filter": {"operators": []}, "create": true, "update": true, "rules": {"all": ["nullable", "array"], "create": [], "update": []}, "meta": {}},
    {"name": "price", "label": null, "type": "number", "nullable": true, "select": true, "sort": true, "group": false, "measures": [], "filter": {"operators": ["=", "!=", ">", ">=", "<", "<=", "between", "not between", "in", "not in", "is null", "is not null"]}, "create": true, "update": false, "rules": {"all": ["nullable", "numeric"], "create": [], "update": []}, "meta": {}},
    {"name": "notes", "label": null, "type": "text", "nullable": true, "select": false, "sort": false, "group": false, "measures": [], "filter": {"operators": []}, "create": true, "update": true, "rules": {"all": ["nullable", "string"], "create": [], "update": []}, "meta": {}}],
  "limits": [10, 25, 50],
  "scopes": [{"name": "pricedUnder", "fields": [{"name": "max", "label": null, "type": "number", "nullable": false, "default": null, "rules": ["numeric"], "meta": {}}], "meta": {}}],
  "relations": [
    {"resource": "App\\Rest\\Resources\\ArtistResource", "relation": "artist",
     "constraints": {"required_on_creation": false, "prohibited_on_creation": false, "required_on_update": false, "prohibited_on_update": false}, "operations": ["create", "update", "attach", "detach"], "name": "BelongsTo"},
    {"resource": "App\\Rest\\Resources\\ExhibitionResource", "relation": "exhibitions",
     "constraints": {"required_on_creation": false, "prohibited_on_creation": false, "required_on_update": false, "prohibited_on_update": false}, "operations": ["create", "update", "attach", "detach", "sync", "toggle"], "name": "BelongsToMany",
     "pivot_fields": [
       {"name": "position", "label": null, "type": "integer", "nullable": true, "select": true, "sort": false, "filter": {"operators": ["=", "!=", ">", ">=", "<", "<=", "between", "not between", "in", "not in", "is null", "is not null"]}, "create": true, "update": true, "rules": {"all": ["nullable", "integer"], "create": [], "update": []}, "meta": {}},
       {"name": "wall", "label": null, "type": "text", "nullable": false, "select": true, "sort": false, "filter": {"operators": ["=", "!=", "like", "not like", "ilike", "not ilike", "in", "not in"]}, "create": true, "update": false, "rules": {"all": ["string"], "create": [], "update": []}, "meta": {}}]},
    {"resource": "App\\Rest\\Resources\\CollectorResource", "relation": "owner",
     "constraints": {"required_on_creation": false, "prohibited_on_creation": false, "required_on_update": false, "prohibited_on_update": false}, "operations": ["create", "update", "attach", "detach"], "name": "MorphTo",
     "types": {"collector": "App\\Rest\\Resources\\CollectorResource"},
     "morph": {"type_column": "owner_type", "key_column": "owner_id"}}],
  "rules": {"all": {}, "create": {"price": ["required", "min:0"]}, "update": {}},
  "text": {"fields": ["title"], "modes": ["words", "phrase"], "relevance": false, "trashed": false, "max_length": 255, "engine": null},
  "gates": ["view", "create", "update", "delete"],
  "confirmations": {"mutate": false, "destroy": false},
  "authorizations": {"viewAny": {"allowed": true, "message": null}, "create": {"allowed": true, "message": null}},
  "meta": {}
}}
```

- `fields` has one entry per field, in declared order, for the user of the request: a field that a `NarrowsFields` extension hides is left out, and one that it makes read-only, unfilterable or unsortable shows it in `create`, `update`, `filter.operators` and `sort`. `label` is the field's `label()`, or `null` without one, in field, pivot field and input entries. With `fields.capabilities`: `select`, accepted in `search.selects` and returned; `sort`, accepted in `search.sorts`; `group`, accepted in `search.totals.groups`, and `measures`, the measure types that `search.totals.measures` accepts on it (`false` and `[]` when the resource refuses totals to the user: a capped count, a `paginate()` override); `create` / `update`, writable on that operation. With `fields.filter`, `filter.operators`: the operators of `search.filters` on the field, `[]` when it is not filterable. With `fields.rules`, `rules.all` is the type rule, `nullable` and `rules()`; `rules.create` and `rules.update` are `creationRules()` and `updateRules()`. `Enum` entries add `values`, and `offered` (the values that writes accept) when `offered()` leaves cases out. There is no `default`: resource fields do not apply it.
- `rules` holds the resource rules (`rules()`, `createRules()`, `updateRules()`), keyed by attribute, as lists of strings, without the keys of the fields that a `NarrowsFields` extension hides.
- `relations`: `resource` is the class name of the related resource (absent on a `MorphTo` with several targets), `operations` lists the operations that the entries of the relation accept in `mutate`, as `acceptedOperations()` returns them (`create`, `update`, `attach`, `detach`, plus `sync` and `toggle` on many-to-many relations, less the operations left out with `onlyOperations()` or `withoutOperations()`, then `sync` on a `syncable()` relation, and `delete` last on a `deletable()` relation; `[]` on `HasOneThrough` and `HasManyThrough`): read them from it, not from `name`. `sync` tells what a `sync` entry of the relation does: `"replace"` on a many-to-many relation (the attached rows become the listed rows), `"link"` when the listed rows are only linked (a custom relation that lists `sync`, or a many-to-many relation without `detach`), `"check"` on a `syncable()` `HasMany` or `MorphMany` (see the `mutate` payload), `null` when the relation takes no `sync`. `name` is the short class name of the relation (or its `$name`). Many-to-many relations (every `PivotRelation`) add `pivot_fields`: `create` means `create` and `attach`, `update` means `update`, `sync` and `toggle`, `select` means returned in the `pivot` of an included row, `filter.operators` applies to `<relation>.pivot.<field>` filters, and `sort` is always `false`. When the model method is not an Eloquent many-to-many relation, `select` is `false` and `filter.operators` is `[]`. `MorphTo` adds `types` (each morph type, the morph-map alias or the model class, mapped to its resource class) and `morph` (`type_column`, `key_column`). Detect `pivot_fields`, `types` and `morph` by their presence, not by `name`.
- `text` is `null` without `text()`. Otherwise: `fields` (the searchable fields, `[]` on `ScoutEngine`), `modes`, `relevance` (`@relevance` accepted with a text), `trashed` (`search.trashed` accepted with a text), `max_length`, and `engine`, `null` on `Contains` and `FullText`. On `ScoutEngine`, `engine` holds `filters` (the `filterable()` attributes with `name`, `type`, `operators`, and `values` for an `Enum`; never the `indexAttributes()` or perimeter attributes), `sorts`, `max_sorts`, `max_page_size` and `window` (`null` when unbounded), plus `"lists": true` and `max_list_sorts` (the sorts left to the client in an engine list) when the resource serves its lists on request, `tie_breaker` when it declares one, and `"groups": true` when the engine accepts `or` and `nested` filters. With a filled text on `ScoutEngine`, or with `"source": "engine"` on a resource that serves its lists, `text.engine` replaces the `sort` and `filter` of the field entries, within the grammar of [Search engines](#search-engines); any other search without text follows the field entries.
- `gates` lists the abilities that `search.gates` accepts: `view`, `create`, `update`, `delete`, `restore` and `forceDelete` (these two when the model uses `SoftDeletes`), then the names that `gates()` declares, then those that `DeclaresGates` extensions add, in extension name order. It is `[]` when `isGatingEnabled()` returns `false`.
- `authorizations` (with `with=authorizations`) maps each class-level ability that the routes check to `{"allowed", "message"}`: `viewAny`, `create`, the abilities of `abilities(Endpoint)` for each endpoint (`restore` and `forceDestroy` when the model uses `SoftDeletes`), then those of the actions and metrics (`entryAbilities()`), each once. With `actions.authorized` or `metrics.authorized`, each action or metric entry ends with `authorized`: whether the user passes the abilities that its route checks before reading the request. A refused one is listed with `false`; its route answers `403`. Row abilities stay in the `gates` of a search. With `isAuthorizingEnabled()` false, everything is allowed.
- `meta` holds what `detailsMeta(): array` of the resource returns, `{}` when the resource does not override it. It runs on each details request, for its user:

  ```php
  public function detailsMeta(): array
  {
      return ['label' => 'Artworks', 'default_sort' => ['field' => 'title', 'direction' => 'desc'], 'curator' => $this->request()->user()?->name];
  }
  ```

  An `AddsDetailsMeta` extension adds its keys under its name, after these keys (see "Adding details meta").

  `described(array $details)` receives the details as the request asked for them, with `meta`, and cannot change them.
- `actions`, `instructions` and `relations` are lists, also when a declaration method returns a keyed array. Maps are objects, also when empty (`"meta": {}`, `"all": {}`). Ignore unknown keys: later releases can add keys.
- A declaration error also throws on `details` when the request reads that declaration: `InvalidFieldException` for an `Enum` field without an enum class or cast (always), `InvalidTextSearchException` for the text search (`text`), `InvalidResourceException` for a `MorphTo` whose model method is not a `MorphTo` of that name or whose targets are not a list of distinct resources (`relations`) or for an invalid name in `gates()` (`gates`), `BadMethodCallException` for a many-to-many relation or a `MorphTo` without its model method (`relations`).

The `fields` of actions, instructions and scopes take `rules()` only: declaring `creationRules()` or `updateRules()` on them throws `InvalidFieldException` when the fields are built. They are described as input entries, which a frontend can render as a form:

```json
{"name": "since", "label": null, "type": "date", "nullable": false, "default": null, "rules": ["date"], "meta": {}}
```

`Enum` entries add `values`, and `offered` when `offered()` leaves cases out. Rules are strings: pipe strings are split, `Stringable` rules are cast to string, other rule objects are named by their snake class name (`enum`, `password`), and closures and anonymous rule objects are left out.

An instruction's `text` says whether it can be sent next to a `search.text` of this resource: `false` without a `text()` strategy; with `Contains` or `FullText`, `true` unless the instruction only applies to search engines; with `ScoutEngine`, `true` when it implements `AppliesToEngine`.

Frontends typically call `details` once to drive form rendering, then `search`/`mutate` based on it.

## `search` payload

`POST /api/users/search` (every key is optional):

```json
{
  "search": {
    "text":   {"value": "needle", "mode": "phrase"},
    "scopes": [{"name": "publishedSince", "parameters": ["2026-01-01"]}],
    "filters": [
      {"field": "id", "operator": "in", "value": [1, 2], "type": "or"},
      {"nested": [
        {"field": "posts.views", "operator": ">", "value": 2},
        {"field": "name", "operator": "like", "value": "Ada%", "type": "or"}
      ]},
      {"relation": "posts", "exists": false, "nested": [{"field": "published", "value": false}]}
    ],
    "sorts":   [{"field": "user_id", "direction": "desc"}],
    "selects": [{"field": "id"}],
    "includes": [
      {"relation": "posts",
       "filters":  [{"field": "id", "operator": "in", "value": [1, 3]}],
       "sorts":    [{"field": "created_at", "direction": "desc"}],
       "limit":    2},
      {"relation": "posts", "alias": "draftPosts",
       "filters":  [{"field": "published", "value": false}]}
    ],
    "aggregates": [
      {"relation": "stars", "type": "max", "field": "rate",
       "filters": [{"field": "approved", "value": true}]}
    ],
    "instructions": [
      {"name": "odd-even-id", "fields": [{"name": "type", "value": "odd"}]}
    ],
    "gates": ["create", "view", "update", "delete"],
    "page":  2,
    "limit": 10
  }
}
```

**Keys and shapes**: a key the package does not know inside an object of a search (a filter, a sort, an include, `text`…) is a `422` on that key, named as written (`The search.filters.0.operater field is prohibited.`), while such a key at the first level (the request body, `search` itself, a `response` block) is ignored, so a later release can add keys; every list of a search (`filters`, `nested`, `sorts`, `selects`, `scopes`, `aggregates`, `includes`, `instructions`, `gates`) must be a JSON list, and an object is a `422` on the list (`The search.filters field must be a list.`).
**Filter `field`** must reach a filterable field: a field of the resource, a dotted path through declared relations checked on the resource at its end (`posts.comments.body`), or a filterable pivot field right after a `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation (`roles.pivot.expires_at`). Through a `MorphTo` relation with one target (`commentable.title`), the field is read on the declared target resource, and only the rows of that target's type match: other stored types never match nor fail. Through a `MorphTo` with several targets, a dotted path is a `422`: use a relation group with `types`. The `perimeterQuery()` of the resource of each relation on a path (the declared target for a `MorphTo`) applies to its related rows, each in its own group, and each resource on the path needs `viewAny`. A path goes through at most `rest.limits.depths.includes` relations (default `3`; a `pivot` segment does not count): a longer one is a `422` on its `field`, `The search.filters.0.field field goes through more relations than the limit of 3.` Another field is a `422` under `search.filters.{index}.field`.
**Filter `operator`** depends on the field type (`Lomkit\Rest\Fields\Filtering\FilterOperator`): `ID` and `Enum` take `=`, `!=`, `in`, `not in`; `Text` takes `=`, `!=`, `like`, `not like`, `ilike`, `not ilike`, `in`, `not in`; `Number` and `Integer` take `=`, `!=`, `>`, `>=`, `<`, `<=`, `between`, `not between`, `in`, `not in`; `Boolean` takes `=`, `!=`; `Date` and `DateTime` take `=`, `!=`, `>`, `>=`, `<`, `<=`, `between`, `not between`; `Json` takes none. `nullable()` adds `is null` and `is not null`, and `filterable([...])` narrows the list. Without `operator` a filter uses `=`, and `operator` is required on a field that does not accept `=`. Another operator is a `422` under `search.filters.{index}.operator`.
**Filter `value`** is validated per operator: a value of the field type for `=`, `!=`, `>`, `>=`, `<`, `<=`; a string of at most `rest.limits.lengths.patterns` characters (default `255`) for `like`, `not like`, `ilike`, `not ilike`; a non-empty list of at most `rest.limits.sizes.values` values (default `100`) for `in` and `not in`; exactly two values for `between` and `not between`; no value for `is null` and `is not null`. A string value, and each string of a list, has at most `rest.limits.lengths.values` characters (default `1000`); a pattern takes the smaller of the two lengths. `=` or `!=` with `null` is a `422`: use `is null` or `is not null`. `like` is case-sensitive on PostgreSQL, follows the column collation on MySQL and ignores the case of ASCII letters on SQLite; `ilike` ignores case, except on MySQL columns with a binary or case-sensitive collation, and only for ASCII letters on SQLite. On SQLite a `Date` filter compares the day of the column, whether it holds `2026-02-10` or `2026-02-10 00:00:00`.
**Filter `type`**: `and` (default) or `or`. Use `nested` to group filters with their own logical operator, up to `rest.limits.depths.filters` levels (default `1`; each `nested` key is one level); a deeper `nested` is a `422` on its key, and nothing below it is validated. With `Contains` and `FullText`, filters keep this whole grammar next to `text`. With `ScoutEngine` and a filled text, filters take its `filterable()` attributes, `and` only, without `nested`, relation paths or relation groups (see "Search engines").
**Relation groups** (`{"relation": "posts", "exists": false, "nested": [{"field": "status", "value": "draft"}]}`) filter on the related records of one relation. With `exists` `true` (default), the record needs at least one related record that matches every filter of `nested`. With `false`, it needs none. Without `nested`, or with `[]`, any related record counts. One group applies all its filters to the same related record, where two dotted filters (`posts.status`, `posts.featured`) can match two different posts. A dotted filter keeps its meaning (`posts.status` `!=` `draft`: has a post that is not a draft). `nested` takes the fields of the related resource, with `type`, groups, relation paths and relation groups. The related resource's `perimeterQuery()` applies in its own group, and the related resource needs `viewAny`. The keys are `relation`, `exists`, `type` and `nested`. Another key next to `relation` is a `422` on that key. `relation` must name one relation of the resource (a dotted path is a `422`): reach a deeper relation with a relation path in `nested` (`{"field": "comments.body", ...}`), or with a relation group there when `rest.limits.depths.filters` is `2` or more. `exists` must be `true` or `false`. Its `nested` is one level of `rest.limits.depths.filters` (a group without `nested`, or with `[]`, fits at any depth), takes `sizes.filters` and counts in `totals.filters`. Through a `MorphTo`, the group takes `types`, one filter list per morph type (`{"relation": "labelable", "types": {"book": [...]}}`); `nested` is a `422` with several targets; `exists: false` also keeps the rows of other types and without a type. A pivot field of the group's relation (`pivot.position`) is a `422` in `nested`: use `tags.pivot.position` from the owner. Includes, aggregates and actions accept relation groups. A `ScoutEngine` search with a filled text does not.
**Scope `parameters`** is a positional list: each value binds to the scope field at the same position, is validated by its rules, cast to its type and filled from its `default()`. A position is required unless its field has a default; a missing, extra or wrongly typed parameter is a `422` under `search.scopes.{index}.parameters`. A rule that names another field of the same scope, such as `gte:min`, compares with the parameter at that field's position. Scopes are prohibited next to a filled text on a `ScoutEngine` resource.
**`selects`** lists the selectable fields to return (`writeOnly()` and `selectable(false)` fields, and `virtual()` fields without `resolveUsing()`, are a `422` under `search.selects.{index}.field`); without it a row holds every selectable field of its resource. Include `selects` use the related resource's fields. A search loads only the columns its rows need: the returned fields, the key, their `requires()`, `alwaysSelect()` and the keys of the includes and of the relations the model loads itself (`$with`, a `with()` in a scope, a global scope or an instruction); `rest.search.select_columns` set to `false` loads every column.
**`sorts`** apply in order and accept the sortable fields of the resource (`Json`, `sortable(false)`, `writeOnly()` and `virtual()` fields without `sortUsing()`, and `selectable(false)` fields without `sortable()`, are a `422` under `search.sorts.{index}.field`). `direction` is `asc` or `desc` (`Lomkit\Rest\Fields\SortDirection`), `asc` when omitted. A sort also takes a field of a to-one relation (`author.last_name`: `BelongsTo`, `HasOne`, `HasOneThrough`, `MorphOne` and their of-many forms; never `MorphTo`, a to-many relation or a deeper path) that `max` accepts (sortable by its own column, not `virtual()`, `writeOnly()` or `Boolean`), or the key of an aggregate of the same level (`posts_count`), its alias included, when that aggregate runs over a relation to many with no field or on a field that is not a key (not the related model key, an `ID` field, or a column that relates rows such as a foreign key): `author_count` on a `BelongsTo`, `posts_max_id` or `posts_sum_author_id` is a `422`. Both order by a subquery: the greatest related value within the related `perimeterQuery()`, or the aggregate computed again. They work at every level and within an include `limit`, and the relation needs `viewAny`. A missing value sorts as null, where the database puts it: first in ascending order on SQLite and MySQL, last on PostgreSQL. Without `sorts`, `defaultOrderBy()` applies, after the relevance order when the search has a text and its strategy orders by relevance. Every SQL order ends with the model key, descending, unless it already holds it: rows with equal values keep one order across pages and within an include `limit`; a search engine keeps its own order of ties, except behind the `tieBreaker()` of an engine list. `@relevance` sorts by relevance (`desc` when `direction` is omitted) next to the other sorts, only with a filled text and a strategy that orders by relevance (`FullText` on MySQL, MariaDB or PostgreSQL), never in includes. With `ScoutEngine` and a filled text, sorts take its `sortable()` attributes, or `@relevance` alone for the engine order.
**Aggregate `type`** is required, one of `min`, `max`, `avg`, `sum`, `count`, `exists` (`Lomkit\Rest\Fields\AggregateFunction`). `field` is required for `min/max/avg/sum`, omit for `count/exists`. `min`/`max` take a field of the related resource that is sortable by its own column (`isSortableByColumn()`: sortable by default or `sortable()`, not `virtual()`, not `writeOnly()`, a `selectable(false)` field only with `sortable()`; `sortUsing()` does not count, so a `Json` field with `sortUsing()` is refused) and is not a `Boolean` (an app type extending `Boolean` included), on every database; an `ID` with UUID keys (`HasUuids` or `keyType('uuid')`) works for `min`/`max` on every database and returns the same string (PostgreSQL reads it as text); `avg`/`sum` also need a `Number` field (`Number`, `Integer` or an app type extending `Number`). Another field is a `422` under `search.aggregates.{index}.field`. An optional `alias` renames the response key, which is `{relation}_{type}_{field}` otherwise, with the field name in lower case (`stars_max_rate`, `stars_count`). The alias looks like an identifier (`^[A-Za-z_][A-Za-z0-9_]*$`, at most 255 characters), and the key, alias or not, must differ from the fields and relations of the resource, from the other keys of includes and aggregates of the same search, from the gates key and the `@more` key, from the type key inside a `MorphTo` include and from the pivot key inside a many-to-many include: a clash is a `422` under `search.aggregates.{index}.alias`, and under the `alias` of the include it clashes with. `relation` names a relation or a path of relations (`tickets.tags`, at most `rest.limits.depths.includes` relations): the aggregate counts each row at the end of the path once, applies the `perimeterQuery()` of every level and needs `viewAny` on each, its `filters` take the fields of the last level, and its key joins the relations (`tickets_tags_count`). A `MorphTo` relation, at the end of a path or inside it, is a `422`: aggregate a relation of a `MorphTo` target inside an include.
**`page`** is an integer from `1` to `intdiv(PHP_INT_MAX, L) + 1`, L being the largest value of `limits()` (`184467440737095517` by default), so that the offset stays an integer; `limit` must be one of the resource's `limits()`; without it a page holds `$defaultLimit` rows.
**`includes`** accept `relation`, `alias`, `filters`, `sorts`, `scopes`, `instructions`, `aggregates`, `selects`, `gates`, `limit` and `includes`; `page`, `text` and `trashed` are a `422`. They nest up to `rest.limits.depths.includes` levels (default `3`), and each relation of a dotted include counts toward it (`author.posts` takes two levels). Includes and aggregates always run in SQL, so they are validated against the related resource's fields and operators, also next to `text`; a missing or undeclared `relation` is a `422`. A row returns only the relations the search includes: a relation that the model loads itself (`$with`, a hook) stays loaded for policies, hooks and `map()` but is not returned. A `MorphTo` include returns each target with its type first, under `@type` (`rest.morph.type_key`): the morph-map alias or the class name of its model. With several targets, set the search of each type under `types` (`{"relation": "labelable", "types": {"book": {"selects": [...]}}}`); without `types` every target loads and needs `viewAny`. A row whose stored type is not a target, or not a listed type, returns `null`, with no query. Filters, aggregates and nested includes apply on the target query, and it comes after the includes without an alias in the row. An include returns at most its `limit` rows for each parent row, or the `$includeLimit` of its resource (`10` by default) without `limit`, the first ones in its `sorts` or else in the resource's `defaultOrderBy()`. A row whose level includes a to-many relation (`HasMany`, `MorphMany`, `BelongsToMany`, `MorphToMany`, `MorphedByMany`, `HasManyThrough`) ends with `@more` (`rest.search.more_key`): the keys of those includes that have more rows than they returned, `[]` when none; each such include reads one more row per parent and drops it before `searched()`, the gates and `map()`. The relation a dotted include goes through (`posts` in `posts.comments`) is limited the same way, and applies its resource's `perimeterQuery()` like any include: a row it hides is not loaded, nor the rows below it, and an owner it hides is `null`. A `BelongsTo` or `MorphTo` include loads the one related row of each parent row, with no limit and no order: `limit` and `sorts` there are a `422` (`The search.includes.0.limit field is prohibited: this relation loads at most one record per parent.`).
**Include `alias`** renames the response key for that include, which lets the same relation appear several times under different constraints. It must look like an identifier (`^[A-Za-z_][A-Za-z0-9_]*$`), be unique across the includes, and not collide with a field, a relation, the key of an aggregate or of another include, the gates key of the resource, the type key inside a `MorphTo` include, or the pivot key inside a many-to-many include. An include without alias whose key is the name of a field needs an alias. Two includes without alias may not load the same relation at one level: the same relation twice is a `422` under the `alias` of each (`The search.includes.1.alias field is required, because the key posts is already used.`), and a dotted include that another include already loads (`posts.comments` twice, or next to `posts` with `comments` in its `includes`, which then needs an alias) is a `422` under its `relation`. A dotted include next to an include of its first relation (`posts` and `posts.comments`) loads both. It is used verbatim — no snake_casing — and is rejected on a dotted relation path (use a nested include there).
**Instruction `alias`** names an entry of `instructions`, which lets a search send one instruction several times (`{"name": "odd-even-id", "alias": "odd_ids", "fields": [...]}`). Each entry of one `instructions` list needs its own key, its `alias` or else its `name`: the same instruction twice without an alias is a `422` under `search.instructions.{index}.alias` (`The search.instructions.1.alias field is required, because the key odd-even-id is already used.`), and an alias used by another entry, as its alias or its name, is a `422` too (`The search.instructions.1.alias is already used by another instruction.`). It must look like an identifier (`^[A-Za-z_][A-Za-z0-9_]*$`, at most 255 characters). The rule holds at every level: includes, the search of an action and of a metric.
**`gates`** asks the server to evaluate the listed policy abilities per row and embed the result under the configured key (default `gates`). Each answer is `{"allowed": bool, "message": string|null}`, the message coming from a `Response::deny('...')` of the policy, and the `create` answer goes to `meta`. A row without answers (`"gates": []`, or `create` alone) returns `{}`. It takes `view`, `create`, `update`, `delete`, `restore`, `forceDelete` and the gates that the resource of the level declares in `gates()`, each once. `restore` and `forceDelete` need a model that uses `SoftDeletes`. `viewAny`, another name (`restore` or `forceDelete` on another model included) or a repeated one is a `422` under `search.gates.{index}`, and `create` is a `422` inside an include, as is `gates` in an include whose resource turns its gates off. `update`, `delete`, `restore` and `forceDelete` answer `{"allowed": false, "message": null}`, without calling the policy, for a row that their endpoint would refuse with a `422`: a search engine page row that `perimeterQuery()` leaves out (one query per page checks the page), or a trashed row for `update` and `delete` unless `perimeterQuery()` takes trashed rows in. `perimeterQuery()` runs with the request of the response: a condition that a gate must follow on one endpoint belongs in the policy, not in a `$this->request()->endpoint()` branch.
**`text`** runs the text search of the resource, see "Text search" below: `{"value": "desk lamp", "mode": "phrase"}`, `value` at most 255 characters. A blank, `null` or missing `text.value` runs the normal search and returns the normal list. A resource that declares no `text()` refuses `text` with a `422`. `viewAny` is checked before any search runs.
**`trashed`** (`with` adds the soft-deleted rows, `only` returns them alone) works with and without `text`, on a model that uses `SoftDeletes` only (a `422` otherwise), and not in includes. Next to a filled text on a `ScoutEngine` resource, it also needs `scout.soft_delete` set to `true`. `text.trashed` is a `422`.
**List limits** (`rest.limits`, at every level of the search): `sizes.filters` (default `100`) applies to `search.filters`, to each `nested` list and to the `filters` of includes and aggregates; `totals.filters` (default `500`) counts every filter of one search, at every depth and in its includes and aggregates; `totals.relations` (default `20`, at least `1`) counts the relation filters of one search the same way: each dotted field path and each relation group, each one a subquery; `totals.patterns` (default `10`, at least `1`) counts the `like`, `not like`, `ilike` and `not ilike` filters of one search the same way; `sizes.values` (default `100`) applies to the values of `in`, `not in`, `between` and `not between`. `sorts`, `selects`, `scopes`, `aggregates`, `includes`, `instructions` and the `fields` of an instruction have their own limit in `sizes`; `gates` takes each ability once. Next to a search engine text, `sizes.sorts` also stays within what the engine runs. `totals.entries` (default `1000`) counts the entries of every list that takes a `rest.limits.sizes` value in one request, `gates`, `mutate` and the `fields` of actions included, except `resources`; the `parameters` of a scope keep their own limit, one value per field of the scope. A list over its limit is a `422` on its own key (`The search.filters field must not have more than 100 items.`), and nothing under it is validated or checked. A total gives `The search.filters.0.nested field goes over the limit of 500 filters in one search.`, `... goes over the limit of 20 relation filters in one search.`, `... goes over the limit of 10 pattern filters in one search.` or `... goes over the limit of 1000 list entries in one request.` on the list that goes over it; the relation and pattern filter totals go on the `filters` list of the search, include or aggregate.
**Response rows** (`rest.limits.sizes.rows`, default `10000`, at least `1`): before any query, a search page counts the rows it can render from the limits it asks for: the page limit, and for each to-many include its `limit` (or `$includeLimit`) for each parent row, nested includes multiplying; a to-one include counts one row for each parent, a `MorphTo` include its type with the most rows. The `response` of a mutation counts one record for each entry of `mutate`. Over it, the first key that takes the count over the limit gets a `422` (the `limit` of an include, its `relation` when it takes the default, `search.limit`, `search` or `response`): `The search.includes.0.includes.1.relation field takes the response over the limit of 10000 rows: it can render up to 10550 rows.` Action searches, metrics and `Rest::search()->lazy()` do not count rows.
**`totals`** returns the totals of every row that the search matches, under a root `totals` key of the page next to `total`: `{"measures": [{"type": "sum", "field": "duration"}], "groups": [{"field": "nature", "limit": 10}]}` gives `{"exact": true, "all": {"count": 412, "sum_duration": 98450}, "groups": [{"field": "nature", "buckets": [{"value": "incoming", "count": 301}], "other": {"count": 111}, "truncated": true}]}`. Fields opt in with `groupable()` (`Enum`, `Boolean`, `Text`, `Integer`, `ID`, one value per row) and `measurable()` (`Integer`, `Number`); the definition refuses them on virtual, `resolveUsing()`, `inputOnly()` and `writeOnly()` fields, `measurable()` with `selectable(false)`, and `groupable()` with `filterable(false)` or `filterUsing()`. Measures are `sum`, `avg`, `min`, `max`, returned as `<type>_<field>`; `count` is always there. Over no row, `sum` is `0` and the others `null`. Buckets come by count, descending, then value; `other.count` counts the rows outside the buckets (other values and rows without a value), so buckets plus `other.count` equal `all.count`, which equals `total`; `truncated` says another value exists; `exact` is always `true`. `rest.limits.sizes.measures` (20) and `totals_groups` (3) bound the lists, `sizes.groups` (100) the `limit`, and the entries count in `totals.entries`. A wrong field is `validation.in`, a repeat `validation.distinct`, `{}` `rest::validation.empty_totals`; a resource without groupable or measurable fields prohibits the key, a capped count (`$maxTotal` or `NarrowsLimits`) answers `rest::validation.capped_totals` and a `paginate()` override `rest::validation.custom_page_totals`. Includes, actions, metrics and `lazy()` refuse it; `Rest::search()->page()` throws `SearchRunException::totalsOnPage()`, use `render()`. In SQL, the totals run on the query that counts `total` (one query for `all`, one per group) and agree with the page when no write happens in between; a grouped `Text` follows its collation. `/details` adds `group` and `measures` to each field. On a search engine, `ScoutEngine::groupable([...])` and `measurable([...])` declare the totals, with names of `filterable()` (never `indexAttributes()`), and the index must facet them; the totals come from the same engine search as the page and count the index like `total` (dropped rows included, curated rows as listed). Every built-in engine computes totals: Typesense, Meilisearch (`min` and `max` only), Algolia (`sum`, `min`, `max`; groups up to 999 values), Turbopuffer (lists without text only, else `rest::validation.engine_text_totals`; the totals are separate aggregation queries, so they agree with the page when no write happens in between, and `total` may stop at 10,000 while `all.count` stays exact) and the Scout `database`, `collection` and `null` drivers; another measure answers `rest::validation.engine_measure`, and profiles from extensions answer `rest::validation.engine_totals`. A figure that the engine cannot count exactly throws `EngineSearchException` (`partialFacets`, `multiValuedFacet`, `missingFacet`, `cappedFacetValues`, `unreadFaceting`) instead of showing it; a grouped attribute holds one value per row, and money is best indexed as integer cents. A resource that declares engine totals owns the facet options of its engine, and `/details?with=text` lists its groups, measures and `lists_only` (true when the engine computes totals for engine lists only) under `text.engine.totals`. Measured attributes must be indexed as JSON numbers. On an engine that stores decimals with limited precision (Typesense), a measured `Number` needs a `decimal:N` cast on the model and its measures are rounded to N decimals; the index schema is read first, so a list type or a non-facet attribute throws. An engine may normalize text values (letter case) when it groups them.


**Response** is Laravel's paginator JSON. A `Number` or `Integer` field returns a number, also for the numeric string of a `decimal` cast (`25000.5`), a `Json` field returns an empty array as `{}`, and, on a column without cast or accessor, a `Boolean` field takes the `boolean` cast and a `DateTime` field the `datetime` cast, so they return `true` or `false` and the date through `serializeDate()` of the model (`2026-02-10T09:30:00.000000Z` by default). `meta` is `{}` when it holds nothing, and so is the `pivot` of a many-to-many row without pivot fields:

```json
{
  "current_page": 1,
  "data":        [{"id": 1, "name": "...", "gates": {"authorized_to_update": {"allowed": true, "message": null}}}],
  "from": 1, "to": 50, "per_page": 50, "last_page": 4, "total": 187,
  "meta":        {"gates": {"authorized_to_create": {"allowed": true, "message": null}}}
}
```

`meta` also holds what `searchMeta(SearchContext $search, LengthAwarePaginator $page): array` of the resource returns, after the `create` gate, and under `instructions` what `searchMeta(InstructionFields $fields): array` of each instruction at the root of the search returns, keyed by its `alias` or else its name (an instruction that returns `[]` adds nothing; the instructions of an include add nothing). The resource method runs after `searched()`, with the same page, on the database and on a search engine, under the same column check: a column that the search did not load throws `MissingColumnException`. A `searchMeta()` of the resource that returns the gates key or `instructions` throws `InvalidResourceException`. An `AddsSearchMeta` extension adds its keys under its name, after these keys (see "Adding search meta"). Only the search page has it, not the rows of a mutation, an action or a deletion:

```php
public function searchMeta(SearchContext $search, LengthAwarePaginator $page): array
{
    return ['read_at' => now()->toIso8601String()];
}
```

## Searching outside HTTP

`Rest::search()` replays a search payload that a client built, outside its request, for a given user: a saved search that a scheduled job sends each morning, a console command that reruns it. It is not a query API for your own code: use Eloquent there.

```php
use Lomkit\Rest\Facades\Rest;

$search = Rest::search(TicketResource::class)
    ->as($user)                 // required; as(null) is a guest; as($user, 'api') names the guard
    ->payload($savedSearch);    // the value of the "search" key of the endpoint body

$page = $search->page();        // LengthAwarePaginator of the models, includes cut to their limits
$body = $search->render(page: 2); // the endpoint body as an array; json_encode($body) is the endpoint content
```

- The payload goes through the validation of the endpoint: a failure throws `ValidationException` with the endpoint keys and messages (`search.filters.0.field`). `viewAny` is checked first and a denial throws `AuthorizationDenied`. `searching()` and `searched()` run as on the endpoint.
- Without `as()`, the search throws `Lomkit\Rest\Exceptions\SearchRunException`. The given user is `$this->request()->user()` in `perimeterQuery()`, the declarations and the hooks at every include level, and the user of the policies and the decision cache; the logged-in user of the application is never used, and is not changed.
- `page:` overrides the `page` of the payload and is validated as `search.page`. The objects that stay `{}` when empty (`meta`, `pivot`, `gates`) are `stdClass` instances in the array of `render()`.

`lazy(chunk: 500, max: null)` reads every row, for an export of what a user sees or a job over a saved search:

```php
$rows = Rest::search(TicketResource::class)
    ->as($request->user())
    ->payload($request->input('search', []))
    ->lazy();                   // validates, checks viewAny, runs searching() and reads the keys now

return response()->streamDownload(function () use ($rows): void {
    $file = fopen('php://output', 'w');

    foreach ($rows as $row) {   // the rows load and render by chunks of 500 keys
        fputcsv($file, [$row['id'], $row['title'], $row['status']]);
    }

    fclose($file);
}, 'tickets.csv');
```

- A `LazyCollection` of rendered rows: each one is the row of the endpoint `data` (fields, includes cut to their limits with `@more`, `gates`). Its rows are the rows of every page of the endpoint, in order, each once.
- The keys are read once, in the order of the search; includes and aggregates load per chunk; the key query selects the model key only, so only the keys of all rows stay in memory. A row deleted after its key was read is skipped. Each iteration loads the rows again.
- `max` keeps the first `max` rows. `limit` and `page` of the payload are ignored. `searched()` does not run. An override of `Resource::paginate()` does not apply to `lazy()`.
- A search on a search engine (a text on `ScoutEngine`, or `"source": "engine"` with `servesLists()`; `source` elsewhere is the `422` of `page()`) reads every key from the engine when `lazy()` is called, whatever `chunk`: one page on the `database`, `collection` and `null` drivers, otherwise pages of the engine's largest size, 1,000 when the profile sets no bound (250 on Typesense; 1,000 on Meilisearch, Algolia, Turbopuffer and provided profiles). The rows then load by chunks of `chunk` keys, in engine order, each once, like the engine pages: global scopes and `search.trashed`, no `perimeterQuery()`, no `RestrictsQueries` (the perimeter and `RestrictsEngineQueries` apply in the engine, when the keys are read, so a row that leaves the perimeter during a long stream is still streamed); a row deleted since indexing is skipped, only the keys stay in memory, `max` caps the keys read. Refusals throw `SearchRunException` at the call, before streaming: `engineWindow()`, an `EngineWindowException` whose `window` is that window or reach (`null` when the engine reports none), when the results can pass the engine window or reach (Turbopuffer 10,000, Meilisearch `maxTotalHits`, Algolia `paginationLimitedTo`) and `max` does not fit, or when the reach is unknown and there is no `max`; `engineResultsChanged()`, an `EngineResultsChangedException`, when a key repeats or the total changes while reading (call `lazy()` again; `scout.after_commit` `true`). On Turbopuffer (no exact total) the keys are read until a page is not full, and a row moving between pages cannot be detected; a finite reach reported there still refuses when the keys reach it and `max` is absent or above it. Without text and without `"source": "engine"`, `lazy()` runs in SQL. A `chunk` below 1 or a negative `max` throws `SearchRunException` too. Both subclasses (`Lomkit\Rest\Exceptions`) extend `SearchRunException`, so a 3.5 `catch (SearchRunException)` keeps catching them; catch them apart:

  ```php
  try {
      $rows = $search->lazy();
  } catch (EngineResultsChangedException) {
      $rows = $search->lazy();
  } catch (EngineWindowException $e) {
      // narrow the search, or lazy(max: $e->window ?? 1000)
  }
  ```

## Text search

Text search is opt-in per resource: `text()` returns a strategy. With `Contains` and `FullText`, `searchable()` marks the `Text` fields they read and the text is one more condition of the SQL search, so filters (with their whole grammar), scopes, instructions, includes, aggregates, sorts, pagination totals, `perimeterQuery()`, `viewAny` and actions work with it unchanged. `ScoutEngine` runs the text on a Laravel Scout search engine instead, see "Search engines" below.

```php
use Lomkit\Rest\Fields\{ID, Integer, Text};
use Lomkit\Rest\Text\{Contains, FullText, TextSearch};

public function fields(): array
{
    return [ID::make('id'), Text::make('name')->searchable(), Text::make('description')->searchable(), Integer::make('price')];
}

public function text(): ?TextSearch
{
    return FullText::make()
        ->index('name', 'description')   // one call per FULLTEXT index; without index(), one group of every searchable field
        ->language('english')            // PostgreSQL text search configuration (default english); MySQL ignores it
        ->otherwise(Contains::make());   // SQLite, SQL Server; without it, searching the resource there throws InvalidTextSearchException
}
```

- `Contains::make()` runs on every database: `ILIKE` on PostgreSQL, `LIKE` elsewhere. Each word must appear, as a part of the value, in one of the searchable fields, in any order; the words after the tenth are ignored; `%`, `_` and `\` match as typed. Modes `words` and `phrase`, no relevance.
- `FullText::make()` runs `MATCH ... AGAINST` on MySQL and MariaDB, and `to_tsvector` / `ts_rank` on PostgreSQL. All four modes, ordered by relevance. The `index()` columns must be searchable fields (`InvalidTextSearchException` otherwise). On MySQL and MariaDB each `index()` group needs a FULLTEXT index on exactly its columns, `$table->fullText(['name', 'description'])` in a migration; a missing one throws `InvalidTextSearchException`, which names the table and the group. On PostgreSQL the same migration, with `->language(...)` when the configuration is not `english`, creates the index that the search uses.
- `text.mode` is a case of `Lomkit\Rest\Text\TextMode`, `words` by default; a mode that the strategy does not support is a `422` under `search.text.mode`:
  - `words`: the words in any order. Contains and PostgreSQL need every word; MySQL matches any word and, without `sorts`, ranks the rows with more of them first.
  - `phrase`: the words next to each other, in this order.
  - `prefix`: each word starts a word of the row, for type-ahead (`lam` finds `lamp`).
  - `websearch`: words, `"quoted phrases"`, `-excluded` words, and `or` between two alternatives.
- FullText keeps the letters and digits of the text only: `+`, `*`, `:`, `&`, `|`, `!` and the other characters separate words and have no meaning, except the quotes, `-` and `or` of `websearch`. On MySQL and MariaDB an `_` between letters or digits stays in the word, as in the FULLTEXT index (`snake_case` is one word); PostgreSQL reads two words.
- With text, a strategy that orders by relevance and no `sorts`, the rows come most relevant first, then in `defaultOrderBy()`. `{"field": "@relevance"}` (`desc` when `direction` is omitted) places the relevance among the other sorts.
- A blank, `null` or missing `text.value` returns the normal list. A value without a letter or a digit (`*`, `%`, `_`, `-`) matches no row: an empty page with `total: 0`, on every strategy, mode and `source`, also in `Rest::search()`, actions (`impacted: 0`) and metrics; it is validated as a search without text, so send no text, not `*`, to list everything. On `$request->context()->text($resource)`, `matchesNothing()` is then true while `query` and `clause()` are `null`: code that applies `clause()` to its own query checks `matchesNothing()` first. `TextQuery::termless()` (on `SearchContext::$text` in `searching()`, `searchMeta()` and `AddsSearchMeta`) is true for a non-blank value without a term: an extension that computes its own counts from it treats it as matching nothing. A text made only of words that FullText ignores (stopwords, and on MySQL words under the minimum token size) returns no row. The text never narrows includes, aggregates or relation filters, and `text` in an include is a `422`.
- `search.trashed` (`with` / `only`) replaces `text.trashed`, with or without text.
- An action of a resource that declares `text()` accepts `search.text` and acts on the matching rows only.
- A model that uses `Laravel\Scout\Searchable` does not enable `text` by itself: its resource declares `text()` too.
- Database notes:
  - Contains: `ILIKE` ignores case on PostgreSQL; on MySQL `LIKE` follows the column collation (the default `_ci` collations ignore case); SQLite ignores the case of ASCII letters only.
  - MySQL and MariaDB FULLTEXT: no stemming (`lamps` does not find `lamp`). Words shorter than `innodb_ft_min_token_size` (3 by default) and the InnoDB stopwords (`the`, `with`, ...) are not indexed: `words` ignores them and `phrase` skips them. In `prefix` each word must start an indexed word of the row: `l` and `la` find `lamp`, but `the lam` misses `The lamp` because `the` is not indexed. In `websearch` such a word is required and makes the search return nothing; lower `innodb_ft_min_token_size` or change the stopword list, then rebuild the indexes. A `websearch` of excluded words only returns the rows without these words, as on PostgreSQL. InnoDB only sees committed rows, so a test wrapped in a transaction (`RefreshDatabase`) finds none of the rows it wrote.
  - PostgreSQL: `english` stems words (`lamps` finds `lamp`) and drops English stopwords, `simple` only lowercases; the index must use the same configuration. A `null` value in one column of a group keeps the row from matching through that group: use `NOT NULL` columns, or a separate `index()` for a nullable column. A `websearch` of excluded words only returns the rows without these words.

## Search engines

`ScoutEngine` (Laravel Scout 11.9 or later) runs the text, the filters, the sorts, the pagination and the total on the search engine of a `Searchable` model, then loads the rows of the page in one SQL query by scout key, in the engine order. The index perimeter is required: `perimeter()` or `withoutPerimeter()`, never both.

```php
use Lomkit\Rest\Fields\{Integer, Number};
use Lomkit\Rest\Text\Engine\EngineQuery;
use Lomkit\Rest\Text\{ScoutEngine, TextSearch};

public function text(): ?TextSearch
{
    return ScoutEngine::make()
        ->filterable([Integer::make('category_id'), Number::make('price'), 'status'])
        ->sortable(['price'])
        ->perimeter(fn (EngineQuery $query) => $query->where('team_id', '=', $this->request()->user()->team_id))
        ->indexAttributes([Integer::make('team_id')]);
}
```

- `filterable()` takes fields (`ID`, `Integer`, `Number`, `Boolean`, `Text`, `Enum`, exactly these classes, without `filterUsing()` or `sortUsing()`) or the name of a field of the resource (a `selectable(false)` field needs `filterable()`; the attributes of `indexAttributes()` and `perimeter()` take it as it is). Names match `^[A-Za-z_][A-Za-z0-9_]*$`, and `__soft_deleted` is reserved. `sortable()` names `filterable()` attributes. A declaration error throws `InvalidTextSearchException` naming the resource when the resource is first searched in a request. Declare an attribute that holds enum cases as `Enum`, not `Text`, so that an unknown value is a `422`, as an `Enum` field does in a SQL search.
- `indexAttributes()` declares server-only index attributes: fields and field names with the rules of `filterable()`, and lists of strings (`StringListAttribute::make('name_prefixes')`). `perimeter()`, the `RestrictsEngineQueries` restrictions and the `AppliesToEngine` instructions compare them (`$query->whereIn('name_prefixes', ['re'])`); clients never do: they are not in the grammar, client filters and sorts (the `422` of an unknown name), `/details` or the OpenAPI document. A second call replaces the list. It works behind `withoutPerimeter()` and does not replace the perimeter decision. A name declared twice (in `indexAttributes()`, `filterable()` or `perimeter()`) throws. It does not change `toSearchableArray()` or the index settings: index each attribute yourself. The `collection`, `database` and `null` drivers accept the declaration but do not compare lists: a `whereIn()` or `whereNotIn()` on a list there throws `InvalidEngineQueryException`, which names the perimeter or the instruction that compares it (`InvalidEngineExtensionException`, which names the extension and wraps it, when an extension compares it). A perimeter or an instruction that compares a list is portable only to engines that match lists.
- The second argument of `perimeter(Closure $perimeter, array $attributes = [])` is deprecated and will be removed in 4.0: it takes fields and names only, its entries add up with `indexAttributes()` (a name in both throws), and a second `perimeter()` call replaces its own list and keeps the `indexAttributes()` list. Use `indexAttributes()`.
- Index only attributes that every user who can list the resource may read: `search.text` matches what the index searches (every key of `toSearchableArray()` on the `database` and `collection` engines), and `searchable()` does not restrict it. Totals and pages follow the perimeter: use `withoutPerimeter()` only when every such user may see every indexed row. The perimeter alone limits a text search: declare there, on indexed filterable attributes, every condition that keeps rows from some users, and keep them in sync (`scout.after_commit` `true`, no `scout.queue` for such models).
- Grammar next to a filled text: filters on `filterable()` attributes; `"type": "or"` and `nested` groups on the built-in Typesense, Meilisearch, Turbopuffer, `database`, `collection` and `null` profiles (a `422` on Algolia and on a profile that an extension provides through `ProvidesEngineProfiles`: the interface of the built-in profiles, `FiltersWithGroups`, is internal), within the depth and count limits of the SQL filters, the client filters forming one block joined with `and` to the perimeter, the `RestrictsEngineQueries` restrictions, the instructions and the string lists, so an `or` never widens them; relation paths and relation groups are a `422` (index a flat attribute and declare it in `filterable()` instead); `=`, `!=`, `in`, `not in` on every attribute and `>`, `>=`, `<`, `<=` on `Integer` and `Number`, within the field's operators; no `null`, non-empty lists, finite numbers. Sorts on `sortable()` attributes, or `@relevance` alone (`desc` or no direction) for the engine order. `text.mode` is `words` only. Scopes are a `422`. Instructions must implement `AppliesToEngine`. `trashed` needs `SoftDeletes` and `scout.soft_delete = true`. `includes`, `aggregates`, `selects` and `gates` run in SQL on the page rows. A blank text runs the normal SQL search, unless the request asks for the engine on a resource that serves its lists (`"source": "engine"`, below); a text without a letter or digit takes the same grammar and matches no row: the engine never receives it, so it cannot relax it.
- The engine receives the letters and digits of the text, separated by spaces: the engine query syntax has no effect. An engine may relax a text that finds nothing (drop words, tolerate typos, match the last word as a prefix); the rows still stay inside the perimeter, the restrictions, the instructions and the client filters, applied as strict filters. Tune relevance in the engine (`typesenseSearchParameters()`, index settings); for an exact code, a `filterable()` attribute compared with `=`.
- The page is loaded by key with the model's global scopes and its soft deletes (`search.trashed`), without `perimeterQuery()` and without the `RestrictsQueries` restrictions: the engine is the proof, so pages are full and `total` is the engine's. Only an indexed row that the database no longer holds, or that a global scope or `search.trashed` drops, is left out of `data`, still counted in `total`, and counted in `dropped`. A row that a stale index still matches is shown until the index is updated. On an engine with its own index (Meilisearch, Typesense, Algolia, Turbopuffer), keep the index in sync: set `scout.after_commit` to `true`, and leave `scout.queue` off for a model whose perimeter or restrictions keep rows from some users. On such an engine, a mass `query()->update()`, or a change in another table that an indexed attribute comes from (permissions, membership, a `readers` list), never reindexes by itself: call `searchable()` on the affected models, or run `scout:import`. Until then, a change carried by the index (an indexed attribute of the row) has no effect on the pages, while a condition that `restrictEngine()` reads live, such as a `whereIn()` on keys read from the database, applies at once. On the Scout `database` and `collection` drivers, the perimeter and the restrictions run on the live table, so a change applies at once. On a row that the index still matches but a restriction now excludes, the write gates (`update`, `delete`, `restore`, `forceDelete`) answer `false`, since they read the `RestrictsQueries` restrictions again, while `view` and the custom gates give the answer of the policy; an action skips such a row, without a `403`: it answers `200` and leaves the row out of `impacted`. Actions on search results still read their keys through the `RestrictsQueries` restrictions. This SQL read stays, for text and list searches, with no option to turn it off. Includes and aggregates of the page rows apply their own `perimeterQuery()`. Keys follow `getScoutKeyType()` (`int`/`integer` or string): a model whose scout key is a string column declares it. The model's `search()` override, `getScoutModelsByIds()` and `queryScoutModelsByIds()` are not used.
- Lists through the engine, on request: `ScoutEngine::make()->...->servesLists()` (off by default) lets a search without text run on the engine when its body sends `"source": "engine"` at the root of `search`. It forces nothing: without that key (or with `"source": "database"`, the default), a list without text, or with a blank text, stays the normal SQL search, with its whole grammar, `perimeterQuery()` and `RestrictsQueries`. `"source": "database"` is the SQL search of the resource, not the Scout `database` driver. A filled text always runs on the engine: `"source": "engine"` is accepted with it, `"source": "database"` with it is a `422` ("The search.source field cannot be database with a text: a text search runs on the search engine."). `source` is reserved: on a resource without `servesLists()` it is a `422` ("The search.source field is prohibited."), and includes and metric searches refuse it everywhere. HTTP searches, `Rest::search()->page()`, `render()` and `lazy()` bodies, and actions whose target is the search (sync, queued, batched) follow it: `lazy()` with `engine` reads every key from the engine, then streams the rows by chunks (see `lazy()`). With `"source": "engine"` and no text, the engine runs its match-all query (`*` on Typesense, empty elsewhere) with the filters, sorts, page and total of the request; the rows load by key as above, so `perimeterQuery()` does not apply to the engine lists: put every condition that keeps rows from some users in `perimeter()` or a `RestrictsEngineQueries` extension. `rest:check` notes a resource that serves its lists and overrides `perimeterQuery()`, without failing: mirror that perimeter in `ScoutEngine::perimeter()`. To keep one vocabulary for both sources, index the related values that clients filter on as flat attributes, and write the scopes that clients need as instructions that implement `AppliesToEngine`. The grammar of an engine list is the one of the engine next to a text, except that `@relevance` needs a text. A scope, a relation path in a filter or a sort, an attribute outside the grammar, an instruction without `AppliesToEngine` and `@relevance` without text are a `422`: "The search.scopes field is refused: a list sent with source engine runs on the search engine, which does not run it." Nothing falls back to SQL. Without a sort, an engine list is ordered descending, like a SQL search: on `tieBreaker()` when declared, otherwise on the scout key when the engine can sort on it (always on `database`, `collection`, `null` and Turbopuffer; on Meilisearch and Typesense when `sortable()` declares it), so pages do not overlap; Algolia: not stable. On `database`, `collection` and `null` the key is also the implicit tie-breaker behind client sorts. An engine list ignores `defaultOrderBy()` (`rest:check` notes an override). `->tieBreaker('ulid')` names a unique attribute that the index sorts (`sort: true` on Typesense, a string field too; `sortableAttributes` on Meilisearch) and needs no `filterable()` or `sortable()` entry: an unsorted engine list follows it descending, and a sorted one ends on it descending unless a requested sort holds it. Its uniqueness is not checked. A ULID or UUID v7 key is unique and ordered by time: a string copy of it makes a natural tie-breaker, and `desc` reads the newest first, like the SQL default order. SQL lists end on the key `desc`: for both sources to order ties the same way, choose that string copy of the key as tie-breaker, and index sorted attributes with the precision of their column (a timestamp indexed to the second does not order rows of the same second like the database). Typesense keeps one of its 3 sorts for it (the client gets 2, `max_list_sorts: 2`); Meilisearch, `database`, `collection` and `null` always append it; Turbopuffer (one sort without text) uses it only for unsorted engine lists; on Algolia (no sort without text) it throws `InvalidTextSearchException` at the first search (end the `customRanking` on a unique attribute instead). Engine lists only: without `servesLists()` it throws, and a text keeps its relevance order. `rest:check` notes, without failing: on Typesense, a resource without `tieBreaker()` (never `id`); on Meilisearch (or a profile of an extension that does not sort on the key), a resource with neither `tieBreaker()` nor its key in `sortable()`; on Turbopuffer, a `sortable()` attribute other than the key and the tie-breaker (a client sort keeps no tie-breaker); on Algolia, that the index ranking decides the order. `tieBreaker()` on Algolia, like any declaration that the engine search refuses (`id` in `sortable()` on Typesense), is a `rows` problem for every `ScoutEngine` resource. `tie_breaker` shows in `/details`: name an attribute every client may see.
 `perimeter()` or `withoutPerimeter()` stays required, and the extension kinds apply as for a text search. `/details` adds `"lists": true` (engine lists available on request) and `max_list_sorts` to `text.engine`; the OpenAPI search and action search are a `oneOf` of two named branches: `{Resource}DatabaseSearch`, the default (`source` absent or `database`, the SQL grammar, sorts without `@relevance`, the SQL `trashed`, a `text` whose `value` must be blank: `pattern` `^\s*$` or `null`), and `{Resource}EngineSearch` (`"source": "engine"` required, a text accepted, the engine grammar: `{Resource}EngineFilter`, `{Resource}EngineSort`, no `scopes`); the schemas of other resources do not change. On an engine that accepts groups, `{Resource}EngineFilter` is a `oneOf` of `{Resource}EngineFieldFilter` (the conditions, with `type` `and` or `or`) and `{Resource}EngineFilterGroup` (`nested`). The profile must implement `Lomkit\Rest\Text\Engine\Profiles\ListsWithoutText` (`matchAll(): string`, `listSortKeys(): int`): every built-in profile does; another one throws `InvalidTextSearchException` at the first search, and `rest:check` reports it under `engine_lists` (`resources`, the resources that serve their lists on request, `problems`, `notes`). On the `null` driver the engine lists are empty: `rest:check` notes it without failing, so run it with the Scout driver of production (`SCOUT_DRIVER`).
- Engine pages: every page of an engine search, with or without text, adds `dropped` after `total`: the rows of the page that the SQL read by key left out (a row deleted since indexing, a global scope, `search.trashed`), `0` in the normal case. `total_capped` is `true` when the engine caps its total: Turbopuffer at 10,000. Typesense, Meilisearch (whose `totalHits` stays exact beyond `pagination.maxTotalHits`) and Algolia leave it out.
- Engines: `collection`, `database`, `meilisearch`, `typesense`, `algolia`, `turbopuffer`, `null`, and subclasses of them; another engine class is refused unless an extension provides its profile (`ProvidesEngineProfiles`).
  - `collection`, `database`: every operator and sort, exact totals; the `database` engine reads only the scout key column of the rows that match, without the default eager loads of the model. They do not compare lists of strings, nor does `null`: a `StringListAttribute` is accepted in the declaration, and comparing it throws `InvalidEngineQueryException`.
  - `meilisearch`: exact totals up to the index `pagination.maxTotalHits`; declare `filterableAttributes` (with the `indexAttributes()` and perimeter attributes) and `sortableAttributes` in the index settings.
  - `typesense`: `query_by` required in `scout.typesense.model-settings.<class>.search-parameters` (or `typesenseSearchParameters()`, which must not return `q`, `filter_by`, `sort_by`, `per_page`, `page` or `group_by`: the first search throws `InvalidTextSearchException`, and `rest:check` reports it under `rows`); pages of at most 250; at most 3 sorts (2 in a list with `tieBreaker()`). `sortable()` and `tieBreaker()` refuse `id`, the document id, which Typesense does not sort: index a copy of the key under another name with `sort: true`. Every search sends `filter_curated_hits: true`, so pinned hits and curation `includes` follow the perimeter and the filters; `filter_curated_hits` and `nl_query` are refused in `options()` and in `typesenseSearchParameters()` (`rest:check` reports them under `rows`). `filter_curated_hits` exists since Typesense 0.24 (verified on 30.1); a preset must not enable `nl_query`. A search whose query string would pass 3,500 characters (long filters: many list values, many client `or`s, access conditions) goes through `/multi_search` automatically, with no option and the same parameters (Typesense refuses a GET over 4,000 characters); a vector search stays with Scout. An error inside its `200` answer throws `EngineSearchException`, with the Typesense exception of the code as previous; a missing collection throws there (code 404) while a shorter search gets an empty page. A search-only key (`documents:search`) may call it. A `TypesenseEngine` subclass that overrides `executeSearch()` is bypassed above the threshold. Keep access filters compact anyway: one `string[]` of keys matched with one `whereIn()`, not many `or`s.
  - `algolia`: no sorts (`sortable()` throws); `@relevance` alone is accepted. Every search sends `enableRules: false` (a promoting rule ignores the filters by default), which turns off every rule consequence: promotion, hiding, query rewrites, contextual filters and pinning. Express visibility as an indexed attribute in `perimeter()` or `filterable()`, ranking through the index settings. `enableRules` and `params` are refused in `options()`. A list sends an empty query and no sort. No `or` and no `nested` filter (a `422`): Scout replaces the `filters` option.
  - `turbopuffer`: no sorts next to a text; pages within the first 10,000 results; the total counts the documents matching the filters, not the text. A resource that serves its lists can declare `sortable()`: an engine list takes one sort, which ranks the documents.
  - `collection` lists load every matching row to page them: keep them for tests and small tables.
  - `null`: always an empty page, without SQL.
  - Meilisearch and Typesense compare filter strings without regard to case: prefer `Integer`, `ID`, `Boolean` or `Enum` perimeter attributes.
- `EngineQuery` (perimeter and `handleEngine()`): `where($attribute, $operator, $value)` with `=`, `!=`, `<`, `>`, `<=`, `>=`; `whereIn()` and `whereNotIn()` with a list; `whereAny(fn (EngineConditionGroup $group) => ...)` for one OR-ed group of conditions (`where()`, `whereIn()`, `whereNotIn()`, `whereAll()`, `whereAny()` inside; `Lomkit\Rest\Text\Engine\EngineConditionGroup`), AND-ed with the perimeter, the restrictions, the other instruction conditions, the string lists and the client filters, so it never widens past them, and matching nothing when empty; `filtersWithGroups(): bool` tells whether the engine accepts groups (the built-in Typesense, Meilisearch, Turbopuffer, `database`, `collection` and `null` profiles), and `whereAny()` elsewhere (Algolia, a provided profile) throws `InvalidEngineQueryException` naming the instruction, the resource and the engine; no `whereAll()` at the root, which is already AND-ed; `orderBy()` on a `sortable()` attribute; `options([...])` merged, never replaced. Only declared attributes and their operators; values are converted to the attribute type, and anything else throws `InvalidEngineQueryException` (a `LogicException`). A value refused inside an instruction (one the attribute cannot take, or one the engine cannot match as it is, such as a number written with `+`) answers `422` under `search.instructions.N`; in the perimeter it throws `InvalidEngineQueryException`; normalise client-typed values in the instruction. On a single-value attribute, repeated `whereIn()` lists intersect and repeated `whereNotIn()` lists add up; on a list of strings (`StringListAttribute`), two `whereIn()` lists are AND-ed (a row shares a value with each), sending only the narrower when one holds the other (see `DeclaresIndexAttributes`). An empty `whereIn()` returns an empty page without calling the engine. There is no `query()` callback.
- Actions with a filled text read every key from the engine first (pages of `chunkCount`), then load each chunk in SQL by key, without `perimeterQuery()` but through the `RestrictsQueries` restrictions, unlike a page, before running, queueing or batching: a row that the index still matches but a restriction now excludes is not checked by `authorizeEach()` nor handed to the action. More matches than `maxResources` is a `422` under `search`; `search.limit` acts on the first `limit` results. Without `search.limit`, the action reads Meilisearch `pagination.maxTotalHits` or Algolia `paginationLimitedTo`: the application key must be allowed to read the index settings (a `422` otherwise), and a search that reaches a limit not above `maxResources`, or any limit without a cap, is a `422`, so set these limits above `maxResources`. Set `scout.after_commit` to `true`.

## `mutate` payload

`POST /api/users/mutate` performs **batched** create/update with relation operations:

```json
{
  "mutate": [
    {"operation": "create",
     "attributes": {"name": "Jane"},
     "relations": {
       "posts": [
         {"operation": "create", "attributes": {"title": "Hello"}},
         {"operation": "attach", "key": 42, "pivot": {"role": "owner"}}
       ]
     }},
    {"operation": "update", "key": 7, "attributes": {"name": "John"},
     "relations": {
       "roles": [{"operation": "sync", "key": [1, 2, 3], "without_detaching": true}]
     }}
  ]
}
```

Per-item keys:

| Key | Type | Used by | Purpose |
| --- | --- | --- | --- |
| `operation` | string | all | `create`, `update`; in `relations` also `attach` and `detach`, plus `sync` and `toggle` on many-to-many relations, `sync` on `HasMany` and `MorphMany` relations that declare `syncable()`, and `delete` on child relations that declare `deletable()`, less the operations that the relation leaves out with `onlyOperations()` or `withoutOperations()` |
| `attributes` | object | create / update / sync / toggle | Field values; only the fields the operation can write, validated by the field rules and the resource rules |
| `key` | int / string / array | update / attach / detach / sync / toggle / delete | Target model id(s), typed like the resource's `ID` field; a list only in an entry of a to-many relation |
| `version` | string | update, on a `versioned()` resource only | The `updated_at` the client read, as the search returns it; another value answers `409` and writes nothing |
| `relations` | object | all but `delete` | Map of `relationName → [operation objects]` (recursive) |
| `pivot` | object | entries of many-to-many relations only: `create`/`update`/`attach`/`sync`/`toggle` (refused on `detach`) | Pivot values; only the pivot fields the operation can write, validated by their rules |
| `without_detaching` | bool | `sync` | When `true`, behaves like `syncWithoutDetaching`; required and `true` on a many-to-many relation that does not accept `detach` |

An unknown key in an entry is a `422` on that key (`The mutate.0.atributes field is prohibited.`), and so are `pivot` outside an entry of a many-to-many relation and `type` outside an entry of a `MorphTo` relation. A `MorphTo` entry sends `type` (its morph type), required with several targets. `mutate`, to-many relations and `key` lists must be JSON lists (`The mutate field must be a list.`). Messages name `mutate` keys as written (`mutate.0.without_detaching`), unless a field's `label()` or the request's `attributes()` names them. `$request->payload()` returns the parsed entries as `Lomkit\Rest\Mutations\MutationNode` objects once the request passed validation, and the endpoint writes them.

Limits (`rest.limits`): `mutate` takes at most `sizes.mutate` entries (default `100`), each to-many relation at most `sizes.relation_entries` entries (default `100`), each key of a `delete` entry counting as one, and a `key` list at most `sizes.values` keys (default `100`). `relations` nest up to `depths.mutations` levels (default `3`): a deeper `relations` is a `422`, `The mutate.0.relations.products.0.relations.category.relations.products.0.relations field is prohibited.`. In `totals.entries`, a relation list and the `key` lists of its entries count once for each row of the parent entry, nested levels multiplying: under an entry with `"key": [1, 2, 3]`, `"tags": [{"operation": "attach", "key": [4, 5]}]` counts 3 for the list and 6 for the keys. A `sync` detaches at most `totals.entries` attached rows of each parent row: one that would detach more is a `422` on its `key`, and nothing is written.

Writes go through the fields:

- `create` accepts the creatable fields, and `update`, `sync` and `toggle` accept the updatable fields (`Lomkit\Rest\Fields\MutationOperation::writeOperation()` maps the operation). Fields are creatable and updatable by default; `ID` and `readonly()` fields are not, so declare `->creatable()` on a key the client sends (a UUID). `writeOnly()` and `inputOnly()` fields are accepted (an `inputOnly()` field needs no `fillUsing()` and is never written on the model); a `virtual()` field only with `fillUsing(Closure(Model, mixed): void)`, which runs after the other fields of the entry. Another key is a `422` under `{entry}.attributes`: `The created_at key of the mutate.0.attributes field is not writable on create.` (`on update.` for `sync` and `toggle`), with or without Precognition.
- Each attribute is validated by its field: the type's base rule (`null` refused unless `nullable()`, arrays refused except on `Json`), `rules()`, and `creationRules()` or `updateRules()`. A rule naming another declared field (`required_if:featured,true`, `after_or_equal:published_on`) compares with that attribute in the same entry.
- A `Json` field works with or without a JSON cast on the model. When the model writes the attribute as it is (no cast, or a `string`, `encrypted` or `AsStringable` cast, and no set mutator), the field writes `json_encode()` of the value and the response returns the decoded column. Any other cast (`array`, `json`, `collection`, `AsArrayObject`, `AsCollection`, `AsFluent`, `AsVector`, a cast class of the app) or a set mutator (`setXAttribute()`, an `Attribute` with `set`) receives the value as sent and does both. A `fillUsing()` callback receives the value as sent. A `Json` pivot field does the same with the casts and mutators of the pivot class, so a `json` pivot column works on the default `Pivot`.
- In a nested write, the keys the relation sets win over the entry's attributes: the parent key and morph type (`getMorphClass()`, so morph map aliases) of `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany`, `MorphMany`, and the foreign key and morph type that `BelongsTo` and `MorphTo` associate. The parent relation's keys win over the entry's own `BelongsTo` or `MorphTo`, and the `BelongsTo` and `MorphTo` keys are read after the `mutating()` hook, so a key the hook associates is kept.
- Under `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` and `MorphMany`, `update` and `detach` reach only rows whose foreign key (and morph type) names the parent; `attach` may move a row of another parent. `attach`/`create` under `HasOne` or `MorphOne` is a `422` on the relation entry while the parent has a related row (`The mutate.0.relations.loan field is prohibited: this relation already holds a record. Detach it first.`) unless an earlier entry detaches it (a relation that does not accept `detach`, or whose foreign key or morph type does not accept null, ends the message with what it accepts instead: `... and does not detach it. Update that record instead.`, `Delete it first.` on a `deletable()` relation, or both); the of-many forms are exempt. Under `BelongsTo` and `MorphTo`, `detach` names the current owner (and `type`), never under a created row. `detach` is a `422` on its `key` when the foreign key (or the morph type) does not accept null (`The mutate.0.relations.team.key field is prohibited: this relation cannot be detached, its link column does not accept null.`): withdraw `detach` from such a relation. Other keys are a `422` `The selected ... is invalid.`. The checks follow the entries in write order, during validation. A `MorphMany` detach clears the morph type.
- `delete` removes child rows in the transaction of the mutation: `{"operation": "delete", "key": [102, 103]}` (a key, or a key list under a to-many relation). A `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` or `MorphMany` relation accepts it once it declares `->deletable()` (`HasMany::make('lines', LineResource::class)->deletable()`); without it, at the root of `mutate` and on `BelongsTo`, `MorphTo` and many-to-many relations, it is a `422` (`The selected mutate.0.relations.lines.0.operation is invalid.`). A `delete` entry takes no `attributes` and no `relations` (`422`). Each key names a row that the related resource's `perimeterQuery()` returns and that is a child of the parent when the entry is written, else `The selected ... key is invalid.`; a deleted row that another entry of the request also names is a `422` on the `key` of the `delete` (`The mutate.0.relations.lines.1.key field has a duplicate value.`). Before any write, each row is checked with the `delete` ability of the related resource (as on `destroy`) and with the link check of `detach` (the relation's `detach` ability, else `update` on the parent): a refusal is a `403` naming the row, and nothing is written. The row goes through the related resource's `performDelete()`: a `SoftDeletes` model is soft deleted, never force deleted, and the model events run. `mutatingAll()`, `mutatedAll()` and `ResourceMutated` see the deletions; the `destroying()`, `destroyed()`, `destroyingAll()` and `destroyedAll()` hooks of the `destroy` endpoint do not run, so put a rule that holds on both endpoints in the policy or in a model observer.
- A `HasMany` or `MorphMany` relation accepts `sync` once it declares `->syncable()` (`HasMany::make('lines', LineResource::class)->deletable()->syncable()`). On such a relation, `sync` checks a complete list and writes nothing: it lists the children to keep, and the entries next to it write the changes. `[{"operation": "sync", "key": [101, 102, 103]}, {"operation": "update", "key": 101, "attributes": {"quantity": 3}}, {"operation": "delete", "key": 104}, {"operation": "detach", "key": 105}, {"operation": "create", "attributes": {"product_id": 7}}]` keeps 101 to 103, updates 101, deletes 104, detaches 105 and creates a line; the removals are the usual `delete` (needs `deletable()`) and `detach` entries, with their policies, link checks and limits. A relation list takes one `sync`, next to `create` entries, `update` entries of listed keys and `delete` or `detach` entries of other keys, else a `422`; the `sync` takes `key` alone, a key or a list (`attributes`, `relations` and `without_detaching` are a `422`). Each key is a current child; under a parent created in the request only `[]` is valid, and under a key list of parents each listed key must be a child of every parent, so in practice only `[]`. A list holds at most `limits.sizes.values` keys (`100`): a parent with more visible children cannot be synced (`422` or `409`) until the limit is raised. A row that another entry of the request names and whose parent is the synced one must be listed or removed in the list, else a `422` on the `key` of the sync; an entry anywhere in the request that deletes, detaches or moves a row that the sync keeps is a `422` on its `key` (`The mutate.1.relations.lines.0.key field removes or moves a related row that a sync entry of its parent keeps.`). Inside the transaction, after the policies (a refused policy answers `403` first, and nothing is locked) and before any write, the package locks the synced parents and reads, with a locking read through the related resource's `perimeterQuery()`, one child that each list neither keeps nor removes: when there is one, the request answers `409`, writes nothing, and lists every sync in conflict: `{"message": "The relation has a related row that the sync neither lists nor removes. Read the relation again, without include limits or filters, then send the request again.", "conflicts": [{"reason": "unlisted", "path": "mutate.0.relations.lines.0", "key": 106}]}` (`path` names the sync entry, `key` a child that it leaves out). Rows outside the perimeter or hidden by a global scope (trashed rows included) do not count. The usual cause is a list read through an include that stopped at its limit (`@more`), a filtered include, or a child that another request added since the read: read the relation again without include limits or filters, then send the request again. The check holds when it runs: syncs of the same parent wait for each other on the parent lock, but another writer can still add a child after the check and commit, notably on PostgreSQL and on a `MorphMany`, whose morph columns have no foreign key; index the foreign key column of a synced relation. A deadlock retry runs the check again on fresh reads. A custom relation that lists `MutationOperation::Sync` in `mutationOperations()` keeps the sync that links the rows it names and checks nothing; it cannot declare `syncable()` (`InvalidRelationException`), nor can `onlyOperations()` or `withoutOperations()` name `sync` on a has-many relation.
- `sync` and `toggle` compare their keys with the attached rows that the related resource's `perimeterQuery()` returns (one query per parent row and relation); other attached rows stay. `update` reads the same way whether the rows it names are attached (only those rows, none under a created parent): it attaches the others and rewrites the pivot of the attached ones when it sends `pivot`. An `attach`/`detach`/`sync`/`toggle` target without attributes is saved only when its own keys change (a moved child, with its model events), and runs its resource hooks only when its own `relations` change.
- `pivot` goes through the pivot fields of the relation (see Relationships): `create` and `attach` add a pivot row and accept the creatable pivot fields with `creationRules()`; `update`, `sync` and `toggle` accept the updatable pivot fields with `updateRules()` (`MutationOperation::pivotWriteOperation()` maps the operation); `detach` refuses `pivot`. `attach` of a row that the parent already holds, or that an earlier entry attaches, is a `422` under `{entry}.key` (`The mutate.0.relations.tags.0.key field holds a record that is already attached. Use update or sync to change its pivot.`) unless an earlier entry detaches it (one query per parent row and relation). `readonly()` pivot fields are refused, `writeOnly()` ones accepted. Each value is validated by its field (type base rule, `nullable`, `rules()`), with errors under `{entry}.pivot.{key}`, also when `pivot` is missing; another key is a `422` under `{entry}.pivot` (`The created_at key of the mutate.0.relations.tags.0.pivot field is not writable on create.`). A rule naming another pivot field compares with the pivot of the same entry, and a `Rule::when()` condition in a pivot field rule reads the pivot of its entry. Only the writable pivot keys reach the database. Limit: a row that `update`, `sync` or `toggle` adds gets the update rules, since validation runs before the database is read; use `attach` to add a row with the creation rules.
- A custom relation lists its operations as `MutationOperation` cases in `mutationOperations()`. `delete` is not read from that list: a child relation accepts it with `deletable()` only. A relation that returns `[]` takes no entry: `mutate` refuses it (`The mutate.0.relations.replies field is prohibited.`), as on `HasOneThrough` and `HasManyThrough`, and the OpenAPI document leaves it out of `relations`. The package writes each relation by the class of its Eloquent relation; a relation has no write hook: change a write in the resource's `mutating()` and `mutated()`. The pivot rows of a many-to-many relation are written before `mutated()` runs: to write them another way, declare a pivot persister on the relation with `persistedBy()` (see Relationships).
- `withoutOperations(MutationOperation ...$operations)` withdraws operations from any relation (`HasMany::make('lines', LineResource::class)->withoutOperations(MutationOperation::Detach)`), and `onlyOperations(MutationOperation ...$operations)` keeps only the listed ones (`->onlyOperations(MutationOperation::Attach, MutationOperation::Sync)`). The relation accepts the operations of `onlyOperations()` (all its operations without it) less those of `withoutOperations()`, whatever the order of the calls; several `onlyOperations()` calls keep the operations that every call lists, several `withoutOperations()` calls add up, and `onlyOperations()` without operations makes the relation read-only (`mutate` refuses it: `The mutate.0.relations.labels field is prohibited.`; `delete` stays on `deletable()`). An entry with an operation that the relation does not accept is a `422` (`The selected mutate.0.relations.lines.0.operation is invalid.`), and `/details` and the OpenAPI document leave it out. A relation whose `update` is left out by `onlyOperations()` or `withoutOperations()` writes its related rows on `create` only: `attributes` on `sync` and `toggle` and `relations` on `attach`, `detach`, `sync` and `toggle` are a `422` (`The mutate.0.relations.labels.0.attributes field is prohibited when mutate.0.relations.labels.0.operation is sync.`), and the OpenAPI document leaves them out of these entries. It still writes the pivot: an `attach` with `pivot` adds pivot rows, and a `sync` with `pivot` rewrites the pivot columns of the rows it names. A custom relation whose `mutationOperations()` never listed `update` writes its related rows as before. A many-to-many relation that does not accept `detach`, by either method, keeps its rows attached: it does not accept `toggle` either, and `sync` needs `"without_detaching": true`, else a `422` on `without_detaching` (`The mutate.0.relations.tags.0.without_detaching field must be true: this relation does not detach rows.`). The operations belong to the relation, not to the link: the inverse relation (`Tag::tickets` for `Ticket::tags`) still detaches rows unless it limits its operations too. Listing `delete` (a child relation accepts it with `deletable()` only) or an operation that the relation does not accept in either method throws `Lomkit\Rest\Exceptions\InvalidRelationException` when the relation is declared. A custom relation whose `mutationOperations()` leaves out `detach` keeps its `sync` and `toggle` as they are. Withdraw `detach` from a relation whose foreign key or morph type does not accept null: `rest:resource --generate` does it, and `rest:check` reports such a relation that keeps it.

**Response**: one entry per entry of `mutate`, at the same index — for the payload above, `{"operations": [{"operation": "create", "key": 72979, "relations": {"posts": [{"operation": "create", "key": 312}, {"operation": "attach", "key": 42}]}}, {"operation": "update", "key": 7, "relations": {"roles": [{"operation": "sync", "key": [1, 2, 3]}]}}]}`. Each entry has `operation`, `key` (the new key on `create`, the sent key or key list otherwise) and, when it sent `relations`, `relations` keyed as sent (an object for a to-one relation, a list for a to-many one); an entry of a `MorphTo` adds `type`, the morph type of its row. `sync` and `toggle` answer the keys they sent, not the rows they detach or attach besides; `delete` answers the keys it deleted, as sent; under a key list an entry runs once per key and answers once, a `create` with the list of its keys. To get the rows back, send `response`:

**Records**: `"response": {"selects": [{"field": "name"}], "includes": [{"relation": "posts"}], "gates": ["update"]}` next to `mutate` (it also takes `aggregates`) adds `records` after `operations`: one row per entry of `mutate`, at the same index, rendered like a search row (custom `map()` included), read after the transaction through the resource's `perimeterQuery()` — `null` when the row is out of it or gone. Nested entries get no record: reach their rows through `includes`, which keep their `limit` per record. Other search keys (`filters`, `sorts`, `limit`, `text`, ...) and the `create` gate are a `422` (`The response.filters field is prohibited.`). The block needs `viewAny` on the resource and on every resource its includes and aggregates reach, checked before any write (`403`, nothing written), and its gates answer for the rows as written.

**Versioned rows**: a resource that returns `true` from `versioned()` (default `false`) and declares `DateTime::make('updated_at')->readonly()` lets each `update` entry send `version`, the `updated_at` the client read (`"version": "2026-12-01T10:00:00.000000Z"`). In the transaction, after the row checks (`403` first) and before `mutatingAll()`, one `SELECT ... FOR UPDATE` per resource reads the rows again (on every deadlock retry); when a row has another version the request answers `409` and writes nothing, no hook, no `ResourceMutated`: `{"message": "The record was changed by another request.", "conflicts": [{"reason": "version", "path": "mutate.1", "key": 7, "version": "2026-12-01T10:04:12.000000Z"}]}` (`version` is `null` when the row is gone; `reason` tells a version conflict from a sync conflict). `version` is optional; entries under `relations` of a versioned resource accept it too, and a key list needs every row at that version. `version` on a resource that is not versioned, or on an operation other than `update`, is a `422`. `versioned()` without model timestamps or without the `updated_at` field throws `InvalidResourceException`. Use `$table->timestamps(precision: 6)`, since seconds cannot tell two saves of the same second apart, and read the new version back with `"response": {"selects": [{"field": "updated_at"}]}`. `destroy`, `restore` and `forceDestroy` take no version.

`HasOneThrough` / `HasManyThrough` cannot be mutated — chain through the intermediate relation instead.

## Custom actions (`operate`)

Generate:

```bash
php artisan rest:action SendWelcomeNotificationAction   # → app/Rest/Actions/
```

```php
class SendWelcomeNotificationAction extends \Lomkit\Rest\Actions\Action
{
    // Optional. The rows the action runs on: ActionTarget::Search (default), ActionTarget::Resources
    // (the caller names the models by id) or ActionTarget::None (no model).
    // public \Lomkit\Rest\Actions\ActionTarget $target = \Lomkit\Rest\Actions\ActionTarget::Resources;

    // Optional. Cap on the rows the action runs on, for every target (default 1000): more is a 422.
    // null removes the cap. ->maxResources(5000) or ->maxResources(null) also sets it when declaring.
    // public ?int $maxResources = 1000;

    // Optional. Batch size when processing models (default 100).
    // public int $chunkCount = 100;

    // Optional. Hints for clients, given in details: ask before running, and the text to show.
    // public bool $destructive = true;
    // public ?string $confirm = 'Send the welcome notification?';

    // Optional. A confirmation that the endpoint checks: return one and the first request answers 428
    // with a signed token; the same body sent again with that token runs the action. null runs at once.
    // public function confirmation(\Lomkit\Rest\Actions\ActionFields $fields, int $rows): ?\Lomkit\Rest\Confirmation\Confirmation
    // { return $rows < 50 ? null : \Lomkit\Rest\Confirmation\Confirmation::make("Notify {$rows} users?")->data(['rows' => $rows]); }

    // Optional. A policy ability checked on every row before the action runs (403 on a refused row).
    // public function authorizeEach(): ?string { return 'update'; }

    // Optional. Transactions: Chunk (default, one per chunk, also around handle() in the worker),
    // Whole (all chunks in one, synchronous actions only, also ->atomic()), Row (one per row, queued too,
    // also ->transactionPerRow(); rows reach handleRow() below, not handle()), None (also ->withoutTransaction()).
    // public \Lomkit\Rest\Actions\ActionTransaction $transaction = \Lomkit\Rest\Actions\ActionTransaction::Whole;

    // Optional. Route middleware of this action, after the resource and operate middleware.
    // public array $middleware = ['throttle:exports'];
    // public array $withoutMiddleware = ['auth:sanctum'];

    public function handle(\Lomkit\Rest\Actions\ActionFields $fields, \Illuminate\Support\Collection $models): void
    {
        // $fields->expires_at is a CarbonImmutable; $fields->notify is a bool, true when not sent
        foreach ($models as $model) { /* ... */ }
    }

    // With ActionTransaction::Row, instead of handle(): beforeRow() runs first, outside any transaction
    // (an external call, not run again on a deadlock), then handleRow() inside the transaction of the row.
    // public function beforeRow(\Lomkit\Rest\Actions\ActionFields $fields, \Illuminate\Database\Eloquent\Model $row): void {}
    // public function handleRow(\Lomkit\Rest\Actions\ActionFields $fields, \Illuminate\Database\Eloquent\Model $row): void {}

    public function respond(\Lomkit\Rest\Actions\ActionFields $fields, int $impacted): ?\Lomkit\Rest\Actions\ActionResponse
    {
        return \Lomkit\Rest\Actions\ActionResponse::message("{$impacted} users notified"); // optional, null by default
    }

    public function fields(): array
    {
        return [
            \Lomkit\Rest\Fields\Date::make('expires_at')->rules('required'),
            \Lomkit\Rest\Fields\Boolean::make('notify')->default(true),
        ];
    }
}
```

Register on the Resource, by its class:

```php
public function actions(): array
{
    return [
        SendWelcomeNotificationAction::class,
    ];
}
```

**List an action by its class.** The action carries its own configuration in its properties (`public ?string $name = 'Send welcome';`, `public array $middleware = ['throttle:mails'];`, `public bool $destructive = true;`, `public ActionTarget $target = ActionTarget::None;`), and the container builds it only when it is used: an `operate` request for its key, `/details`, the OpenAPI document, `rest:check` or a queued run. A request for another action never builds it, and its constructor can inject services. When the routes register, the route key comes from the default value of `$uriKey`, else of `$name`, else from the class name, and the middleware from the defaults of `$middleware` and `$withoutMiddleware`, all read without building the class. `$uriKey` sets the key apart from the name: `public ?string $uriKey = 'end';` on `EndAttachmentAction` gives `/actions/end`, and `/details` keeps the name `End Attachment`. `InvalidActionException` refuses, when the routes register, a class that overrides `name()` or `uriKey()` (set `$uriKey` and `$name`, or list it as an instance), `Action::class` itself, a class that does not extend `Action`, and an abstract class. A built action whose key, `$middleware` or `$withoutMiddleware` differ from these defaults, such as a constructor that calls `$this->middleware()` or a promoted constructor parameter `$middleware` or `$uriKey`, throws `InvalidActionException` and does not run; so does a container binding that returns another class, with a message that names the binding. The other declaration errors of a class entry (`InvalidActionException`, `InvalidFieldException`, a constructor parameter that the container cannot resolve) throw when it is first built, not when the routes register: `rest:check` builds every action and metric and reports these errors, so run it in CI. Each action route also records the key and middleware it was registered with, and survives `route:cache`: an action, listed by class or as an instance, whose key or middleware differ when a request or a queued run builds it throws `InvalidActionException` and does not run, so run `php artisan route:cache` again after you change them. An instance still works, for an action reused with other settings in several resources: `ExportTickets::make()->middleware('throttle:exports')->meta(['color' => '#FFFFFF'])` (`meta()` merges; `getMeta()` reads). `make()` calls the constructor with the arguments it receives, not through the container.

Call:

```
POST /api/users/actions/send-welcome-notification
{
  "fields": [{"name": "expires_at", "value": "2026-04-29"}],
  "search": {"filters": [{"field": "has_received_welcome", "value": false}]}
}
```

Note the **`fields` payload is an array of `{name, value}` pairs**, not an object, and each name may appear only once (a repeated name is a `422` under `fields.{index}.name`). An entry accepts `name` and `value` only: another key is a `422` (`The fields.0.default field is prohibited.`). The list takes at most `rest.limits.sizes.fields` entries (default `100`), as do the `fields` of an instruction. The `search` block resolves the target models (the whole `search` schema without `page`, which is a `422`; `text` only on a resource that declares `text()`, and the action then acts on the matching rows only, while on other resources `text` is a `422` "The search.text field is prohibited."; with `ScoutEngine`, see "Search engines" for how the keys are read and capped). Actions with the `Search` target require `search`, an object: `"search": {}` runs the action on every model of the perimeter, and a body without `search` is a `422` under `search` ("The search field is required."). Actions with the `None` target omit `search` and receive an empty collection.

The target of an action (`Lomkit\Rest\Actions\ActionTarget`, the `$target` property or `->target()` when declaring) decides what the request body may carry:

| Target | `search` | `resources` | Models impacted |
|---|---|---|---|
| `ActionTarget::Search` (default) | required | prohibited | whatever `search` resolves — every model with `"search": {}`, at most `$maxResources` |
| `ActionTarget::Resources` | prohibited | required, list of ids | exactly the ids named, each returned by the resource's `perimeterQuery()` |
| `ActionTarget::None` | prohibited | prohibited | none, `handle()` gets an empty collection |

Reach for `ActionTarget::Resources` when an action must never run on every model: the caller has
to name its targets, and omitting `resources` is a `422`. Ids that do
not exist, or that `perimeterQuery()` hides, are a `422` under `resources.{index}`, checked with one query
per 1,000 ids. Keys are typed like the resource's `ID` field, and repeated ids are a `422`.
`resources` is capped at
`$maxResources` ids per request (default 1000) — lower it per action when the blast radius should be
smaller, raise it, or set it to `null` to remove the cap on every target.

```jsonc
// POST /api/users/actions/deactivate-users
{ "resources": [1, 5, 9], "fields": [{ "name": "reason", "value": "spam" }] }
```

`details` (with `with=actions`) gives each action's target as `"target": "search"`, `"resources"` or `"none"`, and `destructive` and `confirm` (set with `->destructive()` and `->confirm('...')` when declaring, or as properties; `false` and `null` by default; hints for clients only), `confirmation` (`true` when the action declares `confirmation()`), and with `actions.authorized`, `authorized` (whether the user passes the abilities of its route).

**Fields are typed `Lomkit\Rest\Fields\*` objects.** Each field is validated with its type rules, `nullable()` and `rules()` as a normal Laravel validation: presence and cross-field rules (`required`, `required_if:status,published`, `present`, …) fire even when a field is absent from the `fields` array. Validation errors are keyed by field name — `fields.{name}` (e.g. `fields.expires_at`) — while an unknown or missing field name is reported positionally as `fields.{index}.name`. An `Enum` field must name its enum class (`Enum::make('status', PostStatus::class)`), because action fields are not bound to a model. Field names must not be numeric: `Integer::make('2')` throws `InvalidFieldException`. The request's `messages()` and `attributes()` apply to the `fields.{name}` keys, and so do translation lines keyed by the full key (`validation.custom.fields.{name}.{rule}`); `validation.attributes.{name}` still names the field, unless the field declares `label()`.

**Field rules run in the request's validator.** A rule that names another input compares with that input: the field parameters of Laravel's dependent rules (`required_if`, `gte`, `after`, `same`, …), `date_equals` and `in_array`, as strings or arrays, in `Rule::date()` / `Rule::numeric()` / `Rule::string()` / `Rule::array()` objects and inside `Rule::when()`. Other rule objects see the whole request: a `DataAwareRule` receives the whole payload, with each input value under `fields.{name}`, and rule objects and closures receive the full key (`fields.{name}`, `search.instructions.{index}.fields.{name}`) as their attribute.

**`handle()` receives `Lomkit\Rest\Actions\ActionFields`**: each declared input is a property cast to its field type (`Date`/`DateTime` → `CarbonImmutable`, `Integer` → `int`, `Boolean` → `bool`, `Enum` → the enum case), with `default()` values filled in; an input not sent and without default reads `null`. `has('name')` (sent, `null` included, or defaulted) and `filled('name')` (`has()` and not `null`, also `isset($fields->name)`) tell them apart; `only('a', 'b')` and `toArray()` return the inputs `has()` reports, in `fields()` order; `user()` is the user who sent the request (also in the worker) and `target()` the `ActionTarget`. Typed readers return the cast value or `null`: `string()`, `integer()` (also from a string that is exactly an integer: `"3"`, not `"3.5"`), `float()` (also from an `int` or a numeric string, so a `Number` sent as `"19.99"` reads `19.99` while `$fields->price` stays the string), `boolean()`, `date()` (`?CarbonImmutable`), `enum('status', Status::class)` (`?Status`) and `array()`, as in `$fields->date('starts_on')`; the others convert nothing, and a value of another type (a case of another enum included) throws `InvalidFieldException`. With `required: true` (`$fields->date('starts_on', required: true)`, `$fields->enum('status', Status::class, required: true)`) a reader returns the non-null type for PHPStan and throws `InvalidFieldException` on a `null` value, so give the input the `required` rule. A name that `fields()` does not declare throws `InvalidFieldException`. PHPStan reads the inputs as properties through the package's `extension.neon` (included by `phpstan/extension-installer`, or add `vendor/lomkit/laravel-rest-api/extension.neon` to the `includes` of `phpstan.neon`). The object is read only and serializes (values, target, a reference to the user). An entry sent without `value` counts as absent.

**`$request->payload()` returns the parsed `Lomkit\Rest\Actions\OperationNode`** once the request passed validation, in the resource's `operating()` event for example (through `$this->request()`). The node has `action`, `fields` (the input values) and `target`: the parsed search of the `Search` target (a `SearchNode`), the keys of the `Resources` target (a `KeyList`), or `null` for the `None` target. `$request->payload()->keys()` returns the keys of the `Resources` target. The action's `fields()` runs once per request.

**Response**: `{"data": {"impacted": 150, "result": null}}`. `impacted` is the number of rows given to `handle()`, or put into jobs for a queued action, never the search `limit`. `result` is what `respond(ActionFields $fields, int $impacted): ?ActionResponse` returns, run once after the last chunk (or after the jobs or the batch are sent): `ActionResponse::message($text)` → `{"type": "message", "message": ...}`, `danger($text)` → `{"type": "danger", "message": ...}`, `download($url, $name)` → `{"type": "download", "url": ..., "name": ...}`, `redirect($url)` → `{"type": "redirect", "url": ...}`, `created($models)` → `{"type": "created", "keys": [...]}`, `data([...])` → `{"type": "data", "data": {...}}`; `->withData([...])` on any type adds `"data": {...}` (an array with string keys, `{}` when empty; a list throws `InvalidActionException`); status 200.

**Chunks.** Rows reach `handle()` (or the jobs) in chunks of `$chunkCount`. A search without `sorts` and `limit` is read with `chunkById()` (ascending key), so an action that changes a filtered column still reaches every row; with `sorts` or `limit` the keys are read first in the search order and each chunk of keys is loaded through the same search; the `Resources` target loads `resources` in request order. Every target is capped by `$maxResources` (a count first, or at most `$maxResources` + 1 keys; `422` under `search`). Each chunk runs in a transaction on the resource model's connection, a queued job around `handle()` in the worker (`ActionTransaction::Chunk`); `->atomic()` (`ActionTransaction::Whole`) runs all chunks in one (a queued action with it throws `InvalidActionException`); `->transactionPerRow()` (`ActionTransaction::Row`) gives each row its own transaction, in the request and in the worker, whatever `$chunkCount`: the rows reach `handleRow(ActionFields $fields, Model $row): void` inside it instead of `handle()`, after `beforeRow(ActionFields $fields, Model $row): void` outside any transaction; a throw rolls back its row and stops the run (or the job), the rows before it stay written. `Row` without `handleRow()`, with `handle()` or on the `None` target, and `handleRow()` or `beforeRow()` without `Row`, throw `InvalidActionException`. `->withoutTransaction()` (`ActionTransaction::None`) opens none, so rows written before a throw stay written.

**Model type.** `Action` declares `@template TModel of Model = Model`: `handle()` receives a `Collection<array-key, TModel>`, and `beforeRow()` and `handleRow()` a `TModel`. An action that reads its own model declares it with `/** @extends Action<Invoice> */` above the class and narrows the PHPDoc of its parameters (`@param Collection<array-key, Invoice> $models`, `@param Invoice $row`). Without `@extends`, the model is `Model` and PHPStan reports nothing new.

**Abilities.** Before validation, `operate` resolves the action: an unknown action is a `404` for a user allowed `viewAny` on the resource and a `403` for the others. A known action checks, in this order, `viewAny` on the resource, the abilities the resource's `abilities()` returns for `Endpoint::Operate` (none by default), then those `Action::abilities(): array` returns (`['viewAny']` by default, for every action, whatever its target). Both lists add to `viewAny`: an action returning `['export']` checks `viewAny`, then `export`. An action returning `[]` runs with none of these checks (no `viewAny`, no `Endpoint::Operate` abilities, and its search does not check `viewAny` on the resource): use it for an action any user may run, guests included. Includes, aggregates and filters on relations in the action's `search` still need `viewAny` on the related resource, as in a search.

**Routes and middleware.** `Rest::resource()` reads `actions()` when it registers the routes (at boot or during `route:cache`, without a user) and gives each action `POST /{resource}/actions/{uriKey}`, named `{name}.operate.{uriKey}`; `POST /{resource}/actions/{action}` comes last and answers unknown keys (`403` without `viewAny`, else `404`), also for an action that `actions()` returned only after the routes were registered. Keep `actions()` the same for every user and free of queries; run `route:cache` again after adding an action. `Rest::resource()` builds the resource through the container and reads `actions()` and `metrics()`: a class entry is not built then, while an instance entry is created by `actions()` or `metrics()`, so its constructor runs at boot, in every Artisan command and on every request without `route:cache`. List an action or metric that injects services by its class; an instance created with `X::make()` gets only the arguments it receives, so inject nothing in it that needs a user, a tenant, the database or keys, and resolve that in `handle()`. `instructions()` is read when a search or `/details` first needs it, not when the routes register. `->middleware('throttle:exports')` and `->withoutMiddleware('auth:sanctum')` when declaring (or the `$middleware` and `$withoutMiddleware` properties) add to the package, resource and `middlewareFor('operate')` middleware and can remove any of them, group middleware included; name a removed middleware as declared, with its parameters. Two `throttle` middleware without a limiter name on one route count each request twice (they share the user's key): give the action a named limiter. Two actions with one `uriKey()` throw `InvalidResourceRouteException` when the routes register. The progress route of batches stays `GET /{resource}/actions/{action}/batches/{batch}`, without the action's middleware. `rest:check` reports an action route that removes the authentication middleware. In tests, put Laravel's `Illuminate\Foundation\Testing\WithCachedRoutes` on the base test case: the routes of the first test are compiled in memory and reused by the following tests, so `Rest::resource()` and the resources it builds no longer run between tests; a test that needs other routes extends a base without the trait. With the trait, a route registered after boot (in a test, or by a fixture provider) is matched by URL but `route('name')` and the name or action lookups can miss it, because Laravel does not refresh the lookups of compiled routes: register such routes in a test case without the trait.

**Row checks.** `authorizeEach(): ?string` (null by default) names a policy ability checked on every row of the `Search` or `Resources` target, through the resource's `authorizedTo()` (memo, `authorizationCache()`: one store read and one write per chunk). By default all chunks are read and checked before any `handle()`, job or batch, then read again to run on the checked rows only (a row added in between is not run; the checked rows count for `confirmation()` and for `$maxResources`: the checks stop with the `422` at the first chunk that passes it): a refused row is a `403` (status and message of the first refusal; `AuthorizationDenied` holds every refusal, at most 50, under `resources.{index}` or `search`). With `->skipUnauthorized()` (or `public bool $skipUnauthorized = true`) each chunk is filtered just before it is handed and `impacted` counts the allowed rows. The worker of a queued action does not check again. `skipUnauthorized()` without an ability, or an ability on the `None` target, throws `InvalidActionException` when the actions are read. `rest:check` reports an action on the `Search` or `Resources` target without an ability (return `'view'` for an action that only reads).

**Confirmation.** `confirmation(ActionFields $fields, int $rows): ?Confirmation` (`Lomkit\Rest\Confirmation\Confirmation`, `null` by default) makes the endpoint check that the user confirmed the run. `$rows` is the number of rows the action would run on: the rows the search matches in the perimeter, capped by `$maxResources`, the keys of the `Resources` target, `0` for the `None` target, counted before `skipUnauthorized()` filters (`impacted` can end lower). Return `null` to run at once (below a threshold, for example), or `Confirmation::make('Close 37 tickets?')->data(['rows' => 37])` (string keys, `{}` when empty; a list throws `InvalidConfirmationException`), `->expiresIn(600)` (seconds, 300 by default). The request then answers `428` after validation (`422`) and the entry and row checks (`403`), and runs nothing: no `operating()`, no `handle()`, no job, no batch, no event:

```json
{"message": "Close 37 tickets?", "confirmation": {"token": "1796119500.9c2f…", "expires_at": "2026-12-01T10:05:00Z", "data": {"rows": 37}}}
```

The client sends the same body again with `"confirmation": "<token>"` (a string; another type is a `422`) and the action runs. The token is signed with `app.key` (an empty key throws `InvalidConfigException` once a confirmation is due) and holds no state: it is valid for the same user and guard, resource, action, `search`, `resources` and `fields` (key order and unknown first-level keys do not count) and number of rows, until it expires, and can be used again until then. Any other token, or a count that changed, answers a new `428` with a fresh token. Precognition stops before the confirmation. `confirm()` and `destructive()` stay hints for clients. The writes of a resource ask the same way, see [Confirmed writes](#confirmed-writes).

**Queuing**: implement `Illuminate\Contracts\Queue\ShouldQueue` to dispatch one job per chunk of `$chunkCount` models, at most `rest.limits.sizes.jobs` jobs per run (default `100`, at least `1`): with more rows, each job takes the rows divided by that limit, rounded up (250 rows, `$chunkCount` 2: 84 jobs of 3 rows). Combine with `Lomkit\Rest\Contracts\BatchableAction` and use `withBatch(ActionFields $fields, PendingBatch $batch): void` to register `then`/`catch`/`finally` callbacks. Route the jobs with Laravel's queue attributes on the action (`#[Queue('exports')]`, `#[Connection('redis')]`, `#[Tries(3)]`, `#[Timeout]`, `#[Backoff]`, `#[Delay]`, `#[MaxExceptions]`, `#[FailOnTimeout]`) or `Queue::route(ExportOrders::class, 'exports')`; an action has no `$queue`/`$connection` properties and no `dispatch()`. The job (`Lomkit\Rest\Actions\QueuedAction`) holds the resource and action classes, the action key, the input values as sent, the row keys and a reference to the user; the worker rebuilds the context for that user (`$this->request()->user()`, policies and `perimeterQuery()` see them; `auth()->user()` does not), casts the input values again, and reloads the rows by key through `perimeterQuery()` (not for an engine text search) with the global scopes and `search.trashed`, without the search's includes. Rows gone or out of the perimeter are skipped; a missing user or a removed action fails the job with `QueuedActionException`. The worker reads the database connections current when the job runs: with several tenants, initialise the tenant in the worker before the job (stancl/tenancy's `QueueTenancyBootstrapper` does it from the payload), or the job fails on the central connection (database per tenant) or loads its rows by key across tenants (single database). `release()`, `attempts()` and `batch()` work in `handle()`. A `BatchableAction` answers `"batch": "<id>"`; its jobs skip once the batch is cancelled (`SkipIfBatchCancelled`). `Rest::resource(...)->withBatchProgress()` adds `GET /{resource}/actions/{action}/batches/{batch}` (`{name}.batch`): the progress (`id`, `total_jobs`, `pending_jobs`, `failed_jobs`, `progress`, `finished`, `cancelled`) for the user who started the batch, `404` for anyone else and for a guest's batch.

## Recipe: exporting rows

The package has no export endpoint: a queued, batched action covers it. The client sends the columns it wants and the search of its list, each job writes one chunk of rows to a CSV part, and the batch joins the parts into one file. A small export can stream in the request instead, with `lazy()` (see "Searching outside HTTP").

```php
<?php

namespace App\Rest\Actions;

use App\Models\Ticket;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Lomkit\Rest\Actions\Action;
use Lomkit\Rest\Actions\ActionFields;
use Lomkit\Rest\Actions\ActionResponse;
use Lomkit\Rest\Contracts\BatchableAction;
use Lomkit\Rest\Fields\Json;

class ExportTickets extends Action implements BatchableAction, ShouldQueue
{
    public const array COLUMNS = ['id', 'title', 'status'];

    public int $chunkCount = 500;

    public ?int $maxResources = 50000;

    private string $export = '';

    #[\Override]
    public function fields(): array
    {
        return [Json::make('columns')->rules(['required', 'list', Rule::in(self::COLUMNS)])];
    }

    #[\Override]
    public function withBatch(ActionFields $fields, PendingBatch $batch): void
    {
        $export = $this->export = (string) Str::uuid();
        $columns = $fields->columns;

        $batch->withOption('export', $export)->then(static function () use ($export, $columns): void {
            $disk = Storage::disk('exports');
            $csv = fopen('php://temp', 'w+');
            fputcsv($csv, $columns, escape: '');
            $parts = $disk->files($export);
            sort($parts, SORT_NATURAL);

            foreach ($parts as $part) {
                stream_copy_to_stream($disk->readStream($part), $csv);
            }

            rewind($csv);
            $disk->writeStream("{$export}.csv", $csv);
            $disk->deleteDirectory($export);
        });
    }

    /** @param Collection<int, Ticket> $models */
    #[\Override]
    public function handle(ActionFields $fields, Collection $models): void
    {
        $csv = fopen('php://temp', 'w+');

        foreach ($models as $ticket) {
            fputcsv($csv, $ticket->only($fields->columns), escape: '');
        }

        rewind($csv);
        Storage::disk('exports')->writeStream($this->batch()?->options['export'].'/'.$models->first()?->getKey().'.csv', $csv);
    }

    #[\Override]
    public function respond(ActionFields $fields, int $impacted): ActionResponse
    {
        if ($impacted === 0) {
            return ActionResponse::message('No rows to export.');
        }

        return ActionResponse::download(Storage::disk('exports')->temporaryUrl("{$this->export}.csv", now()->addDay()), 'tickets.csv');
    }
}
```

Declare it in the resource's `actions()` (`ExportTickets::class`) and add the progress route: `Rest::resource('tickets', TicketsController::class)->withBatchProgress()`.

```
POST /api/tickets/actions/export-tickets
{
  "fields": [{"name": "columns", "value": ["title", "id"]}],
  "search": {"filters": [{"field": "status", "value": "open"}]}
}
```

```json
{"data": {"impacted": 5, "batch": "9f0c4d2e-5a1b-4c3d-8e7f-0a1b2c3d4e5f", "result": {"type": "download", "url": "https://files.example.com/3e1f6a2b-7c4d-4e5f-9a0b-1c2d3e4f5a6b.csv?expires=1796205600&signature=…", "name": "tickets.csv"}}}
```

```csv
title,id
"Printer jam, floor 2",8
"Password reset",9
"Monitor flicker",12
"Badge reader",13
"Desk phone",14
```

- **Rows.** `handle()` receives each chunk of the rows that the search matches inside the resource's `perimeterQuery()`: the worker loads them again by key, for the user who sent the request. A chunk holds `$chunkCount` rows, or more when the rows need more than `rest.limits.sizes.jobs` jobs (`100`). `$maxResources` caps the rows of one export (more is a `422`).
- **Columns.** `columns` is a `Json` field: `list` and `Rule::in()` accept only a list of the allowed names, anything else is a `422` under `fields.columns`. `only()` returns the values in the order the client gave.
- **Parts.** The jobs of a batch can run at the same time, so each job writes its own part, named after the first key of its chunk, and the batch's `then()` callback joins the parts in that order under a header row, once every job succeeded. Without `sorts`, chunks follow the key, so the file lists the rows by key.
- **Download.** `respond()` runs once the jobs are sent, before they run: the URL works once the batch is finished, which the client reads at `GET /api/tickets/actions/export-tickets/batches/{batch}`. A search that matches no row sends no job and writes no file, so the action answers a message.
- **Disk.** `exports` is a disk of `config/filesystems.php` that every worker reaches and that builds temporary URLs (`s3`, or `local` with `'serve' => true`).
- **Labels.** To name the columns from the resource's field labels, build the header in `withBatch()` with `$this->resource->definition()->fields()->get($column)->getLabel() ?? $column` for each column.
- **XLSX.** Keep the CSV parts and write the joined file in `then()` with any spreadsheet writer library; the rest stays the same.

## Metrics

A metric computes one result over the rows of a search: a count, a total, a breakdown. Declare it in `metrics()` on the resource, by its class (`TicketBacklog::class`) or as an instance (`TicketBacklog::make()->cacheFor(600)`), with no request parameter (read it with `$this->request()`); each metric gets `POST /{resource}/metrics/{uriKey}`.

Generate one with `php artisan rest:metric OrdersByStatus --type=partition --group-by=status` (see "Artisan commands").

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Metric;
use Lomkit\Rest\Metrics\MetricResult;

class TicketBacklog extends Metric
{
    public function type(): string
    {
        return 'gauge';                          // lowercase letters, digits and dashes
    }

    public function calculate(Builder $query): MetricResult
    {
        return new Gauge($query->where('status', 'open')->count(), 500);
    }
}
```

- `calculate(Builder $query)` receives an Eloquent query on the model: the perimeter of the resource, then the `search` of the request (text, trashed, filters, scopes, instructions), without order, selected columns or limit. Group, sum or count on it. It takes no request: read it with `$this->request()`.
- The result implements `Lomkit\Rest\Metrics\MetricResult` (`jsonSerialize(): array`). The response is `{"data": {"type": <type()>, ...<the result>}}`; a result with its own `type` key throws `InvalidMetricException`.
- Request: `{}` or `{"search": {...}}`. `search` accepts `text`, `trashed`, `filters`, `scopes` and `instructions`; `sorts`, `selects`, `includes`, `aggregates`, `gates`, `limit` and `page` are a `422` ("The search.limit field is prohibited."). `search.text` works with `Contains` and `FullText`; on a resource searched on an engine it is a `422`.
- The search runs the resource's `searching()` event first, as a search does. A metric that must skip it declares `public bool $withoutSearching = true;` in its class, or `TicketBacklog::make()->withoutSearching()` in `metrics()`. The perimeter, `viewAny` and the validation still apply.
- Abilities: `viewAny`, then the resource's `abilities(Endpoint::Metric)`, then the metric's `abilities()` (`['viewAny']` by default). `[]` runs without these checks, for example for guests with `->withoutMiddleware('auth')`. Relation filters still need `viewAny` on the related resource.
- Routes: named `{name}.metric.{uriKey}`; `POST /{resource}/metrics/{metric}` comes last and answers unknown keys (`403` without `viewAny`, else `404`). `->middleware('throttle:reports')` and `->withoutMiddleware('auth:sanctum')` (or the `$middleware` and `$withoutMiddleware` properties) work as for actions. `Rest::resource()` reads `metrics()` when it registers the routes: keep it the same for every user and free of queries; two metrics with one `uriKey()` throw. A metric listed by its class follows the rules of an action listed by its class: its key and middleware come from the defaults of `$uriKey` (else `$name`), `$middleware` and `$withoutMiddleware` (overriding `name()` or `uriKey()` throws `InvalidMetricException` when the routes register: set `$uriKey` for a key apart from the name), the container builds it for a request with its key, `/details`, the OpenAPI document or `rest:check`, a built metric whose key or middleware differ throws, and its other declaration errors throw when it is first built.
- Details: `with=metrics` lists `{"name", "uriKey", "type", "ranges"}` for each metric, `metrics.meta` adds `meta` and `metrics.authorized` adds `authorized`. `$resource->definition()->metrics()` and `metric($key)` read them.
- OpenAPI: `schema()` returns the Scramble type of the result (`?Type`, `null` by default: the document gives the `type` alone). The built-in types return `Lomkit\Rest\Metrics\ResultSchemas::value()`, `trend()`, `partition()`, `table()` or `progress()`; `trend($this->groupLimit())` and `partition($this->groupLimit())` give `splits` and `parts` their `maxItems`; a metric that changes the result of a built-in type overrides `schema()` too. Keep the return type `?Type`: a narrower one stops the class from loading without Scramble.

### Value, Partition and Progress

Three built-in types compute the usual results in one query. Extend one and call its helpers in `calculate()`; each helper returns the result to return.

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Value;
use Lomkit\Rest\Metrics\ValueResult;

class TotalRevenue extends Value
{
    public function calculate(Builder $query): ValueResult
    {
        return $this->sum($query, 'price', 'placed_at');   // column, date column
    }

    public function ranges(): array
    {
        return [30 => '30 days', 90 => '90 days'];          // days; the first one is the default
    }
}
```

- `Value` (type `value`): `count($query, $dateColumn = 'created_at')`, `sum($query, $column, $dateColumn = 'created_at')`, `average()`, `min()`, `max()` and `median()` with the parameters of `sum()`, `percentile($query, $column, $percentile, $dateColumn = 'created_at')`. With ranges, `{"value": <the last N days>, "previous": <the N days before>}`; without, `{"value": <every row>, "previous": null}` and the date column is not read. A count without ranges is the number of rows of the search.
- `Partition` (type `partition`): `count($query, $groupBy, $dateColumn = null)`, `sum($query, $column, $groupBy, $dateColumn = null)`, `average()`, `min()`, `max()` and `median()` with the parameters of `sum()`, `percentile($query, $column, $percentile, $groupBy, $dateColumn = null)`. The group column is a `Text`, `Enum`, `Integer` or `Boolean` field. Each part is `{"key", "label", "value"}`: the key is the stored value (the enum value, an integer, a boolean), the label the enum case name or the key as text, the rows without a value form the part `{"key": null, "label": null, ...}`. Parts are sorted by value, largest first, then by key. Without `dateColumn`, a partition reads every row of the search and its parts have no `previous`.
- Previous period: with `dateColumn` (named) and `ranges()`, a partition reads the last N days, as `Value` does, and adds `previous` to each part and to `other`: the same aggregate for the same key over the N days before, in the same query. A key without rows in one of the two periods gets `null` there; parts stay sorted by `value`. Without ranges, it reads every row, `previous` is `null` and the date column is not read. `$this->sum($query, 'amount', 'currency', dateColumn: 'paid_at')` with `{"range": 30}` -> `{"data": {"type": "partition", "parts": [{"key": "EUR", "label": "EUR", "value": 18240.5, "previous": 16002.0}, {"key": "USD", "label": "USD", "value": 9100.0, "previous": 9875.25}], "other": null}}`. A median or a percentile compares the same way, with grouped queries per period: `$this->median($query, 'amount', 'currency', dateColumn: 'paid_at')`.
- Limit: `public ?int $limit = 5;` in the class, or `OrdersByStatus::make()->limit(5)` in `metrics()`, keeps the 5 largest parts and folds the others into `other`: `{"label": "Other", "value": <their count, sum, min, max, average, median or percentile>}`. `other` is null when nothing is folded. Without `limit()`, `rest.limits.sizes.groups` applies (100 by default, at least 1); `limit()` raises or lowers it for one metric. The query sorts the groups and reads one more than the limit; when it folds, a second query computes `other` over the rows outside the kept keys.
- Labels: `return $this->count($query, 'status')->labels(['paid' => 'Payée'], other: 'Autre');`.

```php
class OrdersByStatus extends Partition
{
    public function calculate(Builder $query): PartitionResult
    {
        return $this->count($query, 'status');
    }
}
```

`{}` -> `{"data": {"type": "partition", "parts": [{"key": "paid", "label": "Paid", "value": 5}, {"key": "pending", "label": "Pending", "value": 1}, {"key": null, "label": null, "value": 1}], "other": null}}`

- `Progress` (type `progress`): `count($query, $target, $dateColumn = 'created_at')`, `sum($query, $column, $target, $dateColumn = 'created_at')`, `average()`, `min()` and `max()` with the parameters of `sum()`. `{"value": <the last N days, or every row without ranges>, "target": <$target>}`: `$this->sum($query, 'price', target: 100000)` -> `{"data": {"type": "progress", "value": 52000.0, "target": 100000.0}}`. The target can come from the request: `target: $this->request()->user()->monthly_goal`.
- Ranges: `ranges()` maps a number of days to a label. The request sends `{"range": 90}` for another range; an undeclared key, or `range` for a metric without ranges, is a `422`. In a custom metric, `$this->range()` gives the selected `MetricRange` (`value`, `label`) or null. `ranges()` keys are integers greater than 0, or the metric throws when it is built.
- Numbers: a count is an integer; a sum, min or max is an integer for an `Integer` field and a float for another `Number` field; an average, a median or a percentile is a float. Over no row: count and sum `0`, average, min, max, median and percentile `null`. Floats keep their fraction in the response (`52.0`).
- Median and percentile: `$this->median($query, 'resolution_minutes', 'closed_at')`; `$this->percentile($query, 'resolution_minutes', 0.9, 'closed_at')` gives the value under which 90% of the values fall, interpolated between the two nearest rows as PostgreSQL `percentile_cont()`. The percentile is a number from 0 to 1, or `InvalidMetricException` when the metric runs. Rows without a value are left out, as for an average. The database sorts the rows of each group: index the column of a large table.
- Fields: the helpers read fields that the resource declares. A sum, average, min, max, median or percentile needs a `Number` field (`Integer` included), the range a `Date` or `DateTime` field; a partition groups by a `Text`, `Enum`, `Integer` or `Boolean` field; any other field throws `InvalidMetricException` when the metric runs.
- Response: `POST /api/orders/metrics/total-revenue` with `{}` -> `{"data": {"type": "value", "value": 52.0, "previous": 37.25}}`.

### Trend

A `Trend` gives one value per day, week or month over the range of the request.

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Trend;
use Lomkit\Rest\Metrics\TrendResult;

class RevenuePerMonth extends Trend
{
    public function calculate(Builder $query): TrendResult
    {
        return $this->sumByMonths($query, 'price', 'placed_at');   // column, date column
    }

    public function ranges(): array
    {
        return [3 => '3 months', 6 => '6 months', 12 => '12 months'];   // months, this one included
    }
}
```

`{"range": 6}` -> `{"data": {"type": "trend", "series": [{"label": "2026-06", "value": 0.0}, ..., {"label": "2026-11", "value": 19.5}]}}`

- Helpers: `countByDays($query, $dateColumn = 'created_at', $splitBy = null)`, `countByWeeks()`, `countByMonths()`, and `sumBy...`, `averageBy...`, `minBy...`, `maxBy...`, `medianBy...` with `($query, $column, $dateColumn = 'created_at', $splitBy = null)`, `percentileBy...` with `($query, $column, $percentile, $dateColumn = 'created_at', $splitBy = null)`.
- Ranges: a Trend declares `ranges()`, or it throws when it is built. A key counts periods, the current one included: `6` on a monthly trend is this month and the 5 before. The series starts at the start of the first period and ends now.
- Labels: a day `2026-11-07`, a week the date of its first day (`2026-11-02` for a week from Monday), a month `2026-11`. Every period of the range is in the series, oldest first; a period without rows is `0` for a count or a sum, `null` for an average, a min, a max, a median or a percentile.
- Weeks start on Monday. `public int $weekStartsOn = Carbon::SUNDAY;` in the class, or `RevenuePerWeek::make()->weekStartsOn(Carbon::SUNDAY)` in `metrics()`, starts them on another day (`0` Sunday to `6` Saturday, or the metric throws when it is built).
- Time zone: `{"timezone": "Europe/Paris"}` counts the days, weeks and months in that zone, changes of offset included; without `timezone`, `config('app.timezone')`, the zone in which Laravel stores the dates. An unknown zone or an offset such as `+01:00` is a `422`. A `Date` field is a calendar date: only the range follows the zone. Every metric accepts `timezone`; a custom metric reads it with `$this->timezone()`, and `$this->periods()` uses it.
- Split: `$this->countByMonths($query, 'placed_at', splitBy: 'status')` adds `splits`, one series per value of the column, and `other`: `{"series": [<every row>], "splits": [{"key": "paid", "label": "Paid", "series": [...]}, ..., {"key": null, "label": null, "series": [...]}], "other": null}`. Keys and labels as a partition, sorted by key, the rows without a value last.
- Limit: `public ?int $limit = 5;` in the class, or `OrdersPerMonth::make()->limit(5)` in `metrics()`, keeps the 5 splits with the largest total over the range, chosen as the parts of a partition, and folds the others into `other`: `{"label": "Other", "series": [...]}`. `other` is null when nothing is folded. Without `limit()`, `rest.limits.sizes.groups` applies (100 by default). One query ranks the splits and reads one more than the limit, one reads the series of the kept splits, and one the series of `other` when it folds. `->labels(['paid' => 'Payée'], other: 'Autre')` renames the splits and `other`.
- Fields: the date column is a `Date` or `DateTime` field, the column of a sum, average, min, max, median or percentile a `Number` field, the split column a `Text`, `Enum`, `Integer` or `Boolean` field; any other field throws `InvalidMetricException` when the metric runs.
- Databases: SQLite, MySQL, MariaDB and PostgreSQL.
- Periods in a custom metric: `$this->periods($query, 'placed_at', PeriodUnit::Day, 7)` gives the periods of the range (the count defaults to the range of the request; weeks follow `weekStartsOn`):

  ```php
  $periods = $this->periods($query, 'placed_at', PeriodUnit::Day, 7);
  $channels = $periods->group($query)
      ->selectRaw('count(distinct orders.channel) as channels')
      ->pluck('channels', 'period');

  return new TrendResult($periods->series($channels->all(), 0));
  ```

  `group()` selects `period` and groups by it inside the range; `series()` gives one point per period, the second argument for a period without rows; `labels()` lists the periods and `label()` is the SQL expression of a row's period.

### Table

A `Table` gives the top rows of a grouped aggregate: one row per value of a column, one column per count, sum, average, min, max, median or percentile, ranked by one of them.

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Table;
use Lomkit\Rest\Metrics\TableColumn;
use Lomkit\Rest\Metrics\TableResult;

class TopCustomers extends Table
{
    public int $limit = 5;                                  // rows; 10 by default, 100 at most

    public function calculate(Builder $query): TableResult
    {
        return $this->rows($query, 'customer', [
            'orders' => TableColumn::count(),
            'revenue' => TableColumn::sum('price'),
            'basket' => TableColumn::average('price')->label('Average basket'),
        ], orderBy: 'revenue', dateColumn: 'placed_at');
    }

    public function ranges(): array
    {
        return [30 => '30 days', 365 => '365 days'];        // days, as a Value
    }
}
```

`{}` -> `{"data": {"type": "table", "columns": [{"name": "orders", "label": "Orders", "aggregate": "count"}, {"name": "revenue", "label": "Revenue", "aggregate": "sum"}, {"name": "basket", "label": "Average basket", "aggregate": "average"}], "rows": [{"key": "acme", "label": "acme", "values": {"orders": 2, "revenue": 150.0, "basket": 75.0}}, ...]}}`

- Helper: `rows($query, $groupBy, $columns, $orderBy = null, $direction = 'desc', $dateColumn = 'created_at')`. `$columns` maps a name (letters, digits and underscores, starting with a lowercase letter) to `TableColumn::count()`, `sum($field)`, `average($field)`, `min($field)`, `max($field)`, `median($field)` or `percentile($field, $percentile)`; `->label('...')` names the column, else the name in words ("Revenue"). A percentile column adds its percentile to its entry in `columns`: `{"name": "p90", "label": "P90", "aggregate": "percentile", "percentile": 0.9}`.
- Order: by `$orderBy`, the first column by default, largest first; `'asc'` for the smallest first. Rows without a value for that column come last; ties are ordered by key, the rows without a key last.
- Limit: `public int $limit = 5;` in the class, or `TopCustomers::make()->limit(5)` in `metrics()`. From 1 to 100, else the metric throws when it is built; 10 by default. The rows after the limit are not returned.
- Rows: `{"key", "label", "values"}`; keys and labels as a partition (the enum value and its case name; the rows without a value form the row `{"key": null, "label": null, ...}`). Numbers as a `Value`: a count is an integer, an average a float.
- Labels: `->labels(['paid' => 'Payée'])` renames rows. For labels stored elsewhere, read them for the keys of the rows:

  ```php
  $table = $this->rows($query, 'customer_id', ['revenue' => TableColumn::sum('price')]);

  return $table->labels(Customer::query()
      ->whereKey($table->keys())
      ->pluck('name', 'id')
      ->all());
  ```

- Ranges: as a `Value`, a key counts days and the table covers the last N days; without `ranges()`, every row.
- Fields: the group column is a `Text`, `Enum`, `Integer` or `Boolean` field, the column of a sum, average, min, max, median or percentile a `Number` field, the date column a `Date` or `DateTime` field; any other field throws `InvalidMetricException` when the metric runs. Index the group column of a large table: the database groups every row of the search before it keeps the top rows.

### Cache

A metric can keep its result between requests:

```php
public function metrics(): array
{
    return [
        TotalRevenue::make()->cacheFor(600),                          // seconds, a DateInterval or now()->addMinutes(10)
        OrdersByStatus::make()->cacheFor(600)->cacheScope('global'),  // one result per perimeter
    ];
}
```

- `->cacheFor()`, or `public ?int $cacheFor = 600;` in the class, keeps the result for that long; without it nothing is kept and no cache store is called. Less than 1 second throws `InvalidMetricException` when the metric is built.
- Each user gets their own result. `->cacheScope('global')`, or `public CacheScope $cacheScope = CacheScope::Global;` (`Lomkit\Rest\Metrics\CacheScope`), shares one result between the users and guests whose `perimeterQuery()` compiles to the same SQL and bindings, on the resource and on each resource that the `search` reaches through a relation filter or group: the users of one team share it, another team gets its own. Only that SQL is keyed: a perimeter that also depends on something else, such as a global scope of the model or one that it removes for some users, adds that to `authorizationCacheContext()`. With several tenants, put the tenant in it: per-tenant databases compile the same perimeter SQL and a tenant global scope is not keyed, so the tenants would share one global result. Another scope than `'user'` or `'global'` throws `InvalidMetricException`.
- The key holds the user (guard, user class and key, or guest; with `'global'`, the SQL and bindings of `perimeterQuery()` instead, on the resource and on each resource that the `search` reaches; in both scopes, the SQL and bindings of each of these perimeters that an extension restricts, so a restriction that reads a tenant or a flag never shares a result, and the key does not change without one), the resource, the metric class and `uriKey()`, the public properties of the metric that hold a number, a string, a boolean, `null` or an enum (`->limit()`, `->weekStartsOn()`, the scope, your own settings), the `range` and `timezone` of the request (the first range and `config('app.timezone')` when it sends none), its `search` (the keys of an object in any order), the values of `authorizationCacheContext()` and the items of `ContributesCacheContext` extensions on the resource and on each resource that the `search` reaches, and the stamps of the decision cache. A metric that reads anything else, such as a header, adds it to `authorizationCacheContext()`.
- The result goes to the store of `authorizations.cache.store` as the JSON text of `data`: any store works, `cache.serializable_classes = false` included.
- A kept result still runs validation, the abilities, the middleware and `searching()`; it skips every query of the metric. A metric with ranges counts them back from the instant of the first request until the result expires.
- `Rest::forgetAuthorizationsFor($user)` drops the results of that user (the global ones stay), `Rest::forgetAuthorizations()` drops every result, and `authorizations.cache.enabled = false` keeps none. After a deploy that changes what a metric computes, call `Rest::forgetAuthorizations()`.

## Instructions (custom search refinements)

Generate:

```bash
php artisan rest:instruction OddEvenIdInstruction   # → app/Rest/Instructions/
```

```php
class OddEvenIdInstruction extends \Lomkit\Rest\Instructions\Instruction
{
    public ?string $name = 'Odd even id';

    public function handle(\Lomkit\Rest\Instructions\InstructionFields $fields, \Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereRaw('MOD(id, 2) = ?', [$fields->type === 'odd' ? 1 : 0]);
    }

    public function fields(): array
    {
        return [\Lomkit\Rest\Fields\Text::make('type')->rules('required', 'in:odd,even')];
    }
}
```

`Instruction` has the same template: with `/** @extends Instruction<Invoice> */` above the class, `handle()` documents `@param Builder<Invoice> $query`. Without `@extends`, the query is a `Builder<Model>`.

To also run next to a text of a `ScoutEngine` resource, implement `Lomkit\Rest\Instructions\AppliesToEngine`; an instruction without it is a `422` there. An `AppliesToEngine` instruction that keeps the base `handle()` only applies to engine text searches and is a `422` in SQL searches (a search or an action without text, or with a blank text, that does not send `"source": "engine"`, includes, `Contains`/`FullText` resources):

```php
class PricedUpTo extends \Lomkit\Rest\Instructions\Instruction implements \Lomkit\Rest\Instructions\AppliesToEngine
{
    public function handle(\Lomkit\Rest\Instructions\InstructionFields $fields, \Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where('price', '<=', $fields->max);
    }

    public function handleEngine(\Lomkit\Rest\Instructions\InstructionFields $fields, \Lomkit\Rest\Text\Engine\EngineQuery $query): void
    {
        $query->where('price', '<=', $fields->max);
    }

    public function fields(): array
    {
        return [\Lomkit\Rest\Fields\Number::make('max')->rules('required')];
    }
}
```

`handleEngine()` can group its conditions with `$query->whereAny(fn (\Lomkit\Rest\Text\Engine\EngineConditionGroup $group) => $group->where('status', '=', 'open')->whereIn('assignee_id', $ids))`. The group is one condition, AND-ed with the perimeter, the `RestrictsEngineQueries` restrictions, the other instruction conditions, the string lists and the client filters, so an instruction never widens past them, whatever value the client sends it; an empty group matches nothing. A true member makes the whole group true: an empty `whereNotIn()` inside `whereAny()` (an empty list from the client) removes the condition of the instruction. Check `$query->filtersWithGroups()` first: on Algolia and on a profile that an extension provides, `whereAny()` throws `InvalidEngineQueryException` naming the instruction, the resource and the engine.


Register in `Resource::instructions()`, by class: `return [OddEvenIdInstruction::class, PricedUpTo::make()->meta(['unit' => 'EUR'])];`. The container builds the listed classes the first time a request reads the instructions of the resource (a search that sends `instructions`, at its root or in an include, the search of an action or a metric, `/details`), so a constructor can inject services (a clock, a repository). Reading one instruction builds the whole list of the resource: keep constructors light and do the work in `handle()`. Each class is built once per resource definition, that is once per request; the OpenAPI document and `rest:check` build their own. Move the settings of an instruction into its properties (`public ?string $name = 'Odd even id';`) and list it by its class; keep the instance form for one built with arguments or reused with other settings, such as `PricedUpTo::make()->meta(['unit' => 'EUR'])`. A class entry can override `name()` or `uriKey()`. A name that is not a concrete `Instruction` subclass, `Instruction::class` itself, or a container binding that returns another class throws `InvalidInstructionException`, naming the resource, when the instructions are read. Clients invoke them via the `instructions` key inside `search`:

```json
"instructions": [{"name": "odd-even-id", "fields": [{"name": "type", "value": "odd"}]}]
```

To send one instruction twice, give one entry an `alias` (`{"name": "odd-even-id", "alias": "even_ids", ...}`): each entry of one `instructions` list needs its own key, see **Instruction `alias`** above.

`->meta([...])` (which merges) and `getMeta()` are also available on Instructions. They feed the details entry; `searchMeta(InstructionFields $fields): array` adds an object to the `meta` of the search page instead, under `meta.instructions.{alias or name}`, see "Response" in the `search` payload above.

Instruction `fields()` are typed and validated exactly like Action fields: full Laravel validation (including `required` on absent fields), with errors keyed by name under `search.instructions.{index}.fields.{name}` (custom translation lines go under `validation.custom.search.instructions.*.fields.{name}.{rule}`); a name repeated in `fields` is a `422` under `search.instructions.{index}.fields.{position}.name`. `handle()` and `handleEngine()` receive `Lomkit\Rest\Instructions\InstructionFields`: the reading API of `ActionFields` (properties, typed readers such as `$fields->enum('direction', Direction::class)`, `has()`, `filled()`, `only()`, `toArray()`), without `user()` and `target()`; both extend `Lomkit\Rest\Fields\FieldValues`.

An `afterQuery()` callback that an instruction or a scope of `scopes()` registers receives an `Illuminate\Database\Eloquent\Collection` for each batch of rows the package loads: the page, a batch of an export or of an action, the rows of an include. It never receives keys or counts, and it must not filter or reorder the rows, because totals and chunks are counted in SQL. A callback registered inside `perimeterQuery()` is not kept.

## Relationships

All relations must extend `Lomkit\Rest\Relations\Relation` (do **not** use `Illuminate\Database\Eloquent\Relations\*`) and target a **Resource class**, not a model. Supported types: `BelongsTo`, `HasOne`, `HasOneOfMany`, `HasOneThrough`, `MorphOne`, `MorphOneOfMany`, `HasMany`, `HasManyThrough`, `MorphMany`, `BelongsToMany`, `MorphToMany`, `MorphedByMany`, `MorphTo`. A `MorphTo` takes one resource or a list: `MorphTo::make('labelable', [BookResource::class, ShelfResource::class])`.

```php
public function relations(): array
{
    return [
        \Lomkit\Rest\Relations\BelongsTo::make('company', CompanyResource::class)
            ->requiredOnCreation()
            ->prohibitedOnUpdate(),

        \Lomkit\Rest\Relations\BelongsToMany::make('roles', RoleResource::class)->pivotFields([
            Integer::make('level')
                ->rules('min:1')
                ->creationRules('required'),
            Text::make('granted_by')->updatable(false),   // written on create and attach only
            Text::make('note')->writeOnly(),              // written, never returned
            DateTime::make('created_at')->readonly(),     // returned, never written
        ]),
    ];
}
```

Mutation constraints (chainable, may take a closure for conditional logic): `requiredOnCreation()`, `prohibitedOnCreation()`, `requiredOnUpdate()`, `prohibitedOnUpdate()`. The update constraints also apply to the `relations` of an `attach`, `detach`, `sync` or `toggle` entry. `onlyOperations()` and `withoutOperations()` limit the operations of a relation (see the `mutate` payload).

Many-to-many relations (`BelongsToMany`, `MorphToMany`, `MorphedByMany`) declare their pivot columns with typed `Field` objects in `pivotFields([...])` (`withPivotFields()` and `withPivotRules()` are gone; strings and duplicate names throw `InvalidFieldException`). Each pivot field is a column of the pivot table, written as sent (a `Json` pivot field encodes its value when the pivot class writes the column as it is, see `Json` above): a `virtual()` or `inputOnly()` pivot field or one with `fillUsing()` or `resolveUsing()` throws `InvalidFieldException`. `getPivotFields()` returns a `FieldSet` bound to the pivot class of the Eloquent relation (the `using()` class or `Pivot`), so an `Enum` pivot field reads the pivot casts. The pivot fields decide what `pivot` accepts on each operation (see the `mutate` payload) and what the `pivot` of an included row returns: the selectable pivot fields only, never `writeOnly()` or `selectable(false)` ones. Filters on `{relation}.pivot.{key}` accept the filterable pivot fields only (not `writeOnly()`, `filterable(false)`, or `selectable(false)` without `filterable()`), with the operators and values of their type. A custom relation with pivot fields implements `Lomkit\Rest\Contracts\PivotRelation` (the `HasPivotFields` trait does).

A many-to-many relation writes its pivot rows through a pivot persister: `Lomkit\Rest\Mutations\EloquentPivots` by default, which writes the pivot table with the Eloquent relation. `persistedBy(string $persister)` declares a class that implements `Lomkit\Rest\Contracts\PivotPersister` (another class throws `InvalidRelationException` when the relation is declared, and so does a container binding that returns something else); the container resolves it on each write, so a deadlock retry gets a new instance. The package decides what is allowed (validation, every policy and link ability, the link checks of `attach`, the transaction and its retries) and splits each operation into the three calls of the persister, each with a `Lomkit\Rest\Mutations\PivotWrite` that names at least one row, in this order: `detach()`, `attach()`, `updatePivot()`:

| Operation | `detach()` | `attach()` | `updatePivot()` |
| --- | --- | --- | --- |
| `create` | | the created row | |
| `update` | | the named rows not attached | the named rows attached, when `pivot` is sent |
| `attach` | | the named rows | |
| `detach` | the named rows | | |
| `sync` | the attached rows not named (none with `without_detaching`) | the named rows not attached | the named rows attached, when `pivot` is sent |
| `toggle` | the named rows attached | the named rows not attached | |

"Attached" means what the Eloquent relation selects, its pivot conditions included, through the related resource's `perimeterQuery()`, after the earlier entries of the request. `PivotWrite` holds `parent`, `relation` (the Eloquent relation method), `related` (the rows), `pivot` (the storage values of the writable pivot fields, `[]` on `detach`) and `entry` (the `MutationNode`); `user()` returns the user the package checked the policies for, `null` for a guest, as `ActionFields::user()` does; `pivots()` returns a fresh Eloquent relation, `keys()` the keys of the rows and `keyPath()` the error key of the entry (`mutate.0.relations.members.0.key`, the entry path on `create`). A call must be idempotent: a `detach` entry may name a row that is not attached. After `attach()` and `detach()` of a declared persister, the package reads the links through the Eloquent relation (one query per 1000 keys) and throws `Lomkit\Rest\Exceptions\PivotPersisterException` when a row is not linked after `attach()` or still linked after `detach()`; `updatePivot()` is not read back. A persister that keeps withdrawn rows declares the condition on the Eloquent relation (`->wherePivotNull('withdrawn_at')`): without it, a withdrawn row still counts as attached, `attach` refuses it as already attached and the `detach()` check throws. A `ValidationException` thrown by the persister answers a `422` with its keys (use `$write->keyPath()`) and an `AuthorizationException` a `403`; both roll back the request. A deadlock retry runs the persister again: send mails, HTTP calls and jobs after the commit, keep in-memory state replay-safe, open no transaction of your own and swallow no exception.

```php
BelongsToMany::make('members', MemberResource::class)
    ->pivotFields([Text::make('role')->nullable()])
    ->persistedBy(ProjectMemberships::class);

// Project::members(): $this->belongsToMany(Member::class)->withPivot('role')->wherePivotNull('withdrawn_at')
final class ProjectMemberships implements PivotPersister
{
    public function attach(PivotWrite $write): void
    {
        $pivots = $write->pivots();

        foreach ($write->keys() as $key) {
            $pivots
                ->newPivotStatement()
                ->updateOrInsert(
                    [$pivots->getForeignPivotKeyName() => $write->parent->getKey(), $pivots->getRelatedPivotKeyName() => $key],
                    [...$write->pivot, 'withdrawn_at' => null],
                );
        }
    }

    public function detach(PivotWrite $write): void
    {
        $write
            ->pivots()
            ->newPivotStatementForId($write->keys())
            ->update(['withdrawn_at' => now()]);
    }

    public function updatePivot(PivotWrite $write): void
    {
        $write
            ->pivots()
            ->newPivotStatementForId($write->keys())
            ->update($write->pivot);
    }
}
```

## Delete / restore / force

```
DELETE /api/users          body: {"resources": [5, 6]}      // destroy (soft if SoftDeletes is used)
POST   /api/users/restore  body: {"resources": [5, 6]}      // requires withSoftDeletes()
DELETE /api/users/force    body: {"resources": [5, 6]}      // requires withSoftDeletes()
```

All three return the affected records with the selectable fields of their resource: `{"data": [{...}], "meta": {}}`. They take no `search`: an empty array is accepted, and any other `search` (`null` and blank strings included) is a `422` under `search`, so their rows carry no `selects`, gates or aggregates. Each entry of `resources` is a key typed like the resource's `ID` field (an integer for integer keys; a string, UUID or ULID otherwise), so a list or an object in `resources` is a `422` under `resources.{index}`. `resources` must be a list (an object is a `422`, `The resources field must be a list.`) of at most `rest.limits.sizes.resources` keys (default `1000`), and a repeated key is a `422` on every copy (UUID and ULID keys compare without case). During validation, the keys are checked through the resource's `perimeterQuery()`, with the global scopes (trashed rows included on restore and force), with one query per 1,000 keys: a key that it does not return, a trashed key on destroy included, is a `422`, `The selected resources.0 is invalid.` That query also loads the models, with the keys typed by the `ID` field whatever the model's `$keyType`, so `perimeterQuery()` runs once and the models are read before any event of the endpoint. Then every row is checked (`delete`, `restore` or `forceDelete`, through the resource's `authorizedTo()`) before any row is written: a denied row is a `403` whose `AuthorizationDenied` holds every denied row (at most 50, under `resources.{index}`), with the message of the first one in the order of `resources`. The rows are written in one database transaction on the connection of the resource's model, in the order of `resources`: the hooks and `perform*()` of each row run inside it, `destroyingAll()` and `destroyedAll()` (and their twins) inside it, before the first row and after the last, and a failure on any row rolls the others back.

## Confirmed writes

A resource can make `mutate`, `destroy`, `restore` and `forceDestroy` check that the user confirmed the write, as an action does with `confirmation()`. One hook per write, each returning `?Lomkit\Rest\Confirmation\Confirmation`, `null` by default:

```php
use Illuminate\Database\Eloquent\Collection;
use Lomkit\Rest\Confirmation\Confirmation;
use Lomkit\Rest\Mutations\MutationNode;
use Lomkit\Rest\Mutations\PendingMutation;

public function mutateConfirmation(PendingMutation $mutation): ?Confirmation
{
    $closed = array_filter($mutation->entries, fn (MutationNode $entry): bool => ($entry->attributes['status'] ?? null) === 'closed');

    return $closed === [] ? null : Confirmation::make('Close '.count($closed).' tickets?')->data(['rows' => count($closed)]);
}

public function destroyConfirmation(Collection $models): ?Confirmation
{
    return $models->count() < 10 ? null : Confirmation::make("Delete {$models->count()} tickets?");
}

// restoreConfirmation(Collection $models) and forceDestroyConfirmation(Collection $models) work the same way
```

`$mutation->entries` holds the root `MutationNode` entries, with their `relations`; `$mutation->row($this, $entry->key)` returns the stored row of an entry with a key, as the checks read it (`null` for a `create`). The models of `destroy`, `restore` and `forceDestroy` are the rows of `resources`, in their order. Only the hook of the endpoint's resource runs, not those of related resources. It runs after validation (`422`), the row checks (`403`) and, on a mutation, the version check (`409`), before the first write, once per request (not again on a deadlock retry). A confirmation answers `428` with the shape of an action confirmation and writes nothing: no `mutatingAll()`, `destroyingAll()`, `restoringAll()` or `forceDestroyingAll()`, no row hook, no event:

```json
{"message": "Delete 12 tickets?", "confirmation": {"token": "1796119500.4b1e…", "expires_at": "2026-12-01T10:05:00Z", "data": {}}}
```

The client sends the same body again with `"confirmation": "<token>"` and the write runs. The token is signed with `app.key` and valid for the same user and guard, resource, write and body (`mutate` and `response`, or `resources`; key order and unknown first-level keys do not count) until it expires, and can be used again until then; any other token answers a new `428` with a fresh token. Put the warnings of the application in `data` (string keys, `{}` when empty): the package gives no codes, and the message is translated on the server. The four bodies read `confirmation` as a string, also on a resource without the hook: another type is a `422`. Precognition stops before the confirmation. `details` with `with=confirmations` gives `"confirmations": {"mutate": false, "destroy": true, "restore": false, "forceDestroy": false}`: `true` for each hook that the resource declares; `restore` and `forceDestroy` only when the model uses `SoftDeletes`.

## Authorization model

Two layers, configured in `config/rest.php`:

### 1. Policy authorization

Every model touched by a search/mutate/delete is checked against its Policy. Required policy methods:

| Policy method | Triggered by |
| --- | --- |
| `viewAny` | `search`, `details`, `mutate`, `destroy`, `restore`, `forceDestroy`, `operate` and `metric` (unless the action's or the metric's `abilities()` returns `[]`), and every resource reached by an include, an aggregate or a relation filter (each level, pivot columns included), a relation group or a relation sort, and the `response` block of `mutate` (its resource and every resource it reaches) |
| `view` | per-row visibility, includes |
| `create` | `mutate` create: once per created resource class with the model class, then per created row with its draft (`create($user, ?Model $draft = null)`, without the values of `inputOnly()` fields); `details` with `with=authorizations` or `actions.authorized`, with the model class, answered in `authorizations` or in `authorized` |
| `update` | `mutate` update, with a `\Lomkit\Rest\Authorization\Changes` third argument (the values of `inputOnly()` fields included; `has()`, `get()`, `keys()`, and `target()`: the row a foreign key column points to, stored or created by the request); a child moved under a has-one/has-many relation |
| `replicate` | `mutate` create when duplicating from existing data |
| `delete` | `destroy` |
| `restore` | `restore` |
| `forceDelete` | `forceDestroy` |
| the abilities of `->abilities(attach: 'attachTag', detach: 'detachTag')` on a relation, `($user, $parent, $related)` | links of that relation, and the `pivot` of a `sync` entry on the rows it keeps attached; without them, `update` on the parent |

**Define a policy for every model you expose.** A relation that needs its own link check declares its abilities; a declared ability with no policy method is denied. `php artisan rest:policy PostPolicy --model=Post` writes a starting point that allows every ability: edit it before production.

**Class-level checks run before validation and before any query.** The request checks its endpoint abilities (`viewAny` for `search`, `details`, `mutate`, `destroy`, `restore` and `forceDestroy`, for `operate` `viewAny` followed by the resource's `Endpoint::Operate` abilities and the action's `abilities()`, and the same for `metric` with `Endpoint::Metric` and the metric's `abilities()`), then `viewAny` on every resource the payload reaches and `create` for every created resource. A denied check answers `403` (or the status of the policy's response) even for an invalid payload or a Precognition request. The request's own `authorize()` runs first, and both must pass. Row checks of `mutate` run in one batch inside the transaction, before the first write; those of `destroy`, `restore` and `forceDestroy` before their transaction.

To change the endpoint abilities of one resource, override `abilities()` on it:

```php
public function abilities(\Lomkit\Rest\Http\Routing\Endpoint $endpoint): array
{
    return $endpoint === \Lomkit\Rest\Http\Routing\Endpoint::Destroy ? ['viewAny', 'deleteAny'] : parent::abilities($endpoint);
}
```

The list replaces the endpoint's default: returning `['export']` for `Endpoint::Search` drops `viewAny` there. Keep `viewAny` in the list to add an ability (`['viewAny', 'export']`). `Endpoint::Operate` is the exception: its list adds to `viewAny` (see Custom actions).

These checks go through the resource's `authorizedTo()`, so an override of it applies to them. A denied check made before validation throws `\Lomkit\Rest\Exceptions\AuthorizationDenied` (an `AuthorizationException`) holding every denial of these checks (path such as `search.includes.0`, ability, resource class, key, message; at most 50). The body stays `{"message": ...}` with the message and status of the first denial, so `Response::denyAsNotFound()` still gives `404`. To add the denials to the JSON, register `$exceptions->render(new \Lomkit\Rest\Exceptions\DenialsRenderer);` in `bootstrap/app.php`'s `withExceptions()`; it leaves `404` responses unchanged and lists no denial whose status is `404`. The row checks of `mutate`, `destroy`, `restore`, `forceDestroy` and of actions (`authorizeEach()`) throw `AuthorizationDenied` with every denial (`mutate.1.relations.tags.0`, `resources.{index}`, `search`).

The queries check `viewAny` again on each resource they search (and `create` on each resource they create), reusing the decisions made before validation. The endpoint's own resource is the exception: its endpoint abilities stand in for `viewAny`, so when they leave `viewAny` out (a resource override of `abilities()`, or an action whose `abilities()` returns `[]`) the queries do not check it there. With `authorizations.strict = true` (default `false`, meant for test suites: set `REST_AUTHORIZATIONS_STRICT=true` in `phpunit.xml`), a check on another resource that was not made before validation throws `UnplannedCheckException`.

Within a request, each distinct check (ability, resource, model or model class) runs the policy once and the later checks reuse its decision, so `GateEvaluated` listeners and `Gate::after()` see one evaluation per distinct check. A decision read from the cross-request cache dispatches no `GateEvaluated` either. Policies run with `Gate::forUser($request->user())`, and a change of user starts a new set of decisions. The package drops the decisions on a model after writing it, and keeps them for a row that a mutation only attaches, detaches or leaves unchanged; a hook that writes a model itself calls `$request->context()->authorizer()->forget($model)`.

**Preparing the row checks.** A resource can override `prepareAuthorization(\Lomkit\Rest\Authorization\PendingChecks $checks): void` (the default does nothing). `$checks->resource` is the resource, `$checks->ability` the exact ability the Gate checks, `$checks->rows` an Eloquent `Collection` of rows about to be checked for it, and `$checks->user` the user the policies run for (`null` for a guest; the user of `Rest::search()->as($user)` in such a search). `PreparesRowChecks` extensions receive the same object after the hook. The hook may be called zero or more times per request, each time with a subset of the rows about to be checked for one ability (rows of one resource class at several levels of a page share a call; a single check on an undecided row is a call with one row); it must be idempotent and decides nothing. Use it for data that is not a relation of the row: a permission table, an external ACL, a lookup read once for all rows (for example read the granted keys of `$checks->user` among `$checks->rows->modelKeys()` in one query and store them where the policy reads them). For a relation that a policy reads, use Laravel's `Model::automaticallyEagerLoadRelationships()`. Leave the rows as they are: they are the rendered models, and an included relation carries the filters and limits of the client. Never change an attribute of a row or of a related model, never replace or drop a relation loaded before the hook, and never add, remove or reorder its models; loading a relation that was not loaded is allowed and does not render. A `PreparesRowChecks` extension that changes the rows throws `InvalidAuthorizationExtensionException` (the kind lists what counts as a change); the hook itself is not checked, and the reference state of each extension is taken after it. Key what the hook stores by user and row key, since `Rest::search()->as($user)` can check for another user in the same request. The policy still runs for each row, with `Gate::before()`, an overridden `authorizedTo()` and its `Response`. Only stored, unchanged rows checked alone reach it: rows already decided (earlier in the request, or read from `authorizationCache()`), class-level checks (`viewAny`, `create`), drafts, the `update` checks of a mutation (they carry their changes) and link abilities (they also take the related row) never do. An exception thrown by the hook propagates before any policy of that batch runs. The rendered row gates of a page are checked in one batch when the resource keeps them in the cache or prepares its row checks.

**Versioning the row checks.** A kept decision on a row follows the row's `updated_at`, not the rows its permissions come from (a folder whose permissions a document inherits, a row of a grant table). A resource can override `versionAuthorization(\Lomkit\Rest\Authorization\RowVersions $versions): void` (the default does nothing) to add their versions to the key: `$versions->add($row, 'folder', $folder->updated_at)` takes a model of `$versions->rows`, a key of 1 to 64 letters, digits or underscores starting with a letter, used as given, and a `DateTimeInterface`, an integer or a string. When the folder changes, the key of each decision on its documents changes and the policy runs again. `$versions->resource`, `$versions->ability` (the exact ability the Gate checks), `$versions->rows` (an Eloquent `Collection` of the stored rows whose key is being built) and `$versions->user` (`null` for a guest; the user of `Rest::search()->as($user)`) describe the batch, and `VersionsRowChecks` extensions receive the same object after the hook. It runs only to build the key of a kept decision (a stored row, an ability that `authorizationCache()` lists, the cache enabled), once per resource class, ability and user for all the rows of one cache read, before the lookup; the decisions taken after it are written with the same versions. The versions of a row are sorted by key. A `DateTimeInterface` version not before the second the request started, or two values for one key of a row, keep no decision on that row in this request. In a check on more than one model (a link ability such as `attachTag`), every model whose `updated_at` enters the key gets the versions of its own resource class, collected per resource class and ability: on a link check of `mutate`, the related tag goes to the hook of the tag resource, with the ability of the check. A check that app code makes with `authorizedTo($ability, $model, [$related])` does not tell the resource of `$related`, so there every model goes to the resource of the check: filter `rows` by class. A version for a model that is not in `rows`, an invalid key and a change to the rows (as `PreparesRowChecks` defines it) throw `InvalidResourceException`. It must be idempotent, decides nothing and keeps the rows as they are; an exception it throws stops the request before any policy of that batch runs. Without the hook and without such an extension, nothing runs and the keys do not change.

```php
public function versionAuthorization(RowVersions $versions): void
{
    $documents = $versions->rows->whereInstanceOf(Document::class);
    $folders = Folder::query()->whereKey($documents->pluck('folder_id')->filter()->unique()->all())->pluck('updated_at', 'id');

    foreach ($documents as $document) {
        $updatedAt = $folders[$document->folder_id ?? 0] ?? null;

        if ($updatedAt !== null) {
            $versions->add($document, 'folder', $updatedAt);
        }
    }
}
```

The cross-request cache keeps only what a resource declares in `authorizationCache(): array` (ability => seconds, for example `['viewAny' => 300, 'view' => 60]`); a resource that declares nothing keeps nothing. Declared decisions are stored as scalars in the store of `authorizations.cache.store` (`null`: the default store), keyed by guard, user class and key, resource, ability, model class, key and `updated_at`, the versions that `versionAuthorization()` and `VersionsRowChecks` extensions add for the row, the values of `authorizationCacheContext(): array` (for example `['team' => $this->request()->user()?->current_team_id]`; integers, strings, booleans or `null`), the items of `ContributesCacheContext` extensions and a stamp per user, and are read wherever the ability is checked, write endpoints included. The key holds no tenant: with several tenants whose users share identifiers, return the tenant from `authorizationCacheContext()` of the base resource (`['tenant' => tenant()?->getTenantKey()]`), which also keys metric results, or name a per-tenant store; the tags of stancl/tenancy's `CacheTenancyBootstrapper` do not reach the package's `store()` call, and `forgetAuthorizationsFor()` drops the user's entries in every tenant of the store. Checks on unsaved models and the `update` checks of `mutate` are never kept. A row without `updated_at`, or whose `updated_at` is not before the second in which the request started, keeps no decision: `timestamps()` keeps whole seconds, so a second write in that second would leave the same `updated_at` and a kept decision would outlive it. In a test, a row created under a frozen clock has `updated_at` equal to that second, so its decisions are never kept: give the row an `updated_at` before the frozen now (`'updated_at' => now()->subSecond()`), or travel in time after writing it (`$this->travel(1)->seconds()`) before the requests that should keep and reuse the decision; a search selects `updated_at` on a level that asks a kept row gate; a check on a row the request wrote is never kept. `Rest::forgetAuthorizationsFor($user)` drops a user's kept decisions and metric results (all guards, every store) and `Rest::forgetAuthorizations()` drops everyone's, guests included. `authorizations.cache.enabled = false` (`REST_AUTHORIZATIONS_CACHE_ENABLED=false`) turns it off for every resource.

### 2. Gates

When the client passes `"gates": [...]` in `search`, the listed abilities are evaluated per row and attached under the configured `gates` key. The keys returned (`authorized_to_view`, `authorized_to_create`, etc.) are configurable under `rest.gates.names`. A field named like the gates key throws `Lomkit\Rest\Exceptions\InvalidResourceException` when the fields of its resource are first read.

Each answer is `{allowed, message}`, where `message` comes from a `Response::deny('...')` returned from the policy method, or `null`; in a custom response, `map()` reads the answers of a row as an object. To turn the gates of a resource off, override `isGatingEnabled()` and return `false`, or do it in the base resource `app/Rest/Resources/Resource.php` for every resource; there is no config switch.

A resource declares more gates, as policy methods that receive the user and the model:

```php
public function gates(): array
{
    return ['download'];
}
```

Clients list `download` in `gates` next to the built-in abilities, at every level of that resource, and each row answers `authorized_to_download` (renamed in `rest.gates.names` like the others) from `download($user, $model)` on the policy. A declared gate is row-level only, never in `meta`, and a policy without the method denies it. A name is camelCase, listed once, neither `viewAny` nor a built-in ability: another value throws `InvalidResourceException` when the gates are first read (details with `with=gates`, or a search with `gates`). The details list every accepted gate under `gates`. Extensions can add gates (`DeclaresGates`), listed after those of the resource.

## Custom Response

`php artisan rest:response UserResponse` scaffolds a class with a `map($model, $responseModel)` method that returns the array shape sent to the client. `map()` is the only method to override: it receives each row of the page or the list, and each record of a mutation's `response`, as the package rendered it (`selects`, `gates`, `aggregates`, `includes`), and the package builds the rest of the response. `map()` reads the columns that the search loaded: list in `alwaysSelect()` a column that it reads and the row does not return. Assign on the Resource:

```php
public static string $response = \App\Rest\Responses\UserResponse::class;
```

Use sparingly — overriding the response can bypass authorization shaping and field whitelisting if you reference the model directly.

## OpenAPI documentation

The package documents its endpoints through Scramble.

```bash
composer require dedoc/scramble:^0.13.48
```

The package registers its documentation itself: `config/scramble.php` needs no change. The document is the same for every reader: the package reads the declarations of each resource as a guest, without a user. It documents one operation for each route of an action or a metric, and leaves out the routes `{resource}/actions/{action}` and `{resource}/metrics/{metric}` that only answer an unknown name. The package writes the responses of its operations; Scramble keeps inferring the responses of the other routes of the application.

Each operation of the package lists the shared error responses of `components.responses`: `RestUnauthenticated` (`401`) when its route runs the `auth` middleware, `RestForbidden` (`403`) and `RestNotFound` (`404`) on every operation, `RestConflict` (`409`, its `conflicts` items one of two shapes by `reason`: `version` with `path`, `key` and `version`, `unlisted` with `path` and `key`) on a mutate operation that writes a `versioned()` resource or reaches a `syncable()` relation, at its root or under its relations, and `RestValidationFailed` (`422`) on every operation but batch progress (details validates its `with` parameter), and `RestConfirmationRequired` (`428`, `{"message", "confirmation": {"token", "expires_at", "data"}}`) on the action operations whose action declares `confirmation()` and on the `mutate`, `destroy`, `restore` and `forceDestroy` operations of a resource that declares the matching hook (`mutateConfirmation()`, ...), whose body also documents `confirmation` (a string). An operation whose route does not run `auth` has `"security": []`. The application declares its security scheme:

```php
Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi): void {
    $openApi->secure(SecurityScheme::http('bearer'));
});
```

Each field documents its type with `toSchema()`: `ID` an integer or a string from the key type, `Text` a string, `Number` a number, `Integer` an integer, `Boolean` a boolean, `Date` a string with `format: date`, `DateTime` a string with `format: date-time`, `Enum` an enum of its backing values (the `offered()` ones where a value is written), `Json` an object; `nullable()` adds `null`, `meta()` goes under `x-lomkit-meta`. A field type of the application overrides `toSchema()` to return its Scramble type (a `string` otherwise). `->examples('Weekly report', 'Daily report')` lists example values on any field; each call replaces the list, and the request examples use the first value.

Each resource has a record in `components.schemas`, named like its tag (`Post`): its selectable fields with their type, the gates of a row, and its relations under their response keys (to-one: the target record or `null`; to-many: a list, with the `pivot` of a many-to-many relation; `MorphTo`: `oneOf` the `{Resource}WithType` records of its targets, discriminated by `@type`); a morph type column is an enum of its types. The search answers `{Resource}Paginated` and the three deletion endpoints `{Resource}Rows`; their body requires `resources`, typed by the `ID` field, and carries a request example with one key (the first `examples()` value of the `ID` field, else `1` or `a`). A second resource with the same name gets its namespace in its record names (`App.Rest.Admin.Tag`). A record lists `@more` when its resource has a to-many relation, and the page of a resource with `$maxTotal` holds `total_capped` (optional with `ScoutEngine`). Cast `Date` attributes with `date:Y-m-d` so that responses match the documented `format: date`.

A resource with `groupable()` or `measurable()` fields documents `search.totals` as `{Resource}SearchTotals` (the field and measure type enums, the list sizes as `maxItems`) and an optional root `totals` on its page, `{Resource}Totals` with `{Resource}TotalsGroup`, whose bucket `value` takes the types of the grouped fields. A resource with a declared `$maxTotal` or a `paginate()` override documents neither.

Docs are served at `/docs/api`. The package builds the document from the declarations of the resources and reads no rule as a type. The search `filters` document one condition per filterable field, per filterable field of each related resource one level deep (`author.last_name`) and per filterable pivot field (`tags.pivot.weight`), with its operators and the value that each one takes, one condition on the related rows of each relation (`exists`, `nested`, and `types` for `MorphTo`), and groups of filters; deeper dotted paths are accepted and are not listed. The search body is `{Resource}Search`, open at its root (`text` and `trashed` as `false` where the resource does not support them) and closed to their keys below it: includes per relation with the search of the related resource, aggregates per relation with the fields of each function, scopes with their typed parameters, instructions with their typed fields, scope parameters and instruction fields with their rules in the description and their default under `default`, the sorts with the fields of the to-one relations and the default key of each aggregate that sorts (`comments_count`), the gates (left out when `isGatingEnabled()` returns `false`), the page sizes under `limit`, and the list sizes of `rest.limits`. Each search operation has a request example that filters on the first filterable field that declares `examples()`, else on the first filterable field. The search `text` (with the `mode`s of its strategy), `trashed` (on `SoftDeletes` models) and the `@relevance` sort only appear on the resources that support them. The mutate body is a list of `{Resource}Mutation` entries, `oneOf` a create and an update (`key` typed by the `ID` field, and `version` typed like the `updated_at` field on a `versioned()` resource), each closed to its keys: `attributes` lists the fields that the operation writes (`{Resource}Create`, `{Resource}Update`) with their type and their rules in the description, and a writable morph type column as an enum of its types; `relations` (`{Resource}Relations`) lists each relation but the through relations, required or left out per operation by `requiredOnCreation()` and the other constraints, and the entry then requires `relations`. The entry of a relation groups the operations of its `acceptedOperations()` by the keys that they take (`key`, a key or a list under a relation to many; `attributes`; `pivot` with the pivot fields that the operation writes; `without_detaching` on `sync`, required with `const: true` on a many-to-many relation that does not accept `detach`), plus `delete` with `key` alone on a `deletable()` relation and `sync` with `key` alone on a `syncable()` relation, whose list describes the check; a mutation that reaches such a relation lists the `409`, and a `MorphTo` relation with several types has one entry per type, discriminated by `type`. Each mutate operation has a request example that creates a row from the first `examples()` value of each writable field, else from a value of its type that honours its simple rules (`min`, `max`, `size`, `between`, `gt`, `gte`, `lt`, `lte`, `in`, `email`, `url`, `uuid`, `ulid`, `ip`, `date`, `numeric`, `digits`, `accepted`, `declined`; `min:8` gives `aaaaaaaa`), plus an `attach` of the example key for each relation declared `requiredOnCreation()`; declare `examples()` on a field whose other rules the example does not pass. The `response` block lists the `selects`, `aggregates`, `includes` and `gates` of a search, and a mutation answers `{Resource}MutateResult`: `operations` (`RestMutateOperation` entries, with their `relations`), then `records` when the request sends `response`. Each action operation documents its body by target: `search` (`{Resource}ActionSearch`) or `resources` (from 1 to `$maxResources` keys), the key that the target refuses as `false`, and `fields` as typed `{"name", "value"}` entries with their rules in the description and their default under `default`; its request example gives one entry for each field without a default (a request example never sends a default), in the order of `fields()`, from its first `examples()` value, else from a value of its type that honours its rules. A `destructive()` action carries `"x-lomkit-destructive": true`, an action with `confirm()` its text under `x-lomkit-confirm`, both also in the description, with the 428 of `confirmation()`. An action answers `RestActionResponse` (`impacted`, `result`), or `RestBatchableActionResponse` (with `batch`) when it implements `BatchableAction`; `result` is `RestActionResult`, `oneOf` the types of `ActionResponse` (`message`, `danger`, `download`, `redirect`, `created`, `data`) discriminated by `type`, each with the optional `data` of `withData()`. The batch progress operation lists the batchable actions in its `action` parameter and answers `RestBatchProgress`. Each metric operation documents its body (`search` as `{Resource}MetricSearch`, `range` as an enum of its ranges with the first one as `default`, or `false` without ranges, `timezone`) with the request example `{}`, and answers `data`, `allOf` its `type` and the `schema()` of the metric: `RestValueResult`, `RestTrendResult`, `RestPartitionResult` (`previous` on each part and on `other` when the partition compares two periods), `RestTableResult` (`percentile` on a percentile column) or `RestProgressResult` for the built-in types. The details operation documents its `with` query parameter (the accepted values in its description) and its response in one `{Resource}Details` schema per resource, whose base keys are required and whose sections and parts are optional, and which lists the names of the fields, relations, scopes, instructions, actions, metrics and gates of the resource as enums, with its entries: the field entries, the relations with `operations`, `sync`, `pivot_fields`, `types` and `morph`, the rules, `text`, `gates`, the input entries of actions, instructions and scopes, and `meta`, which accepts no key unless the resource overrides `detailsMeta()`, then any key. The `meta` of `{Resource}Paginated` accepts the gates key alone, plus `instructions` (an object of objects) when an instruction of the resource overrides `searchMeta()`, and any key when the resource overrides `searchMeta()`. Both `meta` schemas also list one required property per extension that adds meta (its key always renders, `{}` when empty), typed by its `documentMeta()` schema or else an open object. A `DocumentsExtension` adds its error responses to the operations, as shared `{name}.{Name}` components, and the responses of an operation stay sorted by status.

## Precognition

Set `rest.precognition.enabled = true` (default `false`). Clients send `Precognition: true` (and optionally `Precognition-Validate-Only`) on any endpoint, and the request is authorized (the class-level checks above, a denied one answers `403`), validated and short-circuited before the controller body runs — `204 No Content` on success, `422` on validation failure. Useful for live frontend form validation. A name in `Precognition-Validate-Only` also covers the keys under it: `search` validates `search.limit`, `search.filters.0.field` and every other key of the search, while `search.filters` leaves `search.limit` out. A name also reports the errors that block its own validation: the errors of each key above it (`search.filters`, `search.filters.0`, `mutate.0`) and of the keys that decide the rules of an entry above it — `operation`, and `key` when the operation takes one, for a mutate entry (so `mutate.0.attributes.title` runs the key query for `mutate.0.key`), `type` for a `MorphTo` entry, `field` and `operator` for a filter, `relation` for a relation group, an include or an aggregate, `type` for an aggregate, `name` for a scope or an instruction, `field` for a sort, and the `name` of the entries that set an action or instruction field (`fields.0.name` for `fields.status`). The other keys beside them stay out, so `search.filters.0.field` does not report `search.filters.1.value` or `search.limit`.

## Extensions

An extension adds behavior to every resource of the app: a class that extends `Lomkit\Rest\Extensions\Extension` and implements one or more kinds, the interfaces of `Lomkit\Rest\Extensions\Kinds` (each extends `ExtensionKind`). The resource methods stay the app's path; extensions apply after them, and their order never changes the result.

### Registering

Each extension class declares its name in `name()` (see "Writing an extension"). In the app, list the classes in `config/rest.php`:

```php
'extensions' => [
    \App\Rest\QuotaExtension::class,
],
```

From a package, register the class in the `register()` method of its service provider, so it is active on install and in the package's own tests:

```php
public function register(): void
{
    Rest::registerExtension(AccessControlExtension::class);
}
```

`Rest::registerExtensions([AccessControlExtension::class, TenantExtension::class])` registers several. From `register()`, both work whatever the order of the providers; prefer it. From `boot()`, they work only before every provider that declares REST routes in its own `boot()`.

- The name is a public contract of the extension: the meta key and the prefix of the instruction keys, response components, cache keys and SQL aliases that it adds. A package picks a name specific to it and keeps it for its whole major version. It has 1 to 32 lowercase letters or digits, starts with a letter and joins words with single underscores (`row_lock`; `acl__x` and `acl_` are refused). Return a constant: a `name()` that throws is refused.
- The registration checks the class (it exists, extends `Extension`, is not abstract) before it reads the name, then the name, so a package sees its error on install. In the config, the same checks run when a context first reads its extensions. Both keys take a list of class names: a map, an instance or a value that is not a string is refused with the key named.
- One class counts once: registered twice, or registered by a package and listed in the config (its origin is then `config`).
- Runtime registrations are fixed once the application has booted, or earlier when the package builds a context during the boot: an HTTP request, a queued action, `Rest::search()`, a `Rest::resource()` route, the OpenAPI document or `rest:check`. A later registration is refused and names the class, so never register from a deferred provider; a `booted()` callback depends on the provider order, so register from `register()`. Only these registrations are fixed: each context reads the config again. In the tests of a package, register through a provider, `defineEnvironment()` or `#[DefineEnvironment]` (both run before the boot), or through `#[WithConfig('rest.extensions', [...])]`: a registration from a test body throws.
- Each refusal throws `Lomkit\Rest\Exceptions\InvalidExtensionException`, which names the class (and the name when known) and the fix.

### Disabling or replacing

`config/rest.php` lists the classes to disable in `disabled_extensions`, wherever they come from:

```php
'disabled_extensions' => [
    \Vendor\Acl\AccessControlExtension::class,
],
```

- A disabled class is never built, and its name never collides. The exact class is compared: a subclass stays enabled when its parent is disabled. A leading backslash or another letter case still designates the same class.
- To replace a package extension, extend it, list the subclass in `extensions` and the package class in `disabled_extensions`: the subclass inherits the name, so its meta and instruction keys stay the same.
- Two enabled classes with one name are refused when a context builds its extensions, with a message that names both classes: disable one of them, or extend one and override `name()` to give it another name. A subclass listed beside its enabled parent is refused the same way.
- `php artisan rest:check` lists every extension with its name, class, origin (`config` or `runtime`) and whether it is disabled, and builds each enabled one. It notes a `disabled_extensions` entry that disables nothing (a class neither registered nor configured), without failing.

### Writing an extension

```php
use Lomkit\Rest\Extensions\Contexts\RestrictionContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\RestrictsQueries;

final class ArchiveExtension extends Extension implements RestrictsQueries
{
    public function __construct(private readonly ArchivePolicy $policy) {}

    #[\Override]
    public static function name(): string
    {
        return 'archive';
    }

    #[\Override]
    public function appliesTo(string $resource): bool
    {
        return is_subclass_of($resource, ArchivableResource::class);
    }

    #[\Override]
    public function restrict(RestrictionContext $context): void
    {
        if (! $this->policy->showsArchived($context->user)) {
            $context->query->where($context->query->qualifyColumn('archived'), false);
        }
    }
}
```

- `name()` returns the name of the extension, which prefixes every key it adds. A subclass inherits it; override it only to run the subclass beside its parent.
- Register the class, never an instance: the container builds each extension once per context (request, queued job, search), at first use, so its constructor can inject services. `registerExtension()` takes a class name, so an instance is a PHP `TypeError`; in `registerExtensions()` or the config, it throws `InvalidExtensionException`. Keep settings in properties; for other settings, register a subclass, with its own `name()`, or with the parent in `disabled_extensions`. Never bind the extension as a singleton: one instance would then serve every context of an Octane or queue worker.
- `RestrictsQueries` is one of the kinds the extension implements, the interfaces of `Lomkit\Rest\Extensions\Kinds` described below; the constructor injects what their methods use. Each kind method receives one context object of `Lomkit\Rest\Extensions\Contexts`, except `PreparesRowChecks`, which receives the `Lomkit\Rest\Authorization\PendingChecks` of `prepareAuthorization()`, and `VersionsRowChecks`, which receives the `Lomkit\Rest\Authorization\RowVersions` of `versionAuthorization()`, and each kind calls its extensions in name order. `DocumentsExtension` has two methods, one per moment of the OpenAPI document, `ProvidesPerimeter` adds none to the `restrict()` of `RestrictsQueries`, and every other kind has one. Implement at least one kind. An abstract class is refused at registration, or, listed in the config, when a context first reads its extensions; a class with no kind or a binding that builds another class is refused when the extensions are built.
- `appliesTo()` returns `true` by default. Each context (request, queued job, search) asks it once per resource class and keeps the answer: answer from the resource class and the config, never from the user or the request (use a request kind for that).
- An exception thrown by an extension reaches the caller, except from `ObservesWrites`, which runs after the commit: its exceptions are reported, and from `ChecksResources`: `rest:check` reports them as problems.
- With no extension registered, nothing is built and nothing is read beyond the config.

### Restricting queries (`RestrictsQueries`)

App: `\Vendor\Tenancy\TenantExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(TenantExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\RestrictionContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\RestrictsQueries;

final class TenantExtension extends Extension implements RestrictsQueries
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    #[\Override]
    public static function name(): string
    {
        return 'tenant';
    }

    #[\Override]
    public function restrict(RestrictionContext $context): void
    {
        if ($context->user === null) {
            $context->query->whereRaw('0 = 1');

            return;
        }

        $context->query->where($context->query->qualifyColumn('tenant_id'), $this->tenant->id());
    }
}
```

- Guarantees: `$context->query` is the Eloquent builder of the extension's own where group. The group comes after `perimeterQuery()`, inside its own parentheses, and is AND-ed with the perimeter and with the other extensions: an `orWhere()` in it cannot widen the rows. It reaches every path of the perimeter but one, the rows of a search engine page, which load by key without it (see Search engines): searches and includes (through a pivot too), relation filters, sorts and aggregates, metrics and the key of their cache in both scopes, the key lookups of `mutate`, `destroy`, `restore`, `forceDestroy` and actions, the rows of queued actions, child syncs, attached pivot rows, the records read after a write and the write gates of rendered rows. It also applies to `#[WithoutPerimeter]` resources. `$context->resource` is the restricted resource, the related one on a relation path. An override of `Relation::applyPerimeter()` cannot skip it: every relation path calls the final `Relation::constrainToPerimeter()`, which runs `applyPerimeter()` inside its own group and adds the restrictions after it; a custom relation picks the restricted resource with the protected `perimeterResource(Model $model)`.
- Forbids: anything but where clauses. A join, order, limit, offset, select, distinct, lock, group, having, union, eager load, `from()`, `beforeQuery()` or `afterQuery()` callback, global scope added with `withGlobalScope()` or removed global scope (`withTrashed()`, `withoutGlobalScope()`) throws `Lomkit\Rest\Exceptions\InvalidQueryExtensionException`, which names the extension (its name and its class) and the resource. The check reads the nested `where(fn ($query) => ...)` groups too, at every depth. Reach another table with `whereHas()` or `whereExists()`.
- `$context->user` is the user of the request, `null` for a guest: decide the rows of a guest yourself (`0 = 1` hides them all).
- Qualify columns with `$context->query->qualifyColumn()`: pivot reads join another table.
- A restriction may run several times in one request, and again on each attempt of a write transaction: keep it free of side effects.
- Write where clauses only. Laravel drops a global scope or an `afterQuery()` callback added to the Eloquent builder of a nested group before the check can see it, and neither is applied.
- Search engines: on the Scout `database` and `collection` drivers, the restriction applies in the SQL of the engine query, with an exact total; the `null` driver returns no row. On every engine, the rows of a page load by key without the restriction: the engine is the proof, so a row that a stale index still matches is shown until the index is updated. On an engine with its own index (Meilisearch, Typesense, Algolia, Turbopuffer), keep the index in sync: set `scout.after_commit` to `true`, and leave `scout.queue` off for a model whose perimeter or restrictions keep rows from some users. On such an engine, a mass `query()->update()`, or a change in another table that an indexed attribute comes from (permissions, membership, a `readers` list), never reindexes by itself: call `searchable()` on the affected models, or run `scout:import`. Until then, a change carried by the index (an indexed attribute of the row) has no effect on the pages, while a condition that `restrictEngine()` reads live, such as a `whereIn()` on keys read from the database, applies at once. On the Scout `database` and `collection` drivers, the perimeter and the restrictions run on the live table, so a change applies at once. Actions on search results, queued or not, still read their keys through the restriction, so a row changed since indexing is not handed to the action. On another engine, implement `RestrictsEngineQueries` too, or a text search of the resource throws `InvalidTextSearchException` (`rest:check` reports it); its message also offers to leave the resource out with `appliesTo()` or to add the extension class to `rest.disabled_extensions`.
- A tenant that does not come from `$context->user` (a subdomain, a header, a job payload) is not in the keys of kept decisions: add it with `ContributesCacheContext` (`$context->put('id', ...)`, see below).
- `rest:check` still reports a resource without `perimeterQuery()` or `#[WithoutPerimeter]` that a `RestrictsQueries` extension restricts: a tenant extension narrows the perimeter, it does not stand for it. An extension whose restriction is the perimeter, such as an access-control extension that decides the rows of each user, implements `Lomkit\Rest\Extensions\Kinds\ProvidesPerimeter`, which extends `RestrictsQueries` and adds no method (`final class AccessControlExtension extends Extension implements ProvidesPerimeter`): `rest:check` then accepts the resources it applies to (`... perimeter from acl`, the `rows.extension_perimeter` key of `--json`). It changes nothing at runtime. `rest:check` reads the config of its environment: where the extension is disabled, or its `appliesTo()` leaves a resource out, the problem comes back.

### Adding to rendered rows (`AugmentsQueries`)

App: `\Vendor\Locks\LockColumnsExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(LockColumnsExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\AugmentationContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AugmentsQueries;

final class LockColumnsExtension extends Extension implements AugmentsQueries
{
    #[\Override]
    public static function name(): string
    {
        return 'locks';
    }

    #[\Override]
    public function appliesTo(string $resource): bool
    {
        return is_a($resource, PostResource::class, true);
    }

    #[\Override]
    public function augment(AugmentationContext $context): void
    {
        if (! in_array('update', $context->gates, true)) {
            return;
        }

        $context->column('owner_id');
        $context->select('locked', Lock::query()->selectRaw('count(*) > 0')->whereColumn('locks.post_id', 'posts.id'));
        $context->with('approvals');
    }
}
```

`select()` returns the final alias, here `locks__locked`: the attribute that the policy then reads on each row. It takes a query builder, an Eloquent builder or a closure that receives a fresh query builder and builds the subquery, as `addSelect()` does: `$context->select('locked', fn (\Illuminate\Database\Query\Builder $query) => $query->from('locks')->selectRaw('count(*) > 0')->whereColumn('locks.post_id', 'posts.id'))`. `with()` takes an optional constraint closure, as Laravel's `with()`: `$context->with('approvals', fn ($query) => $query->where('state', 'open'))`; it runs when the relation loads, after `augment()` returned, so it only constrains the relation query and cannot call the context. The columns, the subquery and the relation belong to the posts table, so `appliesTo()` keeps the extension to the post resource.

- Guarantees: runs only on the rows that a response renders (a search page, the rows of `Rest::search()`, the records read after a write, the rows of a search engine page), at every include level, after the planned columns. Never on a count, an action, a metric, an aggregate or a key lookup. The policies and gates receive the very models that carry the added columns. Added columns, subqueries and eager loads never render: `fields()` alone decides the output. `$context->gates` lists the row gates rendered on these rows (`[]` on an include level that the client did not search). `$context->resource` and `$context->user` are the resource of the level and the user of the request.
- Forbids: where clauses and any other change to the query: the context offers `column()`, `select()` and `with()` only. An alias that breaks the name rule (1 to 32 lowercase letters or digits, starting with a letter, words joined by single underscores), longer than 63 characters with its prefix (PostgreSQL), selected twice or equal to a field name; a column that is not a plain column name; a relation path whose names are not public relation methods declared with a `Relation` return type (the package checks the return type before it calls the method, so `with('save')` runs nothing), that goes past a `MorphTo` relation, or that two extensions load. A call to `column()`, `select()` or `with()` after `augment()` returns, from a kept context or a `with()` constraint. Each throws `InvalidQueryExtensionException`.
- An eager load on a relation that the client includes at that level under its own name is skipped: the include keeps its rows and its perimeter, so the policies read the relation as the client filtered and limited it. An include under an alias does not skip it. `with()` selects the keys that the load needs.
- `column()` adds the column as is. On a query that groups rows (a scope with `groupBy()`), add only a column that the `GROUP BY` holds or that depends on its key, or PostgreSQL and MySQL with `ONLY_FULL_GROUP_BY` refuse the query.
- The default `paginate()` and `PageQuery` count without the augmentation, also under a `GROUP BY` and on a clone of the query that a `paginate()` override passes on. A `paginate()` override that counts with `$query->paginate()` counts the query it receives, with its added columns.

### Narrowing limits (`NarrowsLimits`)

App: `\Vendor\Plans\PlanLimitsExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(PlanLimitsExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\LimitsContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\NarrowsLimits;

final class PlanLimitsExtension extends Extension implements NarrowsLimits
{
    #[\Override]
    public static function name(): string
    {
        return 'plan_limits';
    }

    #[\Override]
    public function narrowLimits(LimitsContext $context): void
    {
        $context->allowSizes([10, 25]);
        $context->maxTotal(1000);
        $context->includeLimit(10);
    }
}
```

- Guarantees: never upward, in any extension order. `allowSizes()` intersects the sizes of `limits()`; `maxSize()` and `maxTotal()` drop the larger sizes; `maxTotal()` and `includeLimit()` take the minimum with the resource. The default page size becomes the largest size left at or below `$defaultLimit`, and the include limit the largest size left at or below the narrowed include limit. Validation, paging, includes and `/details` use the limits of the current user (`$context->user`). `$context->declared` holds the limits that the resource declares (`allowed`, `defaultLimit`, `includeLimit`, `maxTotal`), before any extension. The OpenAPI document shows the declared limits: it never calls `narrowLimits()`, and `total_capped` is optional on the pages of a resource that an extension may cap.
- Forbids: a value below 1, and a narrowing that leaves no size, no size at or below `$defaultLimit` or none at or below the include limit. Each throws `InvalidQueryExtensionException`, naming each extension by its name and its class, and the resource. Reading `definition()->limits()` of the resource inside `narrowLimits()`, which computes them, throws it too: read `$context->declared`.

### Declaring instructions (`DeclaresInstructions`)

App: `\Vendor\Archive\ArchiveExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(ArchiveExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\InstructionsContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\DeclaresInstructions;

final class ArchiveExtension extends Extension implements DeclaresInstructions
{
    #[\Override]
    public static function name(): string
    {
        return 'arc';
    }

    #[\Override]
    public function instructions(InstructionsContext $context): array
    {
        return is_subclass_of($context->resource, ArchivableResource::class) ? [WithArchivedInstruction::class] : [];
    }
}
```

- Guarantees: a static kind. It receives the resource class only, no user, and its instructions are read with those of the resource. The key of each instruction is the extension name, a dot and its `uriKey()` (`arc.with-archived`, `$instruction->publicUriKey()`), in requests, `/details`, search meta and the OpenAPI document. Like any instruction, it runs inside its own where group, AND-ed with the rest of the search. An instance returned for several resources is copied for each.
- Forbids: a key that another instruction of the resource or of an extension takes, and the entries that `instructions()` of a resource refuses (a class that does not extend `Instruction`, `Instruction::class` itself, an abstract class, a binding that builds another class). Each throws `InvalidQueryExtensionException`, naming the extension (its name and its class) and the resource, and `rest:check` reports it.

### Restricting engine searches (`RestrictsEngineQueries`)

App: `\Vendor\Tenancy\TenantExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(TenantExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\{EngineRestrictionContext, IndexAttributesContext, RestrictionContext};
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\{DeclaresIndexAttributes, RestrictsEngineQueries, RestrictsQueries};
use Lomkit\Rest\Fields\Integer;

final class TenantExtension extends Extension implements DeclaresIndexAttributes, RestrictsEngineQueries, RestrictsQueries
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    #[\Override]
    public static function name(): string
    {
        return 'tenant';
    }

    #[\Override]
    public function restrict(RestrictionContext $context): void
    {
        if ($context->user === null) {
            $context->query->whereRaw('0 = 1');

            return;
        }

        $context->query->where($context->query->qualifyColumn('tenant_id'), $this->tenant->id());
    }

    #[\Override]
    public function indexAttributes(IndexAttributesContext $context): array
    {
        return [Integer::make('tenant_id')];
    }

    #[\Override]
    public function restrictEngine(EngineRestrictionContext $context): void
    {
        if ($context->rowsRestrictedInSql) {
            return;
        }

        if ($context->user === null) {
            $context->query->matchNothing();

            return;
        }

        $context->query->where('tenant_id', '=', $this->tenant->id());
    }
}
```

An app whose `ScoutEngine::indexAttributes()` (or the deprecated second argument of `perimeter()`) already declares `Integer::make('tenant_id')` keeps working with this extension: the same declaration is accepted, and the one of the resource is used. A `Text::make('tenant_id')` there is refused, since the two declarations diverge, with a message that names the `indexAttributes()` or `perimeter()` list.

- Guarantees: runs once per engine query, after `ScoutEngine::perimeter()` and before the filters, sorts and instructions of the client, for searches, `Rest::search()` pages and actions on search results, also behind `withoutPerimeter()`. Its conditions are AND-ed with the perimeter, the client and the other extensions, in any extension order: on a single-value attribute, `whereIn()` lists intersect and `whereNotIn()` lists add up, so a client filter cannot bring back a value it excludes; on a list of strings, see the list rules of `DeclaresIndexAttributes`. `matchNothing()` returns an empty page without calling the engine, and an action then runs on no row. `$context->user` is the user that the Gate checks (also under `Rest::search()->as($user)`), `null` for a guest.
- Forbids: anything but `where()`, `whereIn()`, `whereNotIn()`, `whereAny()` and `matchNothing()`: no client-style `or`, no sort, no engine option. It filters on the `filterable()`, `indexAttributes()` and `perimeter()` attributes of the resource and on the attributes that extensions declare (`DeclaresIndexAttributes`); another name, or a condition that the engine query refuses, throws `InvalidEngineExtensionException`, which names the extension (its name and its class), quotes the refusal and keeps it as its previous exception. Every method, `matchNothing()` included, returns the restriction. It never stands for `perimeter()` or `withoutPerimeter()`, which a `ScoutEngine` still requires.
- Groups: `$context->query->whereAny(fn (EngineConditionGroup $group) => $group->where('owner_id', '=', $id)->whereAll(fn (EngineConditionGroup $all) => $all->where('public', '=', true)->whereIn('team_id', $teams)))` OR-s its conditions; `EngineConditionGroup` (`Lomkit\Rest\Text\Engine`, also used by `EngineQuery::whereAny()` in instructions) offers `where()`, `whereIn()`, `whereNotIn()`, `whereAll()` (an AND group) and `whereAny()` (an OR group). The whole group is one condition of the extension, AND-ed with the perimeter, the other restrictions, the instructions, the lists of strings and the client filters: it widens only within itself. Same attributes as the flat methods; a list of strings matches on one shared value (`whereIn()`) or none (`whereNotIn()`). A group without any condition matches nothing (fail closed); `whereIn([])` is false, `whereNotIn([])` true, so a true member of a `whereAny()` (an empty excluded list read from the database) removes the whole condition of the extension. Adding to a group after its closure throws `InvalidEngineQueryException`. Check `$context->filtersWithGroups` first: on Algolia and on a profile that an extension provides (it cannot implement the internal `FiltersWithGroups`), `whereAny()` throws `InvalidEngineExtensionException`, which names the extension, its class, the resource and the engine. Typesense, Meilisearch and Turbopuffer get the groups in their one native filter, `database` and `collection` in nested `where` groups, and the `null` engine accepts them and returns no row; without groups the filter is unchanged.

- With `RestrictsQueries` on the same class: on the Scout `database` and `collection` drivers, the restriction applies in the SQL of the engine query, with an exact total, and `$context->rowsRestrictedInSql` is `true`, so the engine restriction may return at once. It is `false` for an extension that does not implement `RestrictsQueries` itself, even when another extension restricts the rows in SQL. On another engine `restrictEngine()` restricts the search, and the rows of the page load by key without the `RestrictsQueries` restrictions: the engine is the proof, so a row that a stale index still matches is shown until the index is updated, and the page stays full. Actions on search results, in the request and in the worker of a queued action, still read their keys through the `RestrictsQueries` restrictions (never through `perimeterQuery()`): a row that the index still matches but the restriction now excludes is not handed to the action. Make both say the same, and keep the index in sync (see Search engines). A `RestrictsQueries` extension without this kind makes the text searches of the resource throw `InvalidTextSearchException` on any engine whose profile does not apply SQL restrictions; the message names the extension and its class, and offers to add the class to `rest.disabled_extensions`. The `null` driver returns no row, and a `RestrictsQueries` extension is never refused on it; it does not compare lists of strings, as `collection` and `database` do not.
- `$context->comparesColumns` is `true` when Scout compares each condition with a column of the model table (the `collection` and `database` drivers, or a profile that implements `ComparesColumns`): name only columns there, or return at once when `$context->rowsRestrictedInSql` is `true`.
- `$context->matchesStringLists` says whether the engine matches lists of strings.
- `$context->engine` is the engine instance that runs the query, the Scout engine of the model (the one `EngineProfileContext::$engine` receives), on every Scout driver and behind another `EngineTextSearch`: test it with `instanceof` to write conditions for one engine.

### Declaring index attributes (`DeclaresIndexAttributes`)

App: `\Vendor\Sharing\ReadersExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(ReadersExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\{EngineRestrictionContext, IndexAttributesContext};
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\{DeclaresIndexAttributes, RestrictsEngineQueries};
use Lomkit\Rest\Text\Engine\StringListAttribute;

final class ReadersExtension extends Extension implements DeclaresIndexAttributes, RestrictsEngineQueries
{
    #[\Override]
    public static function name(): string
    {
        return 'readers';
    }

    #[\Override]
    public function indexAttributes(IndexAttributesContext $context): array
    {
        return $context->matchesStringLists ? [StringListAttribute::make('readers')] : [];
    }

    #[\Override]
    public function restrictEngine(EngineRestrictionContext $context): void
    {
        $reader = $context->user?->getAuthIdentifier();

        if (! $context->matchesStringLists || $reader === null) {
            $context->query->matchNothing();

            return;
        }

        $context->query->whereIn('readers', [(string) $reader]);
    }
}
```

The app indexes the key on the model: `toSearchableArray()` returns `'readers' => ['12', 'group-3']`. On an engine without lists, this example shows no row.

- Guarantees: a static kind. It receives `$context->resource` (a class name) and `$context->matchesStringLists`, no user, and runs once per request and resource. Return fields (`ID`, `Integer`, `Number`, `Boolean`, `Text`, `Enum`) or `StringListAttribute::make('readers')` (`Lomkit\Rest\Text\Engine\StringListAttribute`). The attributes keep their real index name, never prefixed. `restrictEngine()`, `ScoutEngine::perimeter()` and `handleEngine()` of instructions can filter on them, as on the attributes that a resource declares with `ScoutEngine::indexAttributes()`; clients never can: they stay out of the client grammar (a filter on one is a `422`), `/details` and the OpenAPI document. Same rules as `filterable()`: name pattern, `__soft_deleted` reserved, field types, no `filterUsing()` or `sortUsing()`, operators of the field and of the engine.
- Forbids: a name that `filterable()` declares, a name that `ScoutEngine::indexAttributes()`, `perimeter()` or another extension declares with another field type or list marker, and the same name twice in one extension: `Lomkit\Rest\Exceptions\InvalidEngineExtensionException` names both owners, each extension by its name and its class, and the list of the resource as `the indexAttributes() list` or `the perimeter() list`. The same declaration in `indexAttributes()`, `perimeter()` or another extension is accepted: the one of the resource wins, else the one of the first extension by name. `rest:check` reports such a conflict as a `rows` problem.
- The package cannot check that the model indexes these keys: add them to `toSearchableArray()` and to the index settings. A resource that alone needs a list declares it with `ScoutEngine::indexAttributes()` instead of an extension.
- Lists of strings: `whereIn('readers', [...])` keeps the rows that share at least one value with the list, `whereNotIn()` the rows that share none (an empty list included). `where()` is refused on a list. Two or more `whereIn()` lists on one list attribute, from any source (`perimeter()`, restrictions, instructions), keep the rows that share at least one value with each list (an AND of the memberships), so no list widens another. When one list holds the other, only the narrower is sent (same rows, shorter filter); otherwise each further list joins the native filter as its own condition AND-ed at the top level: `(readers:=[...]) && (readers:=[...])` on Typesense, `(readers IN [...]) AND (readers IN [...])` on Meilisearch, two `ContainsAny` under `And` on Turbopuffer. On Algolia and on a provided profile (no internal `FiltersWithGroups`), two lists that neither holds still throw `Lomkit\Rest\Exceptions\ConflictingListsException`, naming the sources, the attribute and the engine, and such a list from an instruction answers `422` on `search.instructions.N` (the client chose the instruction). The message does not name the list, but a client can still tell a `422` from a `200` by the values it sends to an instruction: on an engine without groups, an instruction must not take client values for a list that the perimeter or a restriction also restricts. Lists on a single-value attribute intersect; `whereNotIn()` lists add up. A list can be declared on every engine; comparing it (`whereIn()`, `whereNotIn()`) on an engine whose profile does not implement `MatchesStringLists` throws `InvalidEngineQueryException` (`InvalidEngineExtensionException` when an extension compares it), so check `$context->matchesStringLists` before comparing it. Index schema per engine:
  - Algolia: `attributesForFaceting` holds `filterOnly(readers)`.
  - Meilisearch: `filterableAttributes` holds `readers`.
  - Typesense: a collection field `['name' => 'readers', 'type' => 'string[]']`. `whereNotIn()` sends `readers:!=[...]`, checked with Typesense Server 29.0 and 30.1; check an older server before you rely on it.
  - Turbopuffer: a `[]string` attribute. A list is matched with `ContainsAny` and excluded with `NotContainsAny`, following the Turbopuffer filter reference: `whereIn()` sends `['readers', 'ContainsAny', [...]]` and `whereNotIn()` `['readers', 'NotContainsAny', [...]]` in the `filters` option, which the package owns; Scout ANDs them with its own filters in the ranked query and in the count, so the total counts the same rows.
  - The built-in profiles of these four engines implement `MatchesStringLists`; another profile matches lists only when it implements it too (an extension can provide one, see `ProvidesEngineProfiles`). Do not compare a list elsewhere (and `toSearchableArray()` must not send a list to the `database` engine, which turns every key into a column).

### Providing engine profiles (`ProvidesEngineProfiles`)

App: `\Vendor\OpenSearch\OpenSearchExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(OpenSearchExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\EngineProfileContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\ProvidesEngineProfiles;
use Lomkit\Rest\Text\Engine\Profiles\EngineProfile;

final class OpenSearchExtension extends Extension implements ProvidesEngineProfiles
{
    #[\Override]
    public static function name(): string
    {
        return 'opensearch';
    }

    #[\Override]
    public function engineProfile(EngineProfileContext $context): ?EngineProfile
    {
        return $context->engine instanceof OpenSearchEngine ? new OpenSearchProfile($context->engine) : null;
    }
}
```

- Guarantees: a static kind. It receives `$context->resource` and `$context->engine` only, no user; answer without side effects, and `null` for an engine it does not know. The package asks it before its built-in profiles, so it can also replace the profile of a built-in engine. The provided profile goes through the same checks as a built-in one (`ensureUsableBy()`, operators, sorts, page size, window, owned options, string lists).
- `EngineProfile` has the methods of 3.5. Optional interfaces of `Lomkit\Rest\Text\Engine\Profiles` add capabilities, checked with `instanceof`: `MatchesStringLists` (the engine matches lists of strings), `ComparesColumns` (Scout compares conditions with the columns of the model table) and `AppliesRowRestrictions` (the profile runs SQL). A provided profile accepts no `or` and no `nested` filter (a `422`): `FiltersWithGroups` is internal to the built-in profiles. A provided profile that implements `MatchesStringLists` gets its lists through Scout's `whereIn()` and `whereNotIn()`: on Turbopuffer, Scout sends them as `In` and `NotIn`, so a profile that replaces the built-in Turbopuffer one no longer sends `ContainsAny` and `NotContainsAny`, which only the built-in profile adds. `AppliesRowRestrictions::restrictedPage()` receives a `Lomkit\Rest\Text\Engine\RowRestriction` and applies it to the Eloquent query it runs, so `RestrictsQueries` extensions work on that engine without `RestrictsEngineQueries`. It is only called when such a restriction applies; `page()` serves the other searches. A page takes the keys that `restrictedPage()` returns as they are, without reading the restrictions again. A `restrictedPage()` that returns rows (keys or a total above zero) without calling `apply()` throws `InvalidEngineQueryException`; the package checks the call, not that the page came from the restricted query, so run that query.
- Writing a profile: implement `Lomkit\Rest\Text\Engine\Profiles\EngineProfile`. `name()` names the engine in messages. `operators(Field $attribute)` lists the `FilterOperator` cases that the engine compares on that attribute (`EngineOperators::for($attribute)` gives the usual set). `sortKeys()` is the number of sorts the engine takes (`0` refuses `sortable()`, `PHP_INT_MAX` for no limit). `ownedOptions()` lists the Scout options that the profile sets itself, which `handleEngine()` options cannot set. `exactTotal()` tells whether the total of a page is exact; `maxPageSize()` and `window()` bound the page size and the deepest position the engine pages to (`null` when unbounded). `ensureUsableBy(TextTarget $target)` throws when the model cannot be searched there (a missing setting). `page(Builder $builder, ScoutModel $model, int $perPage, int $page)` runs the Scout query and returns a `Lomkit\Rest\Text\Engine\EnginePage`: the keys of the page in engine order and the total (`EnginePage::empty()` for none); the package reads the rows by key. Every key it returns must match the filter that the builder carries: the pages trust the engine, so a hit that the engine adds outside the filter (pinned, promoted or curated hits) is shown; turn such features off in `page()` and list their options in `ownedOptions()`. `reachable(ScoutModel $model)` gives the number of hits the engine lets an action read, `null` when unknown. `literal()` returns the `Lomkit\Rest\Text\Engine\EngineLiteral` that writes a value into an engine filter (`PlainLiteral`, or use the `PlainLiterals` trait; `BacktickLiteral` quotes strings as Typesense does).
- Forbids: two extensions that provide a profile for one engine: `InvalidEngineExtensionException` names both, by name and class, and the engine class; return `null` from one of them for this engine, or add one class to `rest.disabled_extensions`.

### Preparing row checks (`PreparesRowChecks`)

App: `\Vendor\Acl\AccessControlExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(AccessControlExtension::class)`:

```php
use Lomkit\Rest\Authorization\PendingChecks;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\PreparesRowChecks;

final class AccessControlExtension extends Extension implements PreparesRowChecks
{
    public function __construct(private readonly GrantTable $grants) {}

    #[\Override]
    public static function name(): string
    {
        return 'acl';
    }

    #[\Override]
    public function prepareRowChecks(PendingChecks $checks): void
    {
        $this->grants->load($checks->user, $checks->resource::class, $checks->ability, $checks->rows->modelKeys());
    }
}
```

- Guarantees: a request kind. It receives the `PendingChecks` that `prepareAuthorization()` of the resource receives, the same object, after the hook, in name order. `$checks->ability` is the exact string the Gate checks (never the rendered gate key), `$checks->user` the user the policies run for (`null` for a guest, the user of `Rest::search()->as($user)`), and `$checks->rows` only stored, unchanged rows checked alone that no decision of the request or of `authorizationCache()` covers: the same model instances that carry the columns of `AugmentsQueries` and that the policy receives. Rows of one resource class at several levels of a page share a call. It decides nothing and changes none of the rows it receives: the policy runs on every row. Without the hook and without such an extension, a resource does no preparation work.
- Forbids: changing the rows: `InvalidAuthorizationExtensionException` names the extension by its name and its class (`concerns(AccessControlExtension::class)` is `true`). A change is an attribute of a row; a relation loaded before the preparation, at any depth, that is replaced or dropped or whose models are added, removed, replaced or reordered; the settings that decide where and how a row is written (`exists`, table, connection, key name, casts, timestamps); or the list of rows. An attribute is compared strictly with the value the row stores, so `'1'` in place of `1` is a change. Reading an attribute through a cast is not a change, even when the cast stores its object as other text or encrypts it again: for an attribute that a cast has read, the check compares the values the cast reads (decrypted), so `APP_PREVIOUS_KEYS` changes nothing; changing the object that a cast returned is, when Eloquent would store another value. Loading a relation that was not loaded is allowed, on a row or on a related model, also when the hook or another extension loaded it first; it does not render. The check does not read the attributes of related models: leave them as they are. Store what the policies read in a service of the extension, keyed by user and row key: the kind runs zero or more times per request, so it must be idempotent. An exception thrown by it stops the request before any policy of that batch runs.
- The check catches mistakes and is not a sandbox: an extension runs in the process with full access, and the check does not read the attributes of related models.
- The hook itself is not checked: each extension is compared with the rows as the hook and the extensions before it left them (the reference state is taken after the hook), and a relation counts as loaded before the preparation when it was loaded before the hook.

### Versioning row checks (`VersionsRowChecks`)

App: `\Vendor\Acl\GrantVersionsExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(GrantVersionsExtension::class)`:

```php
use Lomkit\Rest\Authorization\RowVersions;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\VersionsRowChecks;

final class GrantVersionsExtension extends Extension implements VersionsRowChecks
{
    public function __construct(private readonly GrantTable $grants) {}

    #[\Override]
    public static function name(): string
    {
        return 'acl';
    }

    #[\Override]
    public function versionRowChecks(RowVersions $versions): void
    {
        $rows = $versions->rows->whereInstanceOf($versions->resource::modelClass());
        $changed = $this->grants->lastChanges($versions->resource::class, $rows->modelKeys());

        foreach ($rows as $row) {
            $versions->add($row, 'grants', $changed[$row->getKey()] ?? 0);
        }
    }
}
```

- Guarantees: a request kind. It receives the `RowVersions` that `versionAuthorization()` of the resource receives, the same object, after the hook, in name order, and only to build the key of a kept decision: a stored row, an ability that `authorizationCache()` lists, the cross-request cache enabled. It runs once per resource class, ability and user for all the rows of one cache read, before the lookup, and the decisions that the policies take after it are written with the same versions. `$versions->ability` is the exact string the Gate checks, `$versions->user` the user the policies run for (`null` for a guest, the user of `Rest::search()->as($user)`), and `$versions->rows` the stored rows whose decision key is being built, also the rows whose decision the cache then holds (never the rows decided earlier in the request): the related row of a link check of `mutate` reaches the extensions of its own resource, with the ability of the check, and in a check that app code makes with `authorizedTo($ability, $model, [$related])` every model is in the `rows` of the resource of the check, so filter them by class. Each version goes under `{name}.{key}` (`acl.grants`) in the key of the decisions on its row, next to the row's `updated_at`, sorted by key, so the hook and the extensions combine in any order. A `DateTimeInterface` version not before the second the request started, or two values for one key of a row, keep no decision on that row in this request. Without the hook and without such an extension, nothing runs and the keys do not change.
- Forbids: a key that is not 1 to 64 letters, digits or underscores starting with a letter, a version for a model that is not in `$versions->rows`, and a change to the rows as `PreparesRowChecks` defines it throw `InvalidAuthorizationExtensionException`, naming the extension by its name and its class (`concerns(GrantVersionsExtension::class)` is `true`). The hook is checked the same way and throws `InvalidResourceException`. It decides nothing: the policy runs on every row whose decision is not kept. It must be idempotent, and an exception thrown by it stops the request before any policy of that batch runs. A version follows the writes that change it: a grant written without updating what the extension reads keeps the old decisions until they expire.

### Adding to the cache context (`ContributesCacheContext`)

App: `\Vendor\Tenancy\TenantExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(TenantExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\CacheContributionContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\ContributesCacheContext;

final class TenantExtension extends Extension implements ContributesCacheContext
{
    public function __construct(private readonly Tenants $tenants, private readonly RuleVersions $rules) {}

    #[\Override]
    public static function name(): string
    {
        return 'tenant';
    }

    #[\Override]
    public function contributeCacheContext(CacheContributionContext $context): void
    {
        $context->put('id', $this->tenants->current()?->id);
        $context->put('rules', $this->rules->fingerprint());
        $context->shorten('view', 60);
    }
}
```

- Guarantees: a request kind (`$context->resource`, `$context->user`), called at most once per resource and acting user per request (read again when the guard or the user changes, as the authorizer), only when the resource keeps a decision or a metric key reads its context. Each item goes under `{name}.{key}`, where `{name}` is what `name()` returns (`tenant.rules`), next to `authorizationCacheContext()`, in the key of every kept decision of the resource and of every metric result that reads it, on the resource and on each resource its `search` reaches, `'global'` scope included: another tenant or rules version never reads a kept decision or result. `shorten()` keeps the smallest duration of the resource and the extensions, and `forget()` keeps no decision of the ability, in any order. Without items, the keys do not change.
- Forbids: adding an ability (an ability that `authorizationCache()` does not list is ignored) and lengthening a duration (a larger value is ignored). It does not change `cacheFor()` of metrics. A key that is not 1 to 64 letters, digits or underscores starting with a letter, a float that is not finite, a duration below 1 second, and a key that `authorizationCacheContext()` returns under the same name throw `InvalidAuthorizationExtensionException`, naming the extension by its name and its class, and the resource.

### Declaring gates (`DeclaresGates`)

App: `\Vendor\Sharing\SharingExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(SharingExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\GatesContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\DeclaresGates;

final class SharingExtension extends Extension implements DeclaresGates
{
    #[\Override]
    public static function name(): string
    {
        return 'share';
    }

    #[\Override]
    public function gates(GatesContext $context): array
    {
        return ['share'];
    }
}
```

- Guarantees: a static kind. It receives the resource class only, no user. Its gates come after those of the resource, in name order, each listed once even when the resource or another extension declares it too. They show in `/details` (`with=gates`), are accepted in `search.gates` at every level of the resource and answered from the policy method (`share($user, $model)`, `authorized_to_share`, renamed in `rest.gates.names`), and the OpenAPI document lists them. A resource that turns its gates off lists none.
- Forbids: what `gates()` of a resource refuses (a name that is not camelCase, `viewAny`, a built-in ability) and a name listed twice by one extension. `InvalidAuthorizationExtensionException` names the extension by its name and its class, and the resource, when the gates are first read.

### Narrowing fields (`NarrowsFields`)

App: `\Vendor\Payroll\SalaryFieldsExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(SalaryFieldsExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\FieldsContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\NarrowsFields;

final class SalaryFieldsExtension extends Extension implements NarrowsFields
{
    public function __construct(private readonly PayrollAccess $access) {}

    #[\Override]
    public static function name(): string
    {
        return 'payroll';
    }

    #[\Override]
    public function appliesTo(string $resource): bool
    {
        return $resource === EmployeeResource::class;
    }

    #[\Override]
    public function narrowFields(FieldsContext $context): void
    {
        if ($this->access->readsSalaries($context->user)) {
            return;
        }

        $context->hide('salary');
        $context->readOnly('grade');
        $context->unsortable('hired_on');
    }
}
```

- Guarantees: it only takes away, in any extension order: each method adds names to a list, and the lists of every extension apply together. It runs once per request and resource, before any write transaction (on `operate`, when the body is validated, also without a `search`, before the action reads any row; the fields of an action are not fields of the resource and are never narrowed), with `$context->user`, the user of the request (`null` for a guest), also under `Rest::search()->as($user)`. A hidden field is gone from filters (nested groups, relation paths, relation groups, include and aggregate filters), sorts (relation sorts too), selects, includes, aggregates, rendered rows at every include level and in morph-to branches, the records read after a write, `/details` (`fields` and `rules`), mutate validation and writes (nested relations too), the searches of actions and metrics, and the grammar of a search engine (`text.engine` in `/details`). A client gets the answer it gets for a field that `fields()` does not declare: same status, same message. The `rules()`, `createRules()` and `updateRules()` keys of a hidden field are dropped. `readOnly()`, `unfilterable()` and `unsortable()` give the field `readonly()`, `filterable(false)` and `sortable(false)`, with the same answers; an unsortable field also leaves `min`, `max`, `avg` and `sum` aggregates and relation sorts, as `sortable(false)` does. The narrowed fields are copies: the declared ones stay as they are. The column of a hidden field (and its `requires()`) is still loaded at every level, also when the client sends `selects`, so policies and gates read the real value: it never renders. With `select_columns` set to `false` every column is loaded anyway.
- Forbids: a name that `fields()` does not declare (`$context->declares()` tells, for a resource whose `fields()` depends on the user), and hiding the model key, the row version of a `versioned()` resource, a `searchable()` field of a SQL text search (the text search would still match it) or a field that `ScoutEngine::perimeter()` or `ScoutEngine::indexAttributes()` declares or names (a `StringListAttribute` is not a field: a field of the same name can be hidden). Reading the fields or the text search of the same resource inside `narrowFields()`. Each throws `Lomkit\Rest\Exceptions\InvalidFieldExtensionException`, which names the extension by its name and the class it is registered with (also when the container builds a subclass), the resource, and the field when there is one; `concerns($class)` tells whether an error is about that class.
- Limits: `readOnly()` on a foreign key, like a declared `readonly()`, blocks the attribute, not the relation: a nested `attach` or `detach` of the relation still writes the key. Restrict the relation (`withoutOperations()`, a policy) to stop it. A search engine matches `search.text` against its index: a hidden value that `toSearchableArray()` indexes still matches, and the row comes back without the value. Keep a hidden value out of the index. Engine restrictions and instructions still filter on every attribute. A visible field derived from a hidden one shows what it derives: `resolveUsing()` and `requires()` of another field still read the hidden column, so hide the derived field too. `defaultOrderBy()` on a hidden column orders the rows by its value, which shows their relative order: order by a visible column. `Rest::search()` narrows for the user given to `as()`, never for the user of the request: in a queued job, a command or a scheduled task pass `as($user)`; `as(null)` narrows as a guest, and a search without `as()` throws `SearchRunException`.
- The OpenAPI document is built without a user and without this kind: it lists the declared fields, also those that an extension hides for some users.
- Out of reach: app code reads any column, so metrics, scopes, instructions, `perimeterQuery()`, `filterUsing()` and `sortUsing()` still use a hidden column; authorize a metric that reads it. Relations are not fields: hiding a foreign key leaves the relation and the key of its rows. Pivot fields belong to the relation and stay. `Rest::search()->page()` returns models; `render()` and `lazy()` return narrowed rows. A hidden field that a create needs (a column without default) makes that create fail in the database: hide only what the user may leave out.

### Adding route middleware (`AddsRouteMiddleware`)

App: `\Vendor\Plans\PlanRoutesExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(PlanRoutesExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\RouteMiddlewareContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AddsRouteMiddleware;
use Lomkit\Rest\Http\Routing\Endpoint;

final class PlanRoutesExtension extends Extension implements AddsRouteMiddleware
{
    #[\Override]
    public static function name(): string
    {
        return 'plans';
    }

    #[\Override]
    public function routeMiddleware(RouteMiddlewareContext $context): array
    {
        return $context->endpoint === Endpoint::Search ? ['throttle:searches'] : [];
    }
}
```

- Guarantees: a static kind. It receives the resource class, the endpoint, the controller and the route name of the endpoint (as `$request->route()->getName()` returns it, with the `name()` of its route groups), no user, once per endpoint when the routes register. Its middleware comes after the package, resource and endpoint middleware and before the middleware of an action or a metric, in extension name order, each middleware once. The routes of the actions and metrics of an endpoint get it too. An `auth` middleware that it adds makes the OpenAPI document list the `401`, and `rest:check` counts the route as authenticated.
- Forbids: anything but non-empty strings (`Lomkit\Rest\Exceptions\InvalidRouteExtensionException`, which names the extension by its name and its registered class, the resource and the endpoint, before any route of the resource is added). It cannot remove a middleware: the kind has no exclusion. The app keeps the last word: `withoutMiddleware()`, `withoutMiddlewareFor()` and the `$withoutMiddleware` of an action also remove the middleware of an extension.
- The middleware is written into the routes when they register. After you add, remove or change an extension, run `php artisan route:cache` again. With Laravel's `WithCachedRoutes` on a test case, every test gets the routes, and the extension middleware, of the first test: a test that configures other extensions extends a base without the trait.
- Use a named limiter (`throttle:searches`): two unnamed `throttle` middleware count each request twice. Route middleware also runs on Precognition requests.
- When the routes register (at boot, so on every request and Artisan command without `route:cache`, or once in `route:cache`), the package keeps only the enabled entries whose class implements this kind, or that are bound in the container, once for all `Rest::resource()` calls and without a user. A class of `rest.disabled_extensions` is skipped, by its exact class: a subclass of a disabled class still adds its middleware. A bound entry of another kind is built first, to learn its kind (a binding can resolve to a subclass that adds this kind); its name is read only when the built extension adds route middleware, and an entry that cannot be built is skipped there. The name of any other entry is never read there, so an invalid entry of another kind does not stop the routes, migrations or `rest:check`: the request that needs the extensions refuses it, and `rest:check` reports it. A bound entry whose constructor throws, and a class of this kind that is invalid (abstract, not an extension, an invalid `name()` or one that throws) or that cannot be built, stop the registration. So does a name that two of the kept classes share, with a message that names those classes: add one of them to `rest.disabled_extensions`, or extend one and override `name()`. A name that a kept class shares with a class of another kind is left to the request, whose message names every class that shares it. A `rest.extensions` value that is not a list stops the registration when one of its values is a class of this kind, and so does a `rest.disabled_extensions` value that is not a list when an entry of this kind is kept, since the routes cannot tell what it disables, both with the error of the request; any other value that is not a list is left to the request and `rest:check`. Keep the constructors of route extensions and bound extensions light. Without such a class no extension is built when routes register.
- A changed extension middleware is not detected in a cached route, unlike the middleware of an action: refresh the cache.

### Refusing writes (`GuardsWrites`)

App: `\Vendor\Plans\WriteQuotaExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(WriteQuotaExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\WriteGuardContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\GuardsWrites;

final class WriteQuotaExtension extends Extension implements GuardsWrites
{
    #[\Override]
    public static function name(): string
    {
        return 'write_quota';
    }

    public function __construct(private readonly WriteQuota $quota) {}

    #[\Override]
    public function guardWrite(WriteGuardContext $context): void
    {
        if ($this->quota->exhausted($context->user)) {
            $context->refuse('The monthly write quota is reached.', 429);
        }
    }
}
```

- Guarantees: a request kind, a veto only. It runs at the head of each write transaction, after the entry checks, the row checks and the confirmation: `mutate` (after the checks of its entries, before `mutatingAll()`), `destroy`, `restore` and `forceDestroy` (before `destroyingAll()` and its twins), and each transaction of an action: each chunk and each row with `ActionTransaction::Row` (after `beforeRow()`), in the request or in the queued worker; each chunk of a `Whole` run inside its single transaction, in the request (a `Whole` action is never queued); with `ActionTransaction::None`, before each `handle()`. A chunk is guarded after the `skipUnauthorized()` filter, with the rows that `handle()` receives. `$context->endpoint` is the `Endpoint`, `$context->user` the user (`null` for a guest, the user of the job in a worker), `$context->entries` the `MutationNode` list of a `mutate`, `$context->rows` a list (never `null`) of copies of the stored rows of the transaction (for an action, the rows of the chunk or of the row, `Whole` included), `$context->action` and `$context->fields` those of an action. `refuse($message, $status = 403, $headers = [])` throws `Lomkit\Rest\Exceptions\WriteRefused`: the transaction rolls back and is not run again, nothing is written, no write event is dispatched, and the client gets `{"message": "..."}` with the status and the headers, such as `$context->refuse('The archive is under maintenance.', 503, ['Retry-After' => '600'])` or a `429` with `Retry-After`. The status is `403`, another client error status from `400` to `499` (`423`, `429`), or `503`. `WriteRefused::$extension` holds the extension name and `$reason` holds the text the client receives; its exception message is the package's own, `The [write_quota] extension refused the write.`, so a text that names a lock is never taken for a deadlock. Extensions run in name order and the first refusal answers. On `mutate`, the extensions are asked once for each resource that the request reaches, the resource of the endpoint first, then the related resources of nested entries in the order of the request: `$context->resource` is that resource, `$context->entries` the nodes of the request that write or link its rows (each with its own `relations`), and `$context->rows` copies of its stored rows, with the rows that a `sync` detaches because its keys leave them out. An extension that applies only to a related resource refuses a nested write too. The link checks of a row that the mutation creates (the `attach` or `detach` ability of a relation, when its parent or its related row is created) need the key of that row, so they run later, when it is written: the guard is asked before them, and its refusal answers before their `403`. It never runs under Precognition, which stops before the controller.
- Forbids: side effects. A deadlock retry (`rest.transactions.attempts`) runs it again with a new context, so it reads and decides: it writes nothing, counts nothing and calls no service that does. Saving a row: the rows are copies that the package never saves, but `save()` on a copy writes it, inside the transaction. `409`, `422` and `428` throw `Lomkit\Rest\Exceptions\InvalidWriteExtensionException`, which names the extension by its name and its registered class, the resource and the endpoint, and `concerns($class)` tells whether it is about that class: the package answers them with another body (conflicts, validation errors, confirmations), so refuse with `423` or `429`. A status outside 400 to 499 other than `503` throws it too. The rows are copies of the stored rows and can hold the columns of the fields that `NarrowsFields` hides: keep them out of what the extension sends elsewhere.
- An action that commits each chunk or row keeps the transactions committed before a refusal, as with any failure. With `ActionTransaction::None`, the `handle()` calls that ran before a refusal stay written. With `ActionTransaction::Row`, `beforeRow()` runs before the guard, outside the transaction: a refusal does not undo it. A queued action is guarded in the request for each chunk, with the user of the request, and its jobs are queued only once every chunk passed, after `operated()` (a `BatchableAction` dispatches its batch at the end, as without extensions): a refusal answers the client and queues nothing. Each job is guarded again in the worker, where a refusal fails the job at once, whatever its `$tries` (Laravel does not report it: read `failed_jobs`). With the `sync` driver, a refusal in the job reaches the client; the `deferred` and `background` drivers run the job after the response, so a refusal there fails it as in a worker.

### Observing writes (`ObservesWrites`)

App: `\Vendor\History\WriteHistoryExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(WriteHistoryExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\WriteObservationContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\ObservesWrites;

final class WriteHistoryExtension extends Extension implements ObservesWrites
{
    #[\Override]
    public static function name(): string
    {
        return 'history';
    }

    public function __construct(private readonly HistoryStore $history) {}

    #[\Override]
    public function observeWrite(WriteObservationContext $context): void
    {
        $this->history->record($context->resource::class, $context->endpoint->value, $context->user?->getAuthIdentifier(), $context->operations ?? []);
    }
}
```

- Guarantees: a request kind, a notification only. It runs once after the commit of each write transaction, never for an attempt that a deadlock rolled back and never for a write that fails later in the same transaction. It waits for the transactions of the resource's connection: inside a transaction of your app on that connection it waits for that commit and is dropped on its rollback; a transaction open on another connection does not delay it. When the container's `db.transactions` differs from the connection's transactions manager (an Octane app whose warm list leaves it out), the notification is deferred through `Connection::afterCommit()`, which attaches it to the last pending transaction of that manager, on any connection: a transaction on another connection opened after the app's transaction can then release or keep it. `mutate`: `$context->operations` (the `operations` of the response) and `$context->written`, a `Lomkit\Rest\Mutations\WrittenRow` list, one per written row (`resource`, `entry`, the `MutationNode` with `operation`, `attributes` and `pivot`, and a copy of the `model`). `destroy`, `restore`, `forceDestroy`: `$context->rows`. An action: `$context->action`, `$context->fields`, `$context->impacted` and `$context->rows` of each committed transaction (each chunk, each row; `Whole` once, with `rows` `null`; `None` after each `handle()`), so the chunks committed before a later failure are notified. A queued action notifies nothing in the request: each job notifies in the worker after its commit, with the user of the job. An exception is reported with `report()`, the next extension still runs and the response does not change. Extensions run in name order. On `mutate`, the extensions are notified once for each resource that the request wrote, the resource of the endpoint first: `$context->resource` is that resource, `$context->written` its rows only, and `$context->operations` is the same in each notification. The rows that a `sync` detaches come with the `sync` entry too: their keys are not in its `key`. An extension that applies only to a related resource is notified of a nested write too. With no applicable extension, nothing is scheduled.
- Forbids: changing what was written. The models are copies that the package never saves, but `save()` on a copy writes it; a write of the extension runs after the commit, outside the transaction of the package. The copies can hold columns that the response does not render, the columns of the fields that `NarrowsFields` hides included: keep them out of what the extension sends elsewhere.

### Observing reads (`ObservesReads`)

App: `\Vendor\Plans\ReadUsageExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(ReadUsageExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\ReadObservationContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\ObservesReads;

final class ReadUsageExtension extends Extension implements ObservesReads
{
    #[\Override]
    public static function name(): string
    {
        return 'usage';
    }

    public function __construct(private readonly UsageMeter $usage) {}

    #[\Override]
    public function observeRead(ReadObservationContext $context): void
    {
        $this->usage->add($context->user, $context->endpoint->value, count($context->rows ?? []));
    }
}
```

- Guarantees: a request kind, read only, after the result is computed. Search (HTTP): `$context->rows` copies of the rows of the page with their includes, `$context->total`, `$context->page`, `$context->perPage`, after `searched()` and the meta; reading a column that the page did not load throws `MissingColumnException`, as in `searched()`. Metric, computed or read from the cache: `$context->metric` and `$context->result`, the result as arrays. `/details`: `$context->details`, the `data` of the response as arrays, after `described()`. `$context->rows` is a list for a search (`[]` for an empty page); `rows`, `total`, `page` and `perPage` are `null` for a metric and `/details`, `metric` and `result` are `null` except for a metric, and `details` except for `/details`. The context is read-only and the models are copies: a change never reaches the response, and the package never saves them. `appliesTo()` is asked with the resource of the endpoint: the included rows of other resources come with the rows of the page and do not notify the extensions of their resources. Only the HTTP endpoints notify: `Rest::search()` notifies nothing, whether through `page()`, `render()` or `lazy()`, since the code of your app that calls it observes its own calls. On a search engine page, the rows can hold a row that the `RestrictsQueries` restrictions would exclude while the index still matches it, since the engine is the proof. Its exceptions reach the caller. Extensions run in name order, each with its own copies.
- Forbids: writes and slow calls on every read: it runs in the request. The rows can hold columns that the response does not render (`alwaysSelect()`, `AugmentsQueries` columns, and the columns of the fields that `NarrowsFields` hides, loaded for the policies): keep them out of what the extension sends elsewhere.

### Adding search meta (`AddsSearchMeta`)

App: `\Vendor\Plans\QuotaExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(QuotaExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\SearchMetaContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AddsSearchMeta;

final class QuotaExtension extends Extension implements AddsSearchMeta
{
    #[\Override]
    public static function name(): string
    {
        return 'quota';
    }

    public function __construct(private readonly ReadQuota $quota) {}

    #[\Override]
    public function searchMeta(SearchMetaContext $context): array
    {
        return ['remaining' => $this->quota->remaining($context->user)];
    }
}
```

- Guarantees: a request kind. The keys render under `meta.quota` of the search page, an object (`{}` when the array is empty), after the `create` gate, the `searchMeta()` keys of the resource and `instructions`, extensions in name order. It runs on the received page, after `searched()` and `searchMeta()` of the resource, on the database and on a search engine, for HTTP searches and `Rest::search()->page()` and `render()`, not `lazy()` nor the includes: `$context->rows` are copies of the rows of the page, then `$context->total`, `$context->page`, `$context->perPage`, `$context->search` (the `SearchContext` that `searchMeta()` of the resource receives), `$context->resource` and `$context->user`, `null` for a guest. Reading a column that the search did not load throws `MissingColumnException`, as in `searched()`. On a search engine page, the rows can hold a row that the `RestrictsQueries` restrictions would exclude while the index still matches it, since the engine is the proof. The values may be null, booleans, integers, finite floats, strings, arrays, `stdClass`, backed enums and `JsonSerializable` objects (a date renders as JSON), but not a model, an Eloquent collection or a `JsonResource` of a model (a `ResourceCollection` too; one inside a plain collection, a paginator or what the `jsonSerialize()` of another value returns, such as a `Fluent` or a DTO, is refused too: their items and that result are checked), which would render every visible attribute past the fields of the resource: return the values the client needs.
- Forbids: a name equal to `rest.gates.key` or `instructions`, a `searchMeta()` key of the resource equal to the name of the extension, and a value that JSON cannot encode (another object, a model, an Eloquent collection or a `JsonResource`, a `ResourceCollection` too, also inside a collection, a paginator or a `jsonSerialize()` result, a pure enum, a float that is not finite, a string or key that is not UTF-8, an object that holds itself, a value nested deeper than 256 levels, a `jsonSerialize()` result that JSON refuses). Each throws `Lomkit\Rest\Exceptions\InvalidMetaExtensionException`, which names the extension by its name and its registered class and the resource, and `concerns(QuotaExtension::class)` is `true`. A name taken by the package or by a key of the resource is settled with another `name()`: the package returns another one, or the app lists a subclass that overrides `name()` in `rest.extensions` and the package class in `rest.disabled_extensions`. `rest:check` reports a name equal to `rest.gates.key` or `instructions` for each resource that the checked controllers reach, under `extension checks`. Slow calls: it runs on every search page. The rows can hold columns that the response does not render (`alwaysSelect()`, the columns of `AugmentsQueries` extensions, and the columns of the fields that `NarrowsFields` hides, loaded for the policies): keep them out of the meta, which the client receives.

### Adding details meta (`AddsDetailsMeta`)

App: `\Vendor\Flags\FeaturesExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(FeaturesExtension::class)`:

```php
use Lomkit\Rest\Extensions\Contexts\DetailsMetaContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AddsDetailsMeta;

final class FeaturesExtension extends Extension implements AddsDetailsMeta
{
    #[\Override]
    public static function name(): string
    {
        return 'features';
    }

    public function __construct(private readonly FeatureFlags $flags) {}

    #[\Override]
    public function detailsMeta(DetailsMetaContext $context): array
    {
        return ['beta' => $this->flags->enabled($context->user)];
    }
}
```

- Guarantees: a request kind. The keys render under `meta.features` of `/details`, an object, after the `detailsMeta()` keys of the resource, extensions in name order, for the user of the request (`$context->user`, `null` for a guest). `json_encode($resource)` holds them too, for the user of the context of the resource (`null` in the console). `described()` and the `ObservesReads` extensions receive the details with them.
- Forbids: a `detailsMeta()` key of the resource equal to the name of the extension, and a value that JSON cannot encode, as for `AddsSearchMeta`. Each throws `InvalidMetaExtensionException`, which names the extension by its name and its registered class and the resource.

### Documenting an extension (`DocumentsExtension`)

App: `\Vendor\Plans\QuotaExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(QuotaExtension::class)`: the class that adds the meta and refuses the writes documents both:

```php
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Lomkit\Rest\Extensions\Contexts\MetaDocumentationContext;
use Lomkit\Rest\Extensions\Contexts\OperationDocumentationContext;
use Lomkit\Rest\Extensions\Contexts\SearchMetaContext;
use Lomkit\Rest\Extensions\Contexts\WriteGuardContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\AddsSearchMeta;
use Lomkit\Rest\Extensions\Kinds\DocumentsExtension;
use Lomkit\Rest\Extensions\Kinds\GuardsWrites;
use Lomkit\Rest\Http\Routing\Endpoint;

final class QuotaExtension extends Extension implements AddsSearchMeta, DocumentsExtension, GuardsWrites
{
    #[\Override]
    public static function name(): string
    {
        return 'quota';
    }

    public function __construct(private readonly ReadQuota $quota) {}

    #[\Override]
    public function searchMeta(SearchMetaContext $context): array
    {
        return ['remaining' => $this->quota->remaining($context->user)];
    }

    #[\Override]
    public function guardWrite(WriteGuardContext $context): void
    {
        if ($context->endpoint === Endpoint::Mutate && $this->quota->remaining($context->user) === 0) {
            $context->refuse('The monthly quota is reached.', 429);
        }
    }

    #[\Override]
    public function documentOperation(OperationDocumentationContext $context): void
    {
        if ($context->endpoint !== Endpoint::Mutate) {
            return;
        }

        $message = new ObjectType;
        $message->addProperty('message', new StringType);
        $message->setRequired(['message']);
        $context->response(429, 'Exceeded', 'The monthly quota is reached', $message);
    }

    #[\Override]
    public function documentMeta(MetaDocumentationContext $context): void
    {
        $meta = new ObjectType;
        $meta->addProperty('remaining', new IntegerType);
        $context->searchMeta($meta);
    }
}
```

- Guarantees: a static kind with two methods, one per moment of the document, run only when Scramble builds it. Neither receives a user. `documentOperation()` runs at the end of each operation, after the responses of the package: `$context->resource` (the class), `$context->endpoint`, `$context->declaration` (the action or metric of the operation, else `null`) and `$context->authenticates`. `response()` adds the shared response component `{name}.{Name}` (`quota.Exceeded`) to the operation, and `$context->documents(429)` tells whether the operation already has that status. The responses stay sorted by status, so the document is the same in any extension order. One component name holds one status and one content: the same name with another status, description or body throws `InvalidDocumentationException`, and so does a body changed after `response()` received it (pass a new object for each body); the same content on several operations is one component. `documentMeta()` gives the schema of the meta of the extension with `searchMeta()` and `detailsMeta()`; it may run several times per document, so it only declares. Each extension that adds meta is one required property of the meta schema (its key always renders, `{}` when empty), typed by that schema (described `Added by the [quota] extension ...` when it has no description), or an open object without one. The `meta` of a page whose resource does not override `searchMeta()` stays closed to other keys. The document does not change without such an extension.
- Forbids: a status that the operation already has, from the package (`200`, `401`, `403`, `404`, `409`, `422`, `428` where they apply) or from another extension, a status outside 400 to 599, a response name that is not letters and digits starting with a letter, a search meta schema of an extension that does not implement `AddsSearchMeta`, and a details meta schema of an extension that does not implement `AddsDetailsMeta` (each meta on its own: an extension that adds only search meta cannot document details meta). Each throws `Lomkit\Rest\Exceptions\InvalidDocumentationExtensionException`, which names the extension by its name and its registered class, and `concerns($class)` tells whether it is about that class. A `GuardsWrites` refusal with `403` already matches `RestForbidden`. A refusal never answers `409`, `422` or `428`: `refuse()` rejects them, and the package documents them with their own bodies (`RestConflict`, `RestValidationFailed`, `RestConfirmationRequired`), so document a refusal under its own status (`423`, `429`, `503`).

### Checking resources (`ChecksResources`)

App: `\Vendor\Tenancy\TenantColumnExtension::class` in the `rest.extensions` list.

Package, which registers the class alone with `Rest::registerExtension(TenantColumnExtension::class)`:

```php
use Illuminate\Support\Facades\Schema;
use Lomkit\Rest\Extensions\Contexts\ResourceCheckContext;
use Lomkit\Rest\Extensions\Extension;
use Lomkit\Rest\Extensions\Kinds\ChecksResources;

final class TenantColumnExtension extends Extension implements ChecksResources
{
    #[\Override]
    public static function name(): string
    {
        return 'tenant_columns';
    }

    #[\Override]
    public function checkResource(ResourceCheckContext $context): void
    {
        $table = $context->resource::newModel()->getTable();

        if (! Schema::hasColumn($table, 'tenant_id')) {
            $context->problem("the {$table} table has no tenant_id column.");
        }
    }
}
```

- Guarantees: a static kind, console only: `rest:check` runs it once per extension and per resource that the checked controllers reach, directly or through their relations, extensions in name order, with `$context->resource`, the resource instance built in the context of `rest:check` (call `text()`, `fields()` or `relations()` on it; `$context->resource::class` is its class). A resource that cannot be built is one `declarations` problem that names its class, the relations that reach it and the error: no check runs on it, and the other resources are still checked. `$context->problem()` reports a problem that names the extension (its name and its registered class) and the resource, and fails `rest:check`. An exception thrown by a check is a problem that names the extension and the resource, after the problems it reported, and so is an exception thrown by `appliesTo()`; the other checks still run. The problems show under `extension checks` (printed when a check ran or reported a problem) and under the `extension_checks` key of `--json` (`checked`, a list of `{extension, resource}`, and `problems`). The checks do not run when the extension list cannot be built: the `extensions` section reports it.
- Forbids: writes, and checks that read the request or a user. The package cannot check that `toSearchableArray()` or the index settings hold the attributes that an extension declares: a check of the extension can.

### Serving older API versions (`ApiVersions`)

The package ships one extension: `Lomkit\Rest\ApiVersions\ApiVersions`. Listed in `rest.extensions`, it lets a request ask for an older shape of the API, and each change between that shape and the current one translates its request on the way in and its response on the way out. Without it in the list, nothing below runs and `rest.api_versions` is not read.

```php
// config/rest.php
'extensions' => [\Lomkit\Rest\ApiVersions\ApiVersions::class],

'api_versions' => [
    'header' => 'Api-Version',
    'route_parameter' => null,
    'default' => null,
    'versions' => [
        '2026-01-01' => [],
        '2026-06-01' => [\App\Rest\Versions\SelectsWereFields::class],
    ],
],
```

```php
use Lomkit\Rest\ApiVersions\ApiVersionChange;
use Lomkit\Rest\ApiVersions\ApiVersionContext;
use Lomkit\Rest\Http\Routing\Endpoint;

final class SelectsWereFields extends ApiVersionChange
{
    #[\Override]
    public function description(): string
    {
        return 'search.fields is now search.selects';
    }

    #[\Override]
    public function endpoints(): array
    {
        return [Endpoint::Search];
    }

    #[\Override]
    public function request(array $body, ApiVersionContext $context): array
    {
        if (isset($body['search']['fields'])) {
            $body['search']['selects'] = $body['search']['fields'];
            unset($body['search']['fields']);
        }

        return $body;
    }
}
```

- Versions: each key of `versions` names a version, oldest first, and lists the `ApiVersionChange` classes that it introduced. The last key is the current shape. Any string that PHP does not cast to an integer names a version, such as a date or `v2`; `1` or `2026` throw. The order of the list is the order of the versions.
- Choosing a version: the `header` (`Api-Version` by default), or the route parameter named by `route_parameter`, such as `version` for routes registered under `Route::prefix('{version}')->where(['version' => '\d{4}-\d{2}-\d{2}'])`, in which case the header is not read, a route without the parameter gets `default`, and the parameter is removed from the route before the controller runs. A request that names no version gets `default`, or the oldest version when `default` is `null`, so adding a version does not change which version such a request resolves to. Set `default` to move them forward once they all can. An unknown version answers `400` with `{"message": "The API version X is not supported.", "versions": [...]}`. The resolved version is sent back in the same header, and in header mode the response carries `Vary` on it.
- Translation: a request of version V runs `request()` of each change of the later versions, oldest first, on the JSON body, or on the query of `details` and batch requests, before the request is authorized and validated: the package checks the translated body as any other. Its response runs their `response()`, newest first, on the JSON body, with the status in `$context->status`: errors that the package renders (`422`, `403`, `409`, `428`) are translated too. `endpoints()` (every endpoint by default, as `Endpoint` cases or their names) and `appliesTo($resource)` (every resource by default) narrow a change. A request of the current version runs no change.
- A change returns the translated body. `$context->request` is the live request: a change must not modify it.
- `ApiVersions` is applied after the extensions listed before it and after the middleware of the route: list it first in `rest.extensions`. A GET rewrite replaces the query parameters, not the query string of the URL, the query of a POST request is not translated, and a GET request that also carries a JSON body reads that body before the translated query.
- `ApiVersionContext` holds `resource` (the class), `endpoint`, `version`, the `request` and the response `status` (`null` for `request()`). A change reads only this context and the JSON, so it does not depend on how the package builds the body.
- A response that no change altered is sent as the package rendered it. A response that a change altered is encoded again with its encoding options and `JSON_PRESERVE_ZERO_FRACTION`; `response()` receives an empty JSON object, or one whose keys are `0`, `1`, `2`…, as a `stdClass`, so it stays an object wherever a change moves it.
- `Lomkit\Rest\ApiVersions\ApiVersionResolved` is dispatched once per request with `version`, `requested` (whether the request named it), `resource` and `endpoint`, and can be queued: count it to see which versions are still in use before removing one.
- Not translated: the responses of middleware that runs before the extension middleware (`auth`, `throttle`, `can`), the `Precognition-Validate-Only` header, a route whose `withoutMiddleware()` removes the extension middleware, and `Rest::search()` or queued actions, which do not go through HTTP. A configuration error (`default` that is not a version, an empty `versions`, a class that does not extend `ApiVersionChange`) throws `Lomkit\Rest\Exceptions\InvalidConfigException` on the first request.

## Artisan commands shipped by the package

- `rest:resource {Name} --model=Model` — generate a Resource. Without `--model`, the model is guessed from the name (`PostResource` → `App\Models\Post`) when that class exists; otherwise the `$model` line is left out and the command warns.
- `rest:resource {Name} --model=Model --generate` (`-G`) — read the model's table and declare one field per column: the key as `ID::make(<key name>)`, the type from the cast or the column type (`Enum` for a backed enum cast, `Json` for JSON casts, `AsFluent`, `AsVector` and `json` or `jsonb` columns (on SQLite, a `json` column is text unless the connection sets `use_native_json`, and a `jsonb` column unless it sets `use_native_jsonb`, so `Text` without a JSON cast), unknown types as `Text` with a note), `nullable()` for nullable columns, `readonly()` for timestamps and auto-increment or generated columns, `writeOnly()` for `$hidden` columns (a hidden column the model does not let fill is left out with a note, and so are `remember_token`, or the `getRememberTokenName()` of an `Authenticatable` model, `two_factor_secret`, `two_factor_recovery_codes` and `two_factor_confirmed_at`), `filterable(false)` and `sortable(false)` for the other columns with an `encrypted` cast, `rules('max:N')` when MySQL or PostgreSQL report a string length, and `creationRules('required')` plus `Rule::unique(Model::class, 'column')` for required and uniquely indexed columns, with `updateRules(Contextual::rule(fn (MutationContext $mutation) => Rule::unique(Model::class, 'column')->ignore($mutation->key)))` on a unique column other than the key (the key name follows `$mutation->key` when it is not `id`). It also declares the relations: each public model method with a declared Eloquent relation return type (`BelongsTo`, `HasOne`, `HasMany`, `BelongsToMany`, `MorphOne`, `MorphMany`, `MorphToMany`, `morphedByMany()` as `MorphedByMany`, `HasOneThrough`, `HasManyThrough`) whose related model has a resource under `app/Rest/Resources` (or is the model itself), e.g. `BelongsTo::make('author', UserResource::class)->requiredOnCreation()` with `author_id` made `readonly()`, `->withoutOperations(MutationOperation::Detach)` when the column that a detach sets to null does not accept null (the foreign key of a `BelongsTo` in the model table, the foreign key or morph type of a `HasOne`, `HasMany`, `MorphOne` or `MorphMany` in the related table), and `pivotFields([...])` typed from the pivot table for `withPivot()` columns and `withTimestamps()` (pivot timestamps `readonly()`; a declared column missing from the pivot table is left out with a note). Relations to a model without a resource, and `MorphTo`, are skipped; the `MorphTo` note prints `MorphTo::make('<name>', [...])` with the resources of the morph map whose model points back to it (a `morphOne()`, `morphMany()` or `morphToMany()` with the same morph name), and no example without one. It prints `PostResource ... 8 fields, 1 relation`, one `Skipped:` line per relation not generated (with the `rest:resource` command to run first for a missing resource) and one `Note:` line per column to review. It exits 1 before writing anything when the model is missing, is not a model or cannot be instantiated (an abstract model), or its table is missing; rerun with `--generate --force` to regenerate an existing resource. Interactively, without the flag, it asks `Generate the fields and relations from the <table> table?` (default yes) when the table exists; with `-n` and no flag the resource declares only the key. Review the generated fields before exposing the resource.
- `rest:controller {Name} --resource=ResourceClass` — generate a Controller. Without `--resource`, the resource is guessed the same way (`PostsController` → `PostResource`); otherwise the `$resource` line is left out and the command warns. Set `$resource` before you register the controller with `Rest::resource()`: a controller without it stops the route files and every Artisan command, the generators included.
- `rest:base-resource` / `rest:base-controller` — generate the empty abstract base classes `app/Rest/Resources/Resource.php` and `app/Rest/Controllers/Controller.php` that all your resources/controllers should extend. `rest:resource` and `rest:controller` create them when they are missing. Override the `*Query` hooks in the base resource to constrain every resource.
- `rest:action {Name}` — scaffold an Action in `app/Rest/Actions`; list the class in `actions()` (`CloseTickets::class`).
- `rest:instruction {Name}` — scaffold an Instruction.
- `rest:metric {Name} --type=value|trend|partition|progress|table|custom --group-by=field` — scaffold a metric in `app/Rest/Metrics`: `value` (`$this->count($query)`), `trend` (`$this->countByDays($query)` by `created_at`, ranges 7, 30 and 90 days), `partition` (`$this->count($query, '<field>')`), `progress` (`$this->count($query, target: 100)`), `table` (`$this->rows($query, '<field>', ['count' => TableColumn::count()])`), or `custom` (extends `Metric`, `type()` is the class name in kebab case, `calculate()` returns a `ValueResult` to replace with your own result). `--group-by` is required for `partition` and `table` and ignored, with a warning, by the others. Interactively it asks for the type, then for the field; with `-n` and no `--type` it writes a `value` metric. List the class in `metrics()` (`OrdersByStatus::class`).
- `rest:response {Name}` — scaffold a custom Response class.
- `rest:policy {Name} --model=Model` — generate a policy that allows every ability in `app/Policies`: `viewAny`, `view`, `create`, `update` and `delete` (plus `restore` and `forceDelete` with `SoftDeletes`) return `true`. Edit it before production. The user parameter is typed with the model of the default guard's user provider. Without `--model`, the model is guessed from the name (`PostPolicy` → `App\Models\Post`). A model that Gate already maps to another policy keeps it: nothing is written, and with `--force` the file is written but Gate still uses the other policy until you register the new one with `Gate::policy()`.
- `rest:quick-start --model=Post --model=Tag` — for each model, write the resource from its table (as `--generate`), the controller and, when Gate finds no policy, a policy that allows every ability, then append `Rest::resource('posts', PostsController::class)->middleware('auth:sanctum')` to `routes/api.php` once per controller (`auth:<guard>` with `--guard=<guard>`). Related models that are not chosen are skipped. Interactively it asks for the models, and for the guard when an install is needed and `--guard` is not passed, `--install-api` included; with `-n`, `--model` is required, the guard is `sanctum` unless `--guard` is passed, and `--install-api` is required when `routes/api.php` is missing, or when the run adds routes and the package of the guard (Laravel Sanctum or Laravel Passport) is missing. It ends with a check in a fresh process (routes authenticated, a policy found per model) and exits 1 when blocked. Existing files are reported as `kept`, so a rerun changes nothing.
- `rest:check` — check the resources that the routes reach, and exit 1 on any problem (run it in CI). Without arguments it checks every controller that a route uses; `rest:check PostsController` checks the named controllers. It reports each route without an authentication middleware or with an undefined guard, each controller model without a policy, each resource that these controllers reach, directly or through their relations, that cannot be built (one `declarations` problem per class, `... cannot be built (reached through TripResource [country]), so no other check reads it: ...`, that names the relations that reach it and the error; the other checks skip it), each action or metric of these controllers, and each instruction of their resources or of a resource their relations reach (an include reads them), extension instructions included, that throws when it is built, and each instruction key that two instructions of a resource take (it builds every one: `declarations ... 4 actions, 2 metrics, 3 instructions built`; each problem names its resource), each resource reached by these controllers, or through their relations, that does not override `perimeterQuery()` (`every row is visible to users who pass viewAny`, or `only the extensions [tenant] restrict its rows` when `RestrictsQueries` extensions restrict it, or the problem of a `RestrictsQueries` extension whose `appliesTo()` throws for it, which names the extension: a plain `RestrictsQueries` extension does not stand for `perimeterQuery()`, so mark the resource `#[WithoutPerimeter]` when the rows that the extensions leave are meant for every user who passes `viewAny`; a resource that an applicable `ProvidesPerimeter` extension restricts passes, with a `... perimeter from acl` line and a `with a perimeter from extensions` count, until that extension is disabled or leaves it out in the environment of the check), each resource searched through a search engine (a `ScoutEngine` or another `EngineTextSearch`) that a `RestrictsQueries` extension restricts without `RestrictsEngineQueries`, unless the profile of the engine applies SQL restrictions (the Scout `database`, `collection` and `null` drivers, or a profile that implements `AppliesRowRestrictions`), also when the engine cannot be resolved (this check reads the Scout driver of the environment it runs in: run it in CI with the driver of production, `SCOUT_DRIVER`), and each action on the `Search` or `Resources` target whose `authorizeEach()` returns null, and each relation that accepts `detach` while its foreign key or morph type does not accept null (`... accepts detach on its [team] relation, but tickets.team_id does not accept null`: add `->withoutOperations(MutationOperation::Detach)` or make the column nullable). This check reads the database schema (`Schema::getColumns()`): a relation whose table does not exist yet is listed as skipped (`... [country] ... skipped, no trips table`), and a schema that cannot be read is a problem that names the table and the connection. Mark a resource whose rows are meant for every user who passes `viewAny` (countries, currencies) with `#[\Lomkit\Rest\Attributes\WithoutPerimeter]`: it is listed as such, not as a problem, and a subclass inherits the attribute; a parent resource of the application that overrides `perimeterQuery()` counts for its subclasses. An action that only reads returns `'view'` from `authorizeEach()`. `--json` prints `routes`, `policies`, `problems` (routes and policies), `search`, `declarations` (`actions`, `metrics` and `instructions` built, `problems`), `rows` (`perimeter`, `without_perimeter`, `problems`, `restricted`, the `{resource, extensions}` of each resource that `RestrictsQueries` extensions restrict, also printed as `... restricted by acl, tenant` lines, and `extension_perimeter`, the `{resource, extensions}` of each resource whose perimeter `ProvidesPerimeter` extensions provide, with these extensions only), `actions` (`checked`, `problems`), `relations` (`detachable`, the other relations that accept `detach`, `skipped`, with their `table`, and `problems`), `extensions` (`registered`, each with its `name`, `null` for a disabled class, `class`, `origin` and `disabled`, `problems` and `notes`), and `extension_checks` (`checked` and `problems`: the checks of the `ChecksResources` extensions on each reached resource, printed under `extension checks` when one ran or reported a problem). It also lists the extensions (name, class, origin and disabled state), builds each enabled one and reports each entry it refuses, each pair of classes with one name and each class that cannot be built; the other extensions are still listed and built. A `disabled_extensions` entry that disables nothing is noted, without failing.
- The generators keep an existing class unless `--force` (`-f`) is passed, and read the published `stubs/rest.<name>.stub` before the package stubs. Stubs published under 2.x generate untyped properties, which are a fatal error in 3.x: delete them, or publish them again with `php artisan stub:publish --force`.

## Working conventions and gotchas

- **Don't write custom controller methods.** If you find yourself wanting to, the right tool is almost always an `Action` (mutation) or an `Instruction` (query). Falling back to a plain Laravel controller bypasses the package's authorization layer.
- **Whitelist by declaration.** Adding a column to the table doesn't expose it — it must be in `fields()`. Same for scopes, relations, actions, instructions.
- **A search loads only the columns it returns.** A gate's policy, a `resolveUsing()`, `map()` or `searched()` that reads another column throws `Lomkit\Rest\Exceptions\MissingColumnException` (a `500` naming the resource, the column and the model); an observer or another accessor gets `null` (a `MissingAttributeException` with `Model::preventAccessingMissingAttributes()`): list the column in `alwaysSelect()` or in the field's `requires()`, or set `rest.search.select_columns` to `false`. Actions, `destroy`, `restore`, `forceDestroy` and mutation lookups still load every column. A `select()` in a scope or an instruction is kept and the search adds its columns, but a `<table>.*` in it (also the one of `$withCount`) is replaced by them; a `select()` in a global scope runs after the search and replaces them.
- **Relation classes are the package's, not Eloquent's.** Use `Lomkit\Rest\Relations\HasMany` (not `Illuminate\Database\Eloquent\Relations\HasMany`), pass `::make('name', TargetResource::class)`, and target the **Resource**, not the model.
- **Soft deletes are opt-in at the route.** Even if the model uses `SoftDeletes`, `restore` / `force` routes only register when `->withSoftDeletes()` is chained onto `Rest::resource(...)`.
- **Don't bypass policies by overriding `isAuthorizingEnabled()`** — write the policy. The package expects every policy to run, including `viewAny`, `replicate`, and the link abilities that relations declare.
- **`mutate` is one batch but per-item-authorized.** A single denied item fails the whole batch.
- **`includes` nest up to `rest.limits.depths.includes` levels** (default `3`) — each include accepts `relation`/`alias`/`filters`/`sorts`/`scopes`/`instructions`/`aggregates`/`selects`/`gates`/`limit` and its own `includes`; `page`, `text` and `trashed` are a `422`, and so are `limit` and `sorts` on a `BelongsTo` or `MorphTo` include. Without `limit`, an include returns at most `$includeLimit` rows (`10`) per parent row. A row of a level with a to-many include lists under `@more` the includes that have more rows. Each relation of a dotted include counts as one level. A deeper `includes` is a `422`, `The search.includes.0.includes.0.includes.0.includes field is prohibited.`, and a dotted include that goes deeper gives `The search.includes.0.relation field goes deeper than the limit of 3 include levels.`; raise the config value to go deeper.
- **`=` or `!=` with `null` is a `422`.** Filter the rows without a value with `{"field": "summary", "operator": "is null"}`, on a `nullable()` field only.
- **Action `fields` payload is an array of `{name, value}` pairs**, not an object — easy mistake: an object keyed by name is a `422`, `The fields field must be a list.` The same goes for instruction `fields`.
- **One validator per request.** A package request turns its payload into rules on explicit keys, then validates them in one pass, so `withValidator()` and `after()` on a request subclass run once and see every error. Every payload is parsed into rules on explicit keys (`search.filters.0.field`, `fields.0.name`, `mutate.0.attributes.name`), and `SearchRequest::payload()`, `OperateRequest::payload()` and `MutateRequest::payload()` return it as typed nodes (`Lomkit\Rest\Search\SearchNode`, `Lomkit\Rest\Actions\OperationNode`, a list of `Lomkit\Rest\Mutations\MutationNode`) once the request passed validation. An override of `rules()` or `passedValidation()` must call the parent, and a rule that it adds for a parsed key after `...parent::rules()` adds to the package rules of that key and runs after them. Laravel expands the wildcard rules of `rules()` (`mutate.*.attributes.name`) and of the resource rules, wherever the override writes them. A list over its `rest.limits.sizes` value gets one `422` on its own key, and the package reads, checks and validates nothing under it; a wildcard rule of `rules()` with more than one `*` (`mutate.*.relations.products.*.attributes.name`) still runs on the entries of a nested list over its limit. The package has no rule nodes any more: the `rules()` of a request hold Laravel rules only. The `label()` and `messages()` of fields are added under the request's `attributes()` and `messages()`, which still come first for a key or a key pattern. To adjust the validator, use `withValidator()` or override `createDefaultValidator()` and call the parent: a request that defines `validator()` must build it from `validationData()` and `validationRules()`, and loses the labels, messages and names that the package gives to keys. Overrides of `validationData()`, `validationRules()`, `createDefaultValidator()` and `shouldValidatePrecognitiveAttribute()` must keep the parent's return types.
- **Scope `parameters` are positional.** They bind to the scope's fields in declared order, so reordering a scope's fields changes what clients must send. Only model local scopes run: `withTrashed`, `latest` and other Builder methods or macros cannot be called as scopes.
- **`HasOneThrough` / `HasManyThrough` can be searched/included but not mutated.**
- **Deadlock retries.** `transactions.attempts` (default `1`, `REST_TRANSACTION_ATTEMPTS`) runs the transaction of a mutation, a destroy, a restore, a force destroy, or an action chunk, row or whole run again when the database reports a deadlock or a lock timeout, at once, from the rows as read, with its row checks, hooks, events and `handle()` (or `handleRow()`, not `beforeRow()`); only the outermost transaction is run again (inside an app transaction: `DeadlockException`). Send mails, HTTP calls and jobs after the commit (`afterCommit()`, `ShouldDispatchAfterCommit`) so they run once.
- **Cache invalidation.** A declared decision on a row follows the row's `updated_at` (Eloquent writes only, second precision) and the versions that `versionAuthorization()` and `VersionsRowChecks` extensions add for it, such as the `updated_at` of the folder whose permissions it inherits. A decision on a row whose `updated_at` is not before the second in which the request started is never kept, since another write in that second would leave the same `updated_at`; a test that expects a kept decision gives the row an earlier `updated_at` than its frozen now, or travels in time after writing it. A change to a user's roles or to what a `Gate::before()` callback reads needs `Rest::forgetAuthorizationsFor($user)`; a policy change needs `Rest::forgetAuthorizations()` or the seconds of the ability. Set `REST_AUTHORIZATIONS_CACHE_ENABLED=false` while debugging policies, or return `[]` from the `authorizationCache()` of a resource.
- **`config/rest.php` values are typed.** The switches take `true`, `false`, `"1"`, `"0"`, `"true"` or `"false"` (so `env()` values work), `gates.key`, `morph.type_key` and `search.more_key` a non-empty string, `gates.names` a map of strings, `authorizations.cache.store` `null` or a non-empty string, every `limits` value an integer of 0 or more (`totals.relations` and `sizes.jobs` 1 or more), `transactions.attempts` an integer of 1 or more, and `extensions` and `disabled_extensions` a list of extension class names. A value of another type and an unknown key under `rest.limits` (such as `sizes.filter`) throw `Lomkit\Rest\Exceptions\InvalidConfigException`, which names the key. The 2.x keys `gates.enabled`, `gates.message`, `authorizations.enabled`, `search.max_nesting_depth`, `authorizations.cache.default` and `documentation` are removed: override `isGatingEnabled()` or `isAuthorizingEnabled()` and return `false` instead of the switches, `limits.depths.filters` instead of `search.max_nesting_depth`, and `authorizationCache()` instead of `authorizations.cache.default`.

## Pointers into the codebase

- Service provider & routing — `src/RestServiceProvider.php`, `src/Rest.php`, `src/Http/Routing/` (`Endpoint`, `PendingResourceRegistration`, `EndpointRoutes` (the routes of each endpoint, one per action for `operate` and one per metric for `metric`), `ResourceRegistrar` and the route value objects)
- Metrics — `src/Metrics/` (`Metric`, `MetricResult`, `HasMetrics`, `MetricQuery`, `MetricNode`; the built-in types `Value`, `Partition`, `Progress` and their results; `MetricRange`, `MetricColumn` (typed checks), `Aggregate` and `AggregateQuery` (the SQL), `Percentile` and `PercentileQuery` (the SQL of a percentile, by database in `Grouping/`), `HasLimit`, `RankedGroups` and `MeasurePeriods` (the groups and splits, sorted and limited in SQL); `ResultSchemas` (the OpenAPI schemas of the built-in results); `Trend`, `TrendResult`, `Periods` and `PeriodUnit`, and `Grouping/` (the SQL of a period per database); `Table`, `TableColumn` and `TableResult`; `HasCache`, `CacheScope`, `MetricKey` and `CacheMetricStore` (the result cache)), `src/Http/Requests/MetricRequest.php`, `src/Http/MetricResponse.php`
- Config — `src/Config/RestConfig.php` (the typed values of `config/rest.php`, read once per request through `RestContext::config()`) and `src/Config/ConfigValue.php` (the typed read of one key, also used for `rest.limits` and `rest.precognition.enabled`)
- Request classes per verb — `src/Http/Requests/{Search,Mutate,Operate,Destroy,Restore,ForceDestroy,Details,Batch}Request.php`; the details response in `src/Http/Details/` (`DetailsSelection`, the values of `with`, and `ResourceDetails`, which builds the requested sections)
- Resource base class & traits — `src/Http/Resource.php`, `src/Http/ResourceDefinition.php` (the declarations of one resource for one request, read with `$resource->definition()`, and their lookups `relation()`, `scope()`, `action()`, `instruction()` and `inputFields()`; kept by `src/Http/RestContext.php`, whose limits are a `src/Http/ResourceLimits.php`), `src/Concerns/Resource/*` (`DeclaresFields`, `DeclaresScopes`, `Paginable`, `Relationable`, `Contextual` with `definition()` and `request()`, hooks, ...)
- Authorization — `src/Authorization/*` (`Authorizer`, `ActingUser` (the guard and user that a `RestContext` checks for, when it is not the user of the request), `Check`, `Changes`, `Decision`, `Denial`, `DecisionMemo`, `DecisionBatch` (reads the store once per batch and calls `prepareAuthorization()` and the `PreparesRowChecks` extensions through `DecisionPreparation`, with a `PendingChecks`), `DecisionEntries` (the keys of one cache read, with the versions that `versionAuthorization()` and the `VersionsRowChecks` extensions add through `DecisionVersions`, with a `RowVersions`), `CacheContext` and `CacheContributions` (the cache context of a resource and the items of extensions) and the decision stores), `src/Http/ResourceAuthorization.php` (the gates, cached abilities and cache context of a definition), `src/Concerns/Authorizable.php`, `src/Exceptions/{AuthorizationDenied,DenialsRenderer,UnplannedCheckException}.php`; the checks made before validation are collected by the parsers (`ParsedRules::reach()`), and run by `RestRequest::passesAuthorization()`
- Query layer — `src/Query/PageQuery.php` (the default `paginate()`: the page first, the count only when the page does not give the total), `src/Query/EngineSearch.php` (the search of a `ScoutEngine` text) and `src/Query/SqlSearch.php` (the search in the database), the two `SearchSource` implementations that read one page, `src/Search/Run/SearchRun.php` (the search of a resource from a validated `SearchNode`, which the search endpoint runs: `searching()`, one page from its source, the include overflow trimmed, `searched()`; its `SearchedPage` builds the response; `lazy()` reads the keys of every row once with `SqlSearch::chunks()`, or, on a search engine, with `EngineSearch::chunks()` (the engine pages walked by `src/Text/Engine/EngineKeyWalk.php`, shared with the actions, under the checks of `src/Query/LazyEngineKeys.php`), then loads, trims and renders them by chunks of keys (`src/Actions/Rows/KeyChunks.php` in SQL)), `src/Search/Run/PendingSearch.php` (the builder that `Rest::search()` returns: `as()`, `payload()`, `page()`, `render()`, `lazy()`) and `src/Search/Run/PayloadSearchRequest.php` (the `SearchRequest` that validates the payload of a `PendingSearch` for its user), `src/Query/AttributeWriter.php`, which fills a model from the writable fields of a mutation, `src/Query/RelationAggregate.php` (the subquery of an aggregate over a relation, selected by `AggregateClause` and ordered by `RelationSortClause` and `AggregateSortClause`), and `src/Search/Plan/*` (`SearchPlanner`, `QueryPlan` (its `query()` starts from the query of the model and applies the plan), `PlannedPage` (the plan and the rows of a search engine page), `PlannedRows` (the plan of `lazy()` and the `KeyChunks` of its rows), `LimitPolicy`, the row sources `SqlRows` and `KeyedRows` (the rows of a `KeySet`: the `EngineKeys` of an engine page (`EngineKeys::trusted()`, without the `RestrictsQueries` restrictions) or of the rows of an action (`EngineKeys::of()`, through them), or the `RecordKeys` of the records of a mutation), the column selection in `src/Search/Plan/Columns/` (`ColumnSet`, the columns of one level; `ColumnSelection`, the returned columns or every column; `RelationKeys`, the keys of each Eloquent relation class), and the `IncludeClause`, `AliasedIncludeClause` (an alias loaded on copies of the parent rows), `MorphToIncludeClause` (a `MorphTo` include, loaded per stored type) and `DefaultOrderClause` clauses)
- Responses — `src/Http/Response.php` (the envelope, `map()` and `rows()`), `src/Http/MutateResponse.php` (the mutation in one transaction, its `operations` and, with `response`, its `records`, read by `src/Http/WrittenRecords.php`), `src/Http/OperateResponse.php` (`impacted` and the `result` of an action), `src/Http/BatchProgress.php` (the progress of a batch) and `src/Http/Serialization/*`: `RowSerializer` renders the rows of one plan level with `RowFields` (which converts only the returned columns), `GateTable`, `RelationRenderer` and `PivotRenderer`, and `MorphToSerializer` the targets of a `MorphTo` include, type first (both are `RowRenderer`s), and `PageEnvelope` or `PlainEnvelope` (the `Envelope` strategies) wraps them; `src/Pagination/LengthAwarePaginator.php` gives the page keys
- Writes — `src/Mutations/Mutator.php` (writes the entries of `payload()` in the transaction of `MutateResponse`, reads each row from the `RowSet` that the key check of validation loaded (`src/Mutations/RowSet.php`, one instance per row) and collects the entries of the response in an `OperationLog` of `OperationEntry` objects) and `src/Mutations/RelationWrites.php` (the writes of each Eloquent relation class: `OwnerWrites`, `ChildWrites`, `PivotWrites` with `PivotSet` and its `PivotPlan`, `NoWrites`), checked before the first write by `src/Mutations/WriteChecks.php`; the pivot rows are written by a `src/Contracts/PivotPersister.php` (`persistedBy()` in `src/Concerns/Relations/PersistsPivots.php`), called with a `src/Mutations/PivotWrite.php`: `EloquentPivots` by default, a declared one wrapped in `VerifiedPersister`, which reads the links back with `LinkedKeys`
- Text search — `src/Text/*` (`TextSearch`; the SQL strategies `Contains` and `FullText` implement `QueryTextSearch`, with the database dialects in `src/Text/Dialects/`; `ScoutEngine` implements `EngineTextSearch`; `ResolvedText`, the text search of a resource for one request, read through `$request->context()->text($resource)`, with `matchesNothing()` for a text without terms; `TextQuery`, `TextMode`, `TextCapabilities`), applied by `TextClause`, `RelevanceClause` and `TrashedClause` in `src/Query/Clauses/`
- Search engines — `src/Text/Engine/*` (`EngineQuery`, `IndexAttributes` with `DeclaredAttributes`, `IndexAttributeRules` and `ExtensionAttributes` (the `filterable()`, `perimeter()` and `indexAttributes()` lists of `ScoutEngine`, then the extensions, with the precedence of the resource), `IndexExtensions` (the `DeclaresIndexAttributes` and `ProvidesEngineProfiles` extensions of a text target), `StringListAttribute`, `RowRestriction`, `EnginePage`, `ScoutModel`) and one profile per Scout engine in `src/Text/Engine/Profiles/`; engine filters and sorts are validated by `src/Text/Engine/{EngineSearchGrammar,EngineFilterParser}.php`, and actions read their keys through `src/Actions/{EngineTargets,EngineTargetKeys}.php`; `EngineCriteria` and `EngineInstruction` build the engine query from the nodes of `payload()`
- Confirmations — `src/Confirmation/` (`Confirmation`, the answer of a hook; `ConfirmationGate`, the check of one request, which signs a `ConfirmationToken`), `src/Concerns/Resource/ConfirmsWrites.php` (the hooks of the writes), `src/Mutations/PendingMutation.php`, `src/Exceptions/ConfirmationRequired.php` (the `428`)
- Actions / Instructions / Scopes — `src/Actions/{Action,ActionTarget,ActionFields,ActionResponse,RowChecks,Actionable}.php` (`RowChecks`: the `authorizeEach()` checks of an action), `src/Actions/Rows/*` (`ChunkedRows`, `KeyChunks`, `NoRows`: the rows of each target; `CheckedRows`: the rows of a `ChunkedRows` that passed `authorizeEach()`; `RowCap`: `$maxResources`), `src/Actions/BatchOwner.php`, `src/Instructions/{Instruction,InstructionFields,Instructionable,AppliesToEngine}.php`, `src/Scopes/Scope.php`
- Typed fields and input values — `src/Fields/*` (`Field`, `Concerns/ConfiguresWriting` (`creatable()`, `updatable()`, `writeOnly()`, `inputOnly()`, `fillUsing()`), `Concerns/ConfiguresMessages`, `FieldSet`, `FieldPath`, `InputValues`, `CastValues`, `FieldValues`, `MutationOperation`, `WriteRules`, `Details/FieldDetails`, `Details/ResourceRuleDetails`, `Details/InputFieldDetails`), filter operators and conditions in `src/Fields/Filtering/`, clauses in `src/Query/Clauses/`, built from the nodes of `payload()` with `of()` (filters: `FilterGroupClause`, `FieldConditionClause`, `RelationConditionClause`, `RelationGroupClause`)
- Relations — `src/Relations/*.php` (the relation classes follow the Eloquent hierarchy: `MorphTo` extends `BelongsTo`, `MorphToMany` and `MorphedByMany` extend `BelongsToMany`, `HasOne`, `HasMany`, `MorphOne` and `MorphMany` extend `HasOneOrMany`, the through relations extend `HasOneOrManyThrough`) (`MorphColumns`, the columns of a `MorphTo` in the details); `src/Contracts/PolymorphicRelation.php` and `src/Relations/MorphTargets.php` (the targets of a `MorphTo`, by morph type); `src/Contracts/OwnerRelation.php` (`BelongsTo` and `MorphTo`: one row per parent, no include limit); pivot fields in `src/Concerns/Relations/HasPivotFields.php` (`src/Contracts/PivotRelation.php`), validated by `src/Validation/Mutate/EntryRules.php`
- Validation of the request bodies — the parsers in `src/Validation/{Search,Operate,Mutate}/*` (the search parser with `SearchGrammar`, `SqlSearchGrammar` (with `SortPaths`, the sort names of a level and its relation paths) and `LevelBounds`, the bounds of a level, and `RowKeys`, the keys of a row, read by the `IncludeAlias` and `AggregateAlias` rules), the typed nodes in `src/Search/*` (with the sort nodes `FieldSort`, `RelationSort`, `AggregateSort` and `RelevanceSort`, `AggregateKey`, and `SearchContext`, which `FilterFlattener` builds from the filters as `FlatFilter` entries), `EngineFilterCondition` and `EngineSort` in `src/Text/Engine/`, `src/Actions/OperationNode.php` and `src/Mutations/*` (`MutationNode`, `MutationContext`, `Contextual`, `MutationAwareRule`), and `src/Validation/{ValidationContext,Vocabulary,ParsedRules,PayloadReader,InputSet,CompiledRules,MessageBook}.php`
- Request limits and resource keys — `src/Validation/{Limits,ListSizes,Depths,Totals,LimitGroup,NodeBudget,Cursor,Violation,Violations,Rejected,KeysGrammar,KeyList,KeyLookup,KeyRead,ExistingKey}.php` and `src/Http/Requests/Traits/ParsesResourceKeys.php` (the `resources` of the deletion requests, whose key query loads their rows; the operate parser reads the `resources` of the actions with the `Resources` target)
- OpenAPI documentation — `src/Scramble/RestOperations.php` (the Scramble operation transformer: it builds a `DocumentationContext` as a guest for each route of the package and hands the operation to the documenter of its endpoint in `src/Scramble/Endpoints/`, `EndpointDocumenters`) and `src/Scramble/RestDocument.php` (the document transformer: it leaves out the catch-all routes), `ErrorResponses` (the shared error responses) and `ComponentRegistry` (one name per component of the document), `src/Scramble/Components/` (`RecordSchema`, the record of a resource, `PageSchema`, its page and changed rows, `KeySchema`, its key list), `FieldSchema` (the type of a field), `Types/OneOf`, with `Schemas` (the shared object, list, request body and response builders), `Search/FilterSchema` (the filters of a search), `Search/FilterPaths` (the filterable paths of a resource), `Search/FieldFilterSchema` (the condition on one field), `Search/SearchExample` (the request example of a search), `FieldExample` (an example value of a field), `Types/Nothing` (a schema that accepts nothing, for `additionalProperties` and the keys that a body refuses), `Search/SearchSchema` (the body of a search), `Search/IncludeSchema`, `Search/AggregateSchema`, `Search/InputSchema` (scopes and instructions), `Search/TextSearchType` (`search.text`, `search.trashed` and the `@relevance` sort), `Search/EngineTextType` (`search.text` of a `ScoutEngine` resource), `Mutate/MutationSchema` (the body of a mutation), `Mutate/WritableSchema` (the fields that an operation writes), `Mutate/RelationEntrySchema` (the relations of an entry), `Mutate/MutationExample` and `Mutate/RelationExample` (the request example of a mutation), `RuleExample` and `RuleBounds` (an example value that honours the rules of a field), `InputFieldSchema` (an action, instruction or scope field with its rules and default), `Mutate/ResultSchema` (the response of a mutation), `Actions/ActionSchema` (the body of an action), `Actions/ActionExample` (the request example of an action), `Actions/ActionResponseSchema` (the response of an action and the progress of a batch), `Metrics/MetricSchema` (the body and the response of a metric), `DetailsResponseType` (the details response), `DetailsEntryTypes` (its entries) and `DetailsParameter` (its `with` parameter)
- Extensions — `src/Extensions/` (`Extension`, `Kinds/ExtensionKind`, `RuntimeExtensions` (the registrations of `Rest::registerExtension()`), `ExtensionList` (the config and the registrations by class, with the disabled classes), `NamedExtensions` (the names read from the enabled classes, and the collisions), `ExtensionClass` and `ExtensionName` (the checks made before and after `name()` is read), `ExtensionRegistry` (the extensions of one context and their `appliesTo()` answers, `RestContext::extensions()`: `applicable()` and `ofKind()` in name order), `ExtensionFactory` (builds and checks one class)), the kinds in `src/Extensions/Kinds/` and one context per kind method in `src/Extensions/Contexts/`, and where each kind runs: queries in `src/Query/ExtensionRestrictions.php` with `RestrictionGuard`, `src/Search/Plan/QueryAdditions.php`, `src/Http/LimitNarrowing.php` and `src/Http/ExtensionInstructions.php`; engines in `src/Query/EngineRestrictions.php` and `src/Text/Engine/IndexExtensions.php`; authorization in `src/Authorization/DecisionPreparation.php`, `src/Authorization/DecisionVersions.php`, `src/Http/ExtensionCacheContext.php` and `src/Http/ExtensionGates.php`; fields and routes in `src/Http/FieldNarrowing.php` and `src/Http/Routing/RouteExtensions.php`; writes and reads in `src/Http/{WriteGuard,WriteObservers,ReadObservers,RowCopies}.php`; meta in `src/Search/Run/ExtensionSearchMeta.php`, `src/Http/Details/DetailsMeta.php` and `src/Http/ExtensionMetaValues.php`; the document in `src/Scramble/ExtensionResponses.php` and `src/Scramble/Components/MetaSchema.php`; `rest:check` in `src/Console/Check/{ExtensionCheck,ExtensionReport,ExtensionResourceCheck,ExtensionResourceReport,EngineReach,PerimeterCheck,UndecidedExtension}.php`. The exceptions: `src/Exceptions/ExtensionException.php` (the base of every extension exception), `InvalidExtensionException` (the registry), `Invalid{Query,Engine,Authorization,Field,Route,Write,Meta,Documentation}ExtensionException` (one per group of kinds) and `WriteRefused` (a `GuardsWrites` refusal)
- Generator stubs — `src/Console/stubs/*.stub`
