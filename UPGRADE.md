# Upgrade Guide

## 3.7 additions

Version 3.7 adds features.

- `ScoutEngine::keepsTypedWords(bool $keeps = true)` sends the search engine the words of the text as they were typed, so that clients can use the query syntax of the engine. By default, the engine receives the letters and digits of the text, separated by single spaces: `-report` reaches it as `report`, `"INV-2026-41"` as `INV 2026 41`, and on the Scout `database` driver `INV-2026-41` looks for `INV 2026 41` and does not find its own row. With `keepsTypedWords()`, the engine receives the words as typed and reads its own syntax in them. On Typesense, with its default tokenisation, for example: `-report` excludes the documents that hold `report`, so a text of exclusions alone matches every other row inside the perimeter, and so does a text with an unbalanced quote, such as `"blue -report`; `"INV-2026-41"` matches that code exactly; `INV-2026-41` without quotes also matches `INV-2026-4100`, since Scout asks Typesense to match the last word as a prefix; a `-` inside a word is dropped and the parts are joined, so `jean-pierre` matches `Jean-Pierre` and `jeanpierre`, not `Jean Pierre`. To find an exact code, send it in quotes. Keep `-` out of the Typesense `symbols_to_index`: it would make `-` a character of the words, and a leading `-` would no longer exclude. The words are separated by single spaces, and a word without a letter or a digit, such as `*` or `-`, is left out; a text without terms still matches no row without calling the engine. The query syntax only changes which indexed rows match the text: the rows still stay inside the perimeter, the `RestrictsEngineQueries` restrictions, the instructions and the client filters, which the engine applies as separate, strict filters. On the Scout `database` driver, the text goes into a `LIKE` pattern: on MySQL, MariaDB and PostgreSQL, the `%`, `_` and `\` of the typed words are escaped and match themselves. SQLite and SQL Server have no default escape character, so there they stay wildcards (`50%` also matches `150 kg`; SQL Server also reads `[` as a wildcard), and so do they on a MySQL connection whose `modes` config holds `NO_BACKSLASH_ESCAPES`; when that mode comes from the server instead of the `modes` config, a text with `%` or `_` finds nothing. A model that searches full-text columns on the `database` driver (`#[SearchUsingFullText]` on `toSearchableArray()`) refuses the option with an `InvalidTextSearchException` at the first search, and `rest:check` reports it: the full-text search reads the typed words as its own syntax (in the MySQL boolean mode, an `@` throws). A profile that an extension provides through `ProvidesEngineProfiles` receives the words as typed, without escapes. Without the option, nothing changes.

## 3.6 additions

Version 3.6 adds features. It also removes two public methods that 3.x released, removes the French lines, and changes seven behaviours, three of Typesense searches, one of Algolia searches, one of the search body, one of text searches and one of engine instructions, so check these first:

- Removed: `ActionTransaction::aroundRun()` and `ActionTransaction::handle()` of `Lomkit\Rest\Actions\ActionTransaction`. They were public in the 3.x releases up to 3.5. Code that calls them must stop calling them: the package runs the transactions of an action itself, from the case in its `$transaction` property, and there is no replacement. The enum keeps its cases `Chunk`, `Whole`, `Row` and `None`.
- Removed: the French lines. Up to 3.5, the package shipped its client messages in `en` and `fr`; from 3.6, it ships `en` only. A request in a locale without lines gets the English line when `app.fallback_locale` is `en`, and otherwise the key itself, such as `rest::validation.utf8`: an application with `APP_LOCALE=fr` and `APP_FALLBACK_LOCALE=fr` that upgrades without publishing sends raw keys. An application that serves French publishes the lines before upgrading, with `php artisan vendor:publish --tag=rest-lang`, so that `lang/vendor/rest/fr` keeps them, then deletes `lang/vendor/rest/en` unless it rewords English lines: that copy would freeze the 3.5 English lines and hide the rewordings of later versions. It can also copy the French lines from [the v3.5.0 tag](https://github.com/Lomkit/laravel-rest-api/tree/v3.5.0/lang/fr). It then adds the keys new in 3.6 itself, in `validation`: `capped_totals`, `custom_page_totals`, `empty_totals`, `engine_list_conflict`, `engine_measure`, `engine_text_totals`, `engine_totals`, `served_list` and `source_with_text`. No English line of 3.5 changed its wording, and `actions` and `errors` have no new key.
- Behaviour change: on Typesense, the model of a resource searched through `ScoutEngine` may no longer return, from `typesenseSearchParameters()`, a parameter that the package sends itself: `q`, `filter_by`, `sort_by`, `per_page`, `page` or `group_by`. Scout's `TypesenseEngine` merges `typesenseSearchParameters()` over the `filter_by` that it builds, then the options of the builder over both. Up to 3.5, a `filter_by` returned by the model therefore replaced every filter that the package sent, the `ScoutEngine::perimeter()` conditions, the `RestrictsEngineQueries` restrictions and the client filters included. With 3.6, a search with `or` or `nested` filters sends the whole `filter_by` as an option, which would ignore the one of the model instead. Both are wrong, so the first search of such a resource now throws `InvalidTextSearchException`, which names the model, the resource and the parameter, and `rest:check` reports it as a `rows` problem. Remove the parameter from `typesenseSearchParameters()`, and declare the filters in `filterable()` or `perimeter()`.
- Behaviour change: on Typesense, `ScoutEngine::sortable()` now refuses `id`, the document id, which Typesense does not sort, like the other attribute rules: the declaration throws `InvalidTextSearchException`, so every search of the resource and its `/details?with=text` throw too, also for a text-only resource that declared `sortable(['id'])` (or an `ID::make('id')` field) without ever sorting on it. Remove `id` from `sortable()`, or index a copy of the key under another name with `sort: true` and declare that copy. `rest:check` reports such a declaration under `rows`, for every resource searched through `ScoutEngine`. `tieBreaker()`, new in 3.6, refuses `id` the same way.
- Behaviour change: on Typesense, every search of the package sends `filter_curated_hits: true`, so the hits that Typesense adds itself, pinned hits and the `includes` of a curation set (an override before Typesense 30), now follow the whole `filter_by`: the perimeter, the `RestrictsEngineQueries` restrictions, the instructions and the client filters. Up to 3.5, Typesense returned them without the filter, by default, so a text that matched a curation rule, or `pinned_hits` sent by an instruction, a preset or `typesenseSearchParameters()`, brought back rows that the perimeter keeps out, and the pages, which trust the engine, showed them. The request parameter wins over a curation rule or a preset that sets `filter_curated_hits: false`. `filter_curated_hits` and `nl_query` (whose generated filter the package cannot check) are now owned by the package: `EngineQuery::options()` refuses them with `InvalidEngineQueryException`, and a model that returns them from `typesenseSearchParameters()` throws `InvalidTextSearchException` at the first search, which `rest:check` reports under `rows`. `pinned_hits` and `hidden_hits` stay available, and only pin rows that the filter keeps. `filter_curated_hits` exists since Typesense 0.24; the behaviour was verified on Typesense 30.1. A preset (`preset`) must not enable `nl_query`: the package cannot see inside a preset.
- Behaviour change: on Algolia, every search of the package sends `enableRules: false`. A rule whose consequence promotes objects returns them without the filters by default (`filterPromotes` is `false`), so the package turns the rules off for its searches. This turns off every consequence of the rules, not only promotion: hidden objects, query rewrites, contextual filters and the pinning of objects that the filters keep. Express visibility as an indexed attribute filtered in `perimeter()` or `filterable()`, and ranking through the index settings. `enableRules` and `params` (a query string that could carry it or other filters) are owned by the package, and `EngineQuery::options()` refuses them.
- Behaviour change: `search.source` is now a reserved key of the search body. Up to 3.5, an unknown key at the root of `search` was ignored; from 3.6, `source` asks for the search engine on a resource that serves its lists (`ScoutEngine::servesLists()`, below), and answers 422 under `search.source` ("The search.source field is prohibited.") on every other resource, with or without a text search: HTTP searches, action searches and `Rest::search()`, which throws a `ValidationException`. Metric searches, which ignored it up to 3.5 too, now refuse it on every resource. A client that sent a `source` key of its own must stop sending it.
- Behaviour change: a `search.text` whose value has no letter or digit, such as `*`, `%`, `_` or `-`, now matches no row. Up to 3.5, such a text ran the search without text and returned the whole list. From 3.6, it returns an empty page with a `total` of 0, on `Contains`, `FullText` and `ScoutEngine`, in every mode, in SQL and with `"source": "engine"`: HTTP searches, `Rest::search()` (`page()`, `render()`, and `lazy()`, which yields no row), actions on a search, which run on no row and answer `impacted: 0`, and metric searches. The request is validated as before, with the grammar of a search without text: the same `source` rules and the same sorts accepted or refused; only the rows change. On an engine list the package sends no request to the engine. A blank, `null` or missing value still returns the normal list. A client that sent `*` to mean "all" must send no text instead. Code that applies `ResolvedText::clause()` to a query of its own must check `ResolvedText::matchesNothing()` (below), since `clause()` is `null` for such a text. A metric cached by 3.5 for such a text keeps its old value until its `cacheFor` expires.
- Behaviour change: a value that an instruction implementing `AppliesToEngine` passes to `where()`, `whereIn()` or `whereNotIn()` of the engine query, and that the engine query refuses (a value that the attribute cannot take, or one that the engine cannot match as a literal, such as a number written with `+`), now answers 422 under `search.instructions.N`. Up to 3.5, it threw `InvalidEngineQueryException`, which the application turned into a 500. From 3.6, a search and an action answer 422 over HTTP, and `Rest::search()` throws a `ValidationException` with the same key. The same value in `ScoutEngine::perimeter()` or in a `RestrictsEngineQueries` restriction still throws `InvalidEngineQueryException`. Code that caught `InvalidEngineQueryException` around a search with instructions catches `ValidationException` instead. `SearchRunException` and `InvalidEngineQueryException` are no longer `final`.

The additions of 3.6:

- Extensions add behavior to every resource from one class. The class extends `Lomkit\Rest\Extensions\Extension` and implements at least one kind, an interface that extends `Lomkit\Rest\Extensions\Kinds\ExtensionKind`.
- The extension class declares its name in the static `name()` method that `Extension` declares abstract: `public static function name(): string { return 'acl'; }`. The name is a public contract of the extension: it is the meta key (`meta.acl` of searches and `/details`) and the prefix of the instruction keys that the extension adds, of its response components, of its cache keys and of its SQL aliases. A package picks a name specific to it and keeps it for its whole major version.
- A name has 1 to 32 lowercase letters or digits, starts with a letter and joins words with single underscores (`row_lock`). Two underscores separate it from the keys it prefixes (`acl__locked`), so a double or trailing underscore is refused. A class whose `name()` returns an invalid name, or throws, is refused with `Lomkit\Rest\Exceptions\InvalidExtensionException`, which names the class and the value or the error. The class is checked before its name is read: a class that does not exist, does not extend `Extension` or is abstract is refused first.
- An app lists the extension classes in the new `extensions` key of `config/rest.php`: `'extensions' => [App\Rest\QuotaExtension::class]`. A config cached without this key reads as no extension. The config is read again for each context: a request, a queued action, `Rest::search()`, the OpenAPI document, `rest:check`. A value that is not a list throws `Lomkit\Rest\Exceptions\InvalidConfigException`; an instance or a value that is not a string in the list throws `InvalidExtensionException` when a context first reads its extensions. Both name the config key.
- A package registers its classes from the `register()` method of any service provider, in any provider order, with `Rest::registerExtension(AccessControlExtension::class)` or `Rest::registerExtensions([AccessControlExtension::class, TenantExtension::class])`. The registration checks each class and its name at once, so a package author sees the error on install. Prefer `register()`: a registration from `boot()` works only before every provider that declares `Rest::resource()` routes in its own `boot()`, such as a package that loads its route file there.
- Only runtime registrations are fixed: once the application has booted, or earlier when the package builds its first context or registers its first `Rest::resource()` route during the boot. A later registration throws `InvalidExtensionException`, which names the class, so a deferred provider cannot register. A `booted()` callback depends on the provider order: register from `register()`.
- One class counts once: registered twice, or registered by a package and listed in the config. Its origin is `config` when `rest.extensions` lists it, else `runtime`.
- The new `disabled_extensions` key of `config/rest.php` lists the classes to disable, wherever they come from: `'disabled_extensions' => [Vendor\Acl\AccessControlExtension::class]`. A disabled class is never built, and its name never collides with another. The exact class is compared, so a subclass stays enabled when its parent is disabled; a leading backslash or another letter case still designates the same class, here and between the config and the registrations. To replace a package extension, list a subclass of it in `extensions` and the package class in `disabled_extensions`: the subclass inherits the name.
- Two enabled classes with one name are refused when a context builds its extensions, with a message that names both classes: add one of them to `disabled_extensions`, or extend one and override `name()`. A subclass listed beside its parent without the disabled entry is refused the same way.
- Extensions are registered by class name. An instance passed to `registerExtension()` is a PHP `TypeError`. An instance, a value that is not a string, or an array that is not a list in `registerExtensions()` throws `InvalidExtensionException`, which shows the list form `[AccessControlExtension::class]`.
- The container builds the extensions once per context, at first use, so their constructor can inject services. With no extension, nothing is built. A package that binds its extension as a singleton brings back one shared instance for every context of an Octane or queue worker: bind it with `bind()`, or not at all.
- Building an extension checks its class again: it throws when the class implements no kind, or when the container builds another class for it.
- Each context asks `appliesTo(string $resource)` once per resource class and keeps the answer, so it may read the config, never the user or the request.
- `rest:check` lists each extension with its name, class, origin (`config` or `runtime`) and disabled state; the name of a disabled class is not read. It builds each enabled one and reports a `rest.extensions` or `rest.disabled_extensions` value that is not a list, each refused entry, each pair of classes with one name and each class that cannot be built, and it still lists the others (the `extensions` key of `--json`). It notes a `disabled_extensions` entry that disables nothing, a class neither registered nor configured, without failing (`notes`).
- The constructor of `Lomkit\Rest\Rest` no longer takes the cache factory. The container builds `Rest`, so only code that creates it by hand changes.
- Four extension kinds act on queries, and `ProvidesPerimeter` marks a `RestrictsQueries` extension whose restriction is the perimeter (below). Each kind method receives one context object of `Lomkit\Rest\Extensions\Contexts` (only `PreparesRowChecks` receives the `PendingChecks` of `prepareAuthorization()`, and `VersionsRowChecks` the `RowVersions` of `versionAuthorization()`). The registry sorts the extensions by name, so each kind calls them in name order and the config order never shows. The query kinds throw `Lomkit\Rest\Exceptions\InvalidQueryExtensionException`. It and `InvalidExtensionException` extend `Lomkit\Rest\Exceptions\ExtensionException`: catch that class for every extension error. Each message names the extension by its name and its class, and `ExtensionException::concerns($class)` tells whether an error is about that extension class.
- `RestrictsQueries::restrict(RestrictionContext $context)` adds where clauses to the perimeter of a resource. `$context->query` is the Eloquent builder of the extension's own where group, after `perimeterQuery()`. `$context->resource` is the restricted resource, the related one on an include or a relation filter, sort or aggregate. `$context->user` is the user of the request, `null` for a guest. A restriction applies wherever the perimeter does: searches and includes, relation filters, sorts and aggregates, metrics and the key of their cache in both scopes, the key lookups of `mutate`, `destroy`, `restore`, `forceDestroy` and actions, the rows of queued actions, child syncs, attached pivot rows, the records read again after a write and the write gates of rendered rows. It also applies to `#[WithoutPerimeter]` resources. The key of a cached metric holds the SQL and bindings of each restricted perimeter, with `'user'` too, so a restriction that reads a tenant or a flag never shares a result; without a restriction the key does not change. Every relation path reads the perimeter through the final `Relation::constrainToPerimeter()`. It opens one where group, runs `applyPerimeter()` inside it, then adds the restrictions after it: an override of `applyPerimeter()`, with `orWhere()` or without the parent call, stays inside its group, as in 3.5, and cannot skip a restriction. A custom relation picks the restricted resource with the protected `perimeterResource(Model $model)`. A join, order, limit, offset, select, distinct, lock, group, having, union, eager load, other table, before-query or after-query callback, added global scope or removed global scope in the group throws `InvalidQueryExtensionException`: use `whereHas()` or `whereExists()`. The check also reads the nested where groups of the group, at every depth, except a global scope or an `afterQuery()` callback on the Eloquent builder of a nested group, which Laravel drops before the check runs. On a search engine, the bullet on the engine kinds below says how a restriction applies. An extension that implements `Lomkit\Rest\Extensions\Kinds\ProvidesPerimeter`, which extends `RestrictsQueries` and adds no method, declares that its restriction is the perimeter of the resources it applies to, as an access-control extension does, unlike a tenant extension that narrows a perimeter declared elsewhere. Only `rest:check` reads it (below): it changes nothing at runtime.
- `AugmentsQueries::augment(AugmentationContext $context)` adds model columns with `column()`, subqueries with `select()`, which takes a query builder, an Eloquent builder or a closure that builds the subquery on a fresh query builder (as `addSelect()`) and returns the alias `{name}__{alias}`, and eager loads with `with()`, which takes an optional constraint closure (as Laravel's `with()`, run when the relation loads, so it cannot call the context) and the public relation methods of the model declared with a `Relation` return type, never past a `MorphTo`. It runs on the rows that a response renders only, never on a count, an action, a metric, an aggregate or a key lookup, and `fields()` alone decides what renders. `$context->gates` lists the row gates rendered for those rows. A call to `column()`, `select()` or `with()` after `augment()` returns, from a kept context or a `with()` constraint, throws. An eager load on a relation that the client includes at that level under its own name is skipped: the policies read the relation as the client filtered and limited it. An include under an alias does not skip it. `column()` adds the column as is: on a query that groups rows (a scope with `groupBy()`), add only a column that the `GROUP BY` holds or that depends on its key, or PostgreSQL and MySQL with `ONLY_FULL_GROUP_BY` refuse the query. The default `paginate()` and `PageQuery`, also given a clone of the query or the query with more wheres, count without the augmentation; an override that counts with `$query->paginate()` counts the added columns under a `GROUP BY`. `ResourceDefinition::alwaysSelect()` returns the `alwaysSelect()` of the resource. A row renders a pivot model only under the pivot accessor of the `BelongsToMany` relation that reaches it, so another loaded relation whose model extends `Pivot` no longer renders.
- `NarrowsLimits::narrowLimits(LimitsContext $context)` narrows the page sizes (`allowSizes()`, `maxSize()`), `maxTotal()` and `includeLimit()`, never upward: the default page size becomes the largest size left at or below `$defaultLimit`, the include limit the largest size left at or below the smaller include limit, and a narrowing that leaves no such size throws. `$context->declared` holds the limits that the resource declares, before any extension, and `ResourceDefinition::declaredLimits()` returns them. Reading `definition()->limits()` of the same resource inside `narrowLimits()` throws `InvalidQueryExtensionException`. Validation, paging, includes and `/details` use the limits of the current user. The OpenAPI document shows the declared limits and never calls `narrowLimits()`; `total_capped` is optional on the pages of a resource that an extension may cap.
- `DeclaresInstructions::instructions(InstructionsContext $context)` adds search instructions to a resource. Their key is the extension name, a dot and their `uriKey()`, such as `arc.with-archived`, in requests, `/details`, search meta and the OpenAPI document. A key that another instruction of the resource takes throws, and `rest:check` reports it. `Instruction` gains the final method `publicUriKey()`, so an instruction that declares a method of that name must rename it.
- Three extension kinds act on search engines: `RestrictsEngineQueries`, `DeclaresIndexAttributes` and `ProvidesEngineProfiles`. They throw `Lomkit\Rest\Exceptions\InvalidEngineExtensionException`, which extends `ExtensionException` too: each message names the extension by its name and its class, and `concerns($class)` tells whether an error is about that extension class.
- `RestrictsEngineQueries::restrictEngine(EngineRestrictionContext $context)` restricts a text search through a search engine. `$context->query` offers `where()`, `whereIn()`, `whereNotIn()`, `whereAny()` (below) and `matchNothing()` only, on the `filterable()`, `indexAttributes()` and `perimeter()` attributes of the resource and on the attributes that extensions declare. It runs once per engine query, after `ScoutEngine::perimeter()` and before the filters, sorts and instructions of the client, for searches, `Rest::search()` and actions on their results, also behind `withoutPerimeter()`. Its conditions are AND-ed with the others: on a single-value attribute, `whereIn()` lists intersect and `whereNotIn()` lists add up, so a client filter cannot bring back a value it excludes (lists of strings follow their own rules, below). `matchNothing()` gives an empty page without calling the engine, and an action then runs on no row. Every method of `$context->query` returns it, `matchNothing()` included, and a condition that the engine query refuses throws `InvalidEngineExtensionException`, which names the extension (its name and its class), quotes the refusal and keeps it as its previous exception. `$context->user` is the user of the request, `null` for a guest. `perimeter()` or `withoutPerimeter()` is still required: an extension does not stand for it. On the Scout `database` and `collection` drivers, `RestrictsQueries` restrictions apply in the SQL of the engine query, each in its own where group with the same checks, and the total counts them; `perimeterQuery()` still does not apply there. The `null` driver returns no row, and a `RestrictsQueries` extension is never refused on it; like `collection` and `database`, it does not compare lists of strings, so a `whereIn()` or `whereNotIn()` on a list throws there. Pages trust the engine: on every engine, the rows of a page load by key without the `RestrictsQueries` restrictions and without `perimeterQuery()`, so a row that a stale index still matches is shown until the index is updated. On an engine with its own index (Meilisearch, Typesense, Algolia, Turbopuffer), keep the index in sync: set `scout.after_commit` to `true`, and leave `scout.queue` off for a model whose perimeter or restrictions keep rows from some users. On such an engine, a mass `query()->update()`, or a change in another table that an indexed attribute comes from (permissions, membership, a `readers` list), never reindexes by itself: call `searchable()` on the affected models, or run `scout:import`. Until then, a change carried by the index (an indexed attribute of the row) has no effect on the pages, while a condition that `restrictEngine()` reads live, such as a `whereIn()` on keys read from the database, applies at once. On the Scout `database` and `collection` drivers, the perimeter and the restrictions run on the live table, so a change applies at once. On a row that the index still matches but a restriction now excludes, the write gates (`update`, `delete`, `restore`, `forceDelete`) answer `false`, since they read the `RestrictsQueries` restrictions again, while `view` and the custom gates give the answer of the policy; an action skips such a row, without a `403`: it answers `200` and leaves the row out of `impacted`. On a search engine page, `searched()` can receive a row that the `RestrictsQueries` restrictions would exclude while the index still matches it, since the engine is the proof. Actions on search results, queued or not, still read their keys through the `RestrictsQueries` restrictions (never through `perimeterQuery()`), in the request and in the worker: a row that the index still matches but a restriction now excludes is not handed to the action, to its batch or to `authorizeEach()`. On another engine, a text search on a resource that a `RestrictsQueries` extension restricts throws `InvalidTextSearchException` unless that extension also implements `RestrictsEngineQueries`; the message names the extension and its class and the ways out, among them adding the class to `rest.disabled_extensions`, and `rest:check` reports it in its `rows` section, for a `ScoutEngine` and for another `EngineTextSearch`, with the Scout driver of the environment it runs in: run it in CI with the driver of production. `$context->rowsRestrictedInSql` says whether the `RestrictsQueries` restriction of the same extension already applies in the SQL of the engine query; it is `false` for an extension that does not implement `RestrictsQueries`. `$context->comparesColumns` is `true` when Scout compares each condition with a column of the model table (the `database` and `collection` drivers, or a profile that implements `ComparesColumns`). `$context->engine` is the engine instance that runs the query, the Scout engine of the model, as in `EngineProfileContext::$engine`, so an extension can write conditions for one engine (`$context->engine instanceof MeilisearchEngine`).
- `DeclaresIndexAttributes::indexAttributes(IndexAttributesContext $context)` declares index attributes for engine restrictions, `perimeter()` and instructions, never for clients: they stay out of the client grammar, `/details` and the OpenAPI document. They keep their real name and follow the rules of `filterable()`. A name that `filterable()` declares throws `Lomkit\Rest\Exceptions\InvalidEngineExtensionException`, and so does a name that `ScoutEngine::indexAttributes()`, `perimeter()` or another extension declares with another field type or list marker, with a message that names the list of the resource (`the indexAttributes() list` or `the perimeter() list`); the same declaration is accepted, and the one of the resource (`indexAttributes()` or `perimeter()`), else of the first extension by name, is used. `StringListAttribute::make('readers')` declares a list of strings: `whereIn()` keeps the rows that share at least one value with the list and `whereNotIn()` the rows that share none. Two or more `whereIn()` lists on one list attribute keep the rows that share at least one value with each list: an AND of the memberships, whichever source sets them (`ScoutEngine::perimeter()`, the `RestrictsEngineQueries` restrictions and the instructions), so no list widens another. When one list holds the other, only the narrower one is sent, which gives the same rows with a shorter filter; otherwise each further list joins the native filter as its own condition, AND-ed at the top level: `(readers:=[...]) && (readers:=[...])` on Typesense, `(readers IN [...]) AND (readers IN [...])` on Meilisearch, two `ContainsAny` under `And` on Turbopuffer. This needs the internal `FiltersWithGroups` of the built-in Typesense, Meilisearch and Turbopuffer profiles: on Algolia, and on a profile that an extension provides, two lists that neither holds still throw `Lomkit\Rest\Exceptions\ConflictingListsException`, whose message names the sources of both lists, the attribute and the engine, and such a list set by an instruction answers `422` on `search.instructions.N` ("The search.instructions.N field restricts a list with values that neither hold nor are held by the list that the search already keeps, and the search engine cannot require both lists.", the translation key `rest::validation.engine_list_conflict`). The message does not name the list, but a client can still tell a `422` from a `200` by the values it sends to an instruction: on an engine without groups, an instruction must not take client values for a list that the perimeter or a restriction also restricts. The `database`, `collection` and `null` profiles do not match lists at all. Lists on a single-value attribute still intersect, and `whereNotIn()` lists still add up. A list can be declared on every engine, but comparing it (`whereIn()`, `whereNotIn()`) on an engine whose profile does not implement `MatchesStringLists` throws `InvalidEngineQueryException` (`InvalidEngineExtensionException` when an extension compares it): the built-in profiles of Algolia, Meilisearch, Typesense and Turbopuffer implement it, and a provided profile matches lists when it implements it. On Typesense, `whereNotIn()` sends `readers:!=[...]` on a `string[]` field, checked with Typesense Server 29.0 and 30.1. On Turbopuffer, a list is matched with `ContainsAny` and excluded with `NotContainsAny` on a `[]string` attribute, following the Turbopuffer filter reference: `whereIn()` sends `['readers', 'ContainsAny', [...]]` and `whereNotIn()` `['readers', 'NotContainsAny', [...]]` in the `filters` option that the package owns, and Scout ANDs them with its own filters in the ranked query and in the count. `$context->matchesStringLists` says whether the engine matches lists, in the contexts of both kinds. The package cannot check that `toSearchableArray()` and the index settings hold these attributes.
- `ScoutEngine::indexAttributes(array $attributes)` declares the server-only index attributes of a resource: fields (`ID`, `Integer`, `Number`, `Boolean`, `Text` or `Enum`, with the rules of `filterable()`), names of fields of the resource, and lists of strings with `StringListAttribute::make('name_prefixes')`. `ScoutEngine::perimeter()`, the `RestrictsEngineQueries` restrictions and the instructions that implement `AppliesToEngine` compare them, such as `$query->whereIn('name_prefixes', ['re'])` in `handleEngine()`; clients never do: they stay out of the client grammar, client filters and sorts (a client that names one gets the `422` of an unknown name), `/details` and the OpenAPI document. A second call replaces the list, as `filterable()` does. It works behind `withoutPerimeter()` and does not replace the perimeter: `perimeter()` or `withoutPerimeter()` is still required. A name declared twice, in `indexAttributes()`, in `filterable()` or in the second argument of `perimeter()`, throws `InvalidTextSearchException`, and `__soft_deleted` stays reserved. An extension that implements `DeclaresIndexAttributes` may declare the same attribute the same way, and the declaration of the resource is used; another field type or list marker throws `InvalidEngineExtensionException`, whose message names the `indexAttributes()` list. A list is declared on every engine, but comparing it on an engine whose profile does not implement `MatchesStringLists`, such as the Scout `collection`, `database` and `null` drivers, throws `InvalidEngineQueryException`, which names `ScoutEngine::perimeter()` or the instruction that compares it and says that the engine cannot compare a list (`InvalidEngineExtensionException` when an extension compares it: it names the extension and wraps that exception). A perimeter or an instruction that compares a list is portable only to engines that match lists. `NarrowsFields` cannot hide a field that `indexAttributes()` declares or names, and may hide a field whose name only a `StringListAttribute` shares, since a list is not a field of the resource. `indexAttributes()` does not change `toSearchableArray()` or the settings of the index: index each attribute yourself, as a filterable attribute of the engine (a `string[]` field on Typesense, a filterable attribute on Meilisearch). `rest:check` reports a conflict between the attributes of the resource and those of an extension as a `rows` problem, instead of stopping on the exception.
- Deprecated: the second argument of `ScoutEngine::perimeter(Closure $perimeter, array $attributes = [])`. It keeps working in 3.x, without a runtime warning, and will be removed in 4.0: move its attributes to `indexAttributes()`, which also takes lists of strings. Until then its entries add up with those of `indexAttributes()`, a name in both throws, and a second call to `perimeter()` replaces its own list and keeps the `indexAttributes()` list.
- `ProvidesEngineProfiles::engineProfile(EngineProfileContext $context)` returns the `EngineProfile` of a Scout engine, or `null`. The package asks the extensions before its own profiles, so an extension can also replace the profile of a built-in engine, and two extensions that provide a profile for one engine throw. `EngineProfile` keeps its 3.5 methods, so a profile written for 3.5 still works: its `page()` runs the Scout query and returns an `EnginePage` (the keys of the page in engine order and the total), and `literal()` an `EngineLiteral` that writes a value into an engine filter; the skill describes each method. A profile states more through optional interfaces of `Lomkit\Rest\Text\Engine\Profiles`: `MatchesStringLists` when the engine matches lists of strings, `ComparesColumns` when it compares conditions with the columns of the model table, and `AppliesRowRestrictions` when it runs SQL: its `restrictedPage()` receives a `RowRestriction` and must apply it to the query it runs: one that returns rows without calling `apply()` makes the search throw `InvalidEngineQueryException`. A page takes the keys that `restrictedPage()` returns as they are, without reading the restrictions again. `restrictedPage()` is only called when a `RestrictsQueries` restriction applies; `page()` serves every other search. A provided profile that implements `MatchesStringLists` gets its lists through Scout's `whereIn()` and `whereNotIn()`, which Scout sends to Turbopuffer as `In` and `NotIn`: a profile that replaces the built-in Turbopuffer one no longer sends `ContainsAny` and `NotContainsAny`. `InvalidEngineQueryException::undeclaredAttribute()` now also names `DeclaresIndexAttributes`.
- Breaking for code that builds engine conditions itself: `Lomkit\Rest\Text\Engine\IndexConditions` is internal now, and its constructor takes the class of the searched resource. Build engine conditions through `EngineQuery`.
- Four extension kinds act on authorization, and a resource can prepare and version its row checks. The authorization kinds throw `Lomkit\Rest\Exceptions\InvalidAuthorizationExtensionException`, which extends `ExtensionException` too: each message names the extension by its name and the class it is registered with, and `concerns($class)` tells whether an error is about that extension class. A resource can override `prepareAuthorization(PendingChecks $checks): void` (`Lomkit\Rest\Authorization\PendingChecks`); the default does nothing. `$checks->resource` is the resource, `$checks->ability` the exact ability that the Gate checks, `$checks->rows` an `Illuminate\Database\Eloquent\Collection` of the rows about to be checked for it, and `$checks->user` the user that the policies run for, `null` for a guest, also in `Rest::search()->as($user)`. `PreparesRowChecks::prepareRowChecks(PendingChecks $checks)` receives the same object, after the hook, in name order. The hook and these extensions may run zero or more times per request, each time with a part of the rows: rows of one resource class at several levels of a page share a call, and a single check is a call with one row. They must be idempotent, decide nothing and change none of the rows they receive: the policy still runs for each row, with `Gate::before()`, an overridden `authorizedTo()` and the `Response` of the policy. Only stored, unchanged rows checked alone reach them. Rows already decided in the request or read from `authorizationCache()`, class-level checks (`viewAny`, `create`), drafts, the `update` checks of a mutation and the link abilities never do. Use them for data that is not a relation of the row, such as a permission table read once for all rows, and key what they store by user and row key. The rows are the rendered models: an extension that changes an attribute (compared strictly with its stored value; reading it through a cast is not a change, also when the cast encrypts it again or the app keeps previous keys), replaces or drops a relation loaded before the preparation or changes its models, at any depth, changes the settings that decide where and how a row is written (`exists`, table, connection, key name, casts, timestamps), or changes the list of rows throws `Lomkit\Rest\Exceptions\InvalidAuthorizationExtensionException`. The hook must not change them either, but the hook itself is not checked: the reference state of each extension is taken after the hook, and a relation counts as loaded before the preparation when it was loaded before the hook. The check catches mistakes and is not a sandbox: an extension runs in the process with full access, and the check does not read the attributes of related models. An exception thrown by the hook or an extension stops the request before any policy of that batch runs. A resource with neither the hook nor such an extension does no preparation work.
- A resource can override `versionAuthorization(RowVersions $versions): void` (`Lomkit\Rest\Authorization\RowVersions`); the default does nothing. `VersionsRowChecks::versionRowChecks(RowVersions $versions)` receives the same object, after the hook, in name order. They add to the key of a kept decision the versions of the rows that the decision depends on, such as the folder whose permissions a document inherits or a row of a grant table: when such a row changes, the key changes and the policy runs again, before the decision expires and without `forgetAuthorizations()`. `$versions->resource` is the resource, `$versions->ability` the exact ability that the Gate checks, `$versions->rows` an `Illuminate\Database\Eloquent\Collection` of the stored rows whose decision key is being built, and `$versions->user` the user that the policies run for, `null` for a guest, also in `Rest::search()->as($user)`. `$versions->add($row, 'folder', $version)` adds a `DateTimeInterface`, an integer or a string to the key of the decisions on `$row`, under the key as given from the hook and under `{name}.folder` from an extension. The versions of a row are sorted by key, so the order of the hook and the extensions never shows. A `DateTimeInterface` version follows the rule of the row's own `updated_at`: one not before the second in which the request started keeps no decision on that row in this request, and so do two values for one key of a row. They run only to build the key of a kept decision (a stored row, an ability that `authorizationCache()` lists, the cache enabled), once per resource class, ability and user for all the rows of one cache read, before the lookup, and the decisions that the policies take after it are written with the same versions. In a check on more than one model, such as a link ability (`attachTag`), every model whose `updated_at` enters the key gets the versions of its own resource class, collected per resource class and ability: on a link check of `mutate`, the related row goes to the hook and the extensions of the related resource (a tag to the tag resource), with the ability of the check. A check that app code makes with `authorizedTo($ability, $model, [$related])` does not tell the resource of `$related`, so there every model goes to the resource of the check: filter `rows` by class. A key that is not 1 to 64 letters, digits or underscores starting with a letter, and a version for a model that is not in `rows`, throw `InvalidResourceException` from the hook and `InvalidAuthorizationExtensionException` from an extension, which names the extension by its name and the class it is registered with. They must be idempotent and decide nothing: the policy still runs on every row whose decision is not kept. They must change none of the rows, as `PreparesRowChecks` defines a change: a change throws `InvalidAuthorizationExtensionException` from an extension and `InvalidResourceException` from the hook. An exception thrown by them stops the request before any policy of that batch runs. Without the hook and without such an extension, nothing runs and the keys do not change. A version follows Eloquent writes only: a grant written by the query builder that does not touch the folder needs a version of its own, or `Rest::forgetAuthorizations()`. Documents that inherit the permissions of their folder add its `updated_at`:

  ```php
  use Lomkit\Rest\Authorization\RowVersions;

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
- `ContributesCacheContext::contributeCacheContext(CacheContributionContext $context)` adds items to the cache key of the authorization decisions and metric results of a resource. `$context->put('tenant', 7)` stores an integer, a float, a string, a boolean or `null` under `{name}.tenant`, where `{name}` is what `name()` of the extension class returns, next to the values of `authorizationCacheContext()`, so another tenant or another rules version never reads a kept decision or result. `$context->shorten('view', 30)` keeps the decisions of an ability for 30 seconds at most, and `$context->forget('view')` keeps none. An extension never adds an ability that `authorizationCache()` does not list: it ignores such an ability. It never lengthens a duration. The durations of `cacheFor()` do not change: they are not abilities. A key that is not 1 to 64 letters, digits or underscores starting with a letter, a float that is not finite, a duration below 1 second and a key that `authorizationCacheContext()` already returns throw `InvalidAuthorizationExtensionException`. Without items, the cache keys do not change. A tenant that does not come from the user (a subdomain, a header, a job payload) is not in these keys by itself: add it with `$context->put()`.
- `DeclaresGates::gates(GatesContext $context)` adds gates to a resource, with the rules of `gates()`. It receives the resource class only. Its gates come after the gates of the resource, in name order, in `/details`, `search.gates` and the OpenAPI document. A gate that two lists declare is listed once, and a misdeclared gate throws `InvalidAuthorizationExtensionException`, naming the extension by its name and its class. A resource that turns its gates off lists none.
- `CacheContext`, `CachedAbilities` and `DecisionBatch` of `Lomkit\Rest\Authorization` and the constructor of `Authorizer` are internal, and `CacheContext::of()` and `CachedAbilities::of()` change their signatures.
- `ActionRows`, `CheckedKeys`, `CheckedRows`, `ChunkedRows`, `KeyChunks` and `NoRows` of `Lomkit\Rest\Actions\Rows`, and `EngineTargets` and `RowChecks` of `Lomkit\Rest\Actions`, are internal: `ActionRows` gains `keyOf()`, and the constructor of `CheckedKeys` and `ChunkedRows::of()` change their signatures.
- `NarrowsFields::narrowFields(FieldsContext $context)` narrows the fields of a resource for the user of the request: `$context->hide('salary')`, `readOnly()`, `unfilterable()` and `unsortable()` take field names, `$context->declares('salary')` tells whether `fields()` declares one, `$context->resource` is the resource and `$context->user` the user, `null` for a guest. It only takes away, in any extension order. It runs once per request and resource, before any write; on `operate`, when the body is validated (also without a `search`), before the action reads any row, and the fields of an action are never narrowed. A hidden field is gone from search filters at every depth and through relations, sorts, selects, includes, aggregates, rendered rows, `/details`, mutate validation and writes, and the grammar of a search engine: a request that names it gets the answer of a field that `fields()` does not declare, and the `rules()`, `createRules()` and `updateRules()` keys of a hidden field no longer apply. A read-only, unfilterable or unsortable field behaves as one that declares `readonly()`, `filterable(false)` or `sortable(false)`, and a read-only foreign key, like a declared one, is still written by a nested `attach` or `detach` of its relation. An unknown name, and hiding the model key, the row version of a `versioned()` resource, a `searchable()` field of a SQL text search or a field that `ScoutEngine::perimeter()` or `ScoutEngine::indexAttributes()` declares or names, throw `Lomkit\Rest\Exceptions\InvalidFieldExtensionException`, which extends `ExtensionException` too: each message names the extension by its name and the class it is registered with, also when the container builds a subclass, and `concerns($class)` tells whether an error is about that class. A search engine still matches `search.text` against a hidden value that `toSearchableArray()` indexes: keep it out of the index. The column of a hidden field is still loaded for policies and gates, also when the client sends `selects`, and never renders. The OpenAPI document is built without a user and lists the declared fields. Metrics, scopes, instructions and the callbacks of fields still read every column. A visible field derived from a hidden one (`resolveUsing()`, `requires()`) and `defaultOrderBy()` on a hidden column still show what they read, and `Rest::search()` narrows for the user of `as()`.
- `AddsRouteMiddleware::routeMiddleware(RouteMiddlewareContext $context)` returns middleware for the routes of an endpoint (`$context->resource`, `$context->endpoint`, `$context->controller`, `$context->routeName`): they come after the package, resource and endpoint middleware and before the middleware of an action or a metric, in extension name order, each once. An extension can only add: the exclusions of the app and of actions still apply to its middleware. A list item that is not a non-empty string throws `Lomkit\Rest\Exceptions\InvalidRouteExtensionException`, which extends `ExtensionException` and names the extension and its registered class. The middleware is written into the routes when they register, so run `php artisan route:cache` again after you add, remove or change an extension, and a test suite with `WithCachedRoutes` keeps the middleware of its first test. When routes register, the package keeps only the enabled entries whose class implements `AddsRouteMiddleware` or is bound in the container, once for all `Rest::resource()` calls and without a user, and skips the classes of `disabled_extensions`. A bound entry of another kind is built first, and its name is read only when the built extension adds route middleware. The name of any other entry is not read there, so an invalid entry of another kind does not stop the routes, migrations or `rest:check`, and the request that needs it refuses it. An invalid `AddsRouteMiddleware` class, or a name that two kept classes share, stops the registration with a message that names those classes: add one of them to `disabled_extensions`, or extend one and override `name()`. A name shared with a class of another kind is refused by the request, not by the routes. A `rest.extensions` value that is not a list stops the registration when it holds an `AddsRouteMiddleware` class, and so does a `rest.disabled_extensions` value that is not a list when an `AddsRouteMiddleware` entry is kept, since the routes cannot tell what it disables; any other value that is not a list is left to the request and `rest:check`.
- Three extension kinds act on writes and reads. The rows that they receive (`rows`, and the `model` of each `WrittenRow`) are copies: the package never saves them and a change to them does not reach the response, but `save()` on a copy still writes it. `$context->user` is the user itself, not a copy. A copy can hold columns that the response does not render: `alwaysSelect()` and `AugmentsQueries` columns, and the columns of the fields that `NarrowsFields` hides, which are loaded for the policies.
- `GuardsWrites::guardWrite(WriteGuardContext $context)` can refuse a write: `$context->refuse('The monthly quota is reached.', 429)` answers `{"message": "The monthly quota is reached."}` with that status (403 by default, already documented as `RestForbidden`; document another status with `DocumentsExtension`, never `409`, `422` or `428`, which `refuse()` rejects), rolls the transaction back and does not run it again. It throws `Lomkit\Rest\Exceptions\WriteRefused`, whose `$extension` holds the extension name and `$reason` that text; its exception message is `The [quota] extension refused the write.` It runs at the head of each write transaction, after the entry checks, the row checks and the confirmation (the link checks of a row that a mutation creates need its key and run later, so a refusal answers before their `403`): on `mutate` before `mutatingAll()`, on `destroy`, `restore` and `forceDestroy` before `destroyingAll()` and its twins, on an action at the head of each transaction (each chunk, each row with `ActionTransaction::Row`), in the request or in the queued worker, before each chunk of a `Whole` run inside its transaction, in the request, and before each `handle()` with `ActionTransaction::None`. The context gives `resource`, `endpoint`, `user`, the `entries` of a mutation, the `rows` of the transaction (the rows of the chunk for an action), and the `action` and `fields` of an action. On `mutate` it runs once for each resource that the request reaches, with the entries and stored rows of that resource (the rows that a `sync` detaches included), so the extensions of a related resource also see its nested entries. A deadlock retry runs it again with a new context, so it must have no side effects. It never runs under Precognition. Extensions run in name order and the first refusal answers. The status is `403`, another client error status from 400 to 499 such as `423` or `429`, or `503`, and a third argument adds headers: `$context->refuse('The archive is under maintenance.', 503, ['Retry-After' => '600'])`. `409`, `422` and `428`, which the package answers with another body, and any other status throw `Lomkit\Rest\Exceptions\InvalidWriteExtensionException`, which extends `ExtensionException` too: its message names the extension by its name and the class it is registered with, also when the container builds a subclass, and `concerns($class)` tells whether it is about that class. The chunks or rows of an action committed before a refusal stay written, and so do the `handle()` calls that ran before it with `ActionTransaction::None`. With `ActionTransaction::Row`, `beforeRow()` runs before the guard, outside the transaction, so a refusal does not undo it. A queued action is guarded in the request for each chunk, and its jobs are queued only once every chunk passed, after `operated()`, so a refusal queues nothing; each job is guarded again in the worker, where a refusal fails the job without a retry, whatever its `$tries`.
- `ObservesWrites::observeWrite(WriteObservationContext $context)` is notified once after the commit of each write transaction, never for an attempt or a write that rolls back: `operations` and `written` (`Lomkit\Rest\Mutations\WrittenRow`: `resource`, `entry`, `model`) for a mutation, once for each resource that it wrote, with the written rows of that resource (and the rows that a `sync` detaches), `rows` for `destroy`, `restore` and `forceDestroy`, and `action`, `fields`, `impacted` and `rows` for each transaction of an action, in the worker for a queued action. It waits for the commit of a transaction of the app on the connection of the resource; a transaction on another connection does not delay it. When the container's `db.transactions` differs from the connection's transactions manager (an Octane app whose warm list leaves it out), the notification is deferred through `Connection::afterCommit()`, which attaches it to the last pending transaction of that manager, on any connection: a transaction on another connection opened after the app's transaction can then release or keep it. An exception that it throws is reported with `report()`, the next extension still runs and the response does not change.
- `ObservesReads::observeRead(ReadObservationContext $context)` is notified after an HTTP search, with the page `rows`, `total`, `page` and `perPage`; after a metric, computed or read from the cache, with the `metric` and its `result`; and after `/details` with the `details`; `rows`, `total`, `page` and `perPage` are `null` for a metric and `/details`, and `metric`, `result` and `details` are `null` where they do not apply. Only the HTTP endpoints notify: `Rest::search()` notifies nothing, whether through `page()`, `render()` or `lazy()`, since the app observes its own calls. On a search engine page, the rows can hold a row that the `RestrictsQueries` restrictions would exclude while the index still matches it, since the engine is the proof. Its exceptions reach the caller.
- Four extension kinds act on responses, the OpenAPI document and `rest:check`: `AddsSearchMeta`, `AddsDetailsMeta`, `DocumentsExtension` and `ChecksResources`.
- `AddsSearchMeta::searchMeta(SearchMetaContext $context)` returns keys that a search page renders under `meta.{name}`, an object, `{}` when empty, after the `searchMeta()` keys of the resource and `instructions`, extensions in name order. It runs on the received page, after `searched()` and `searchMeta()` of the resource, for HTTP searches and `Rest::search()->page()` and `render()`, not `lazy()` nor the includes: `$context->rows` are copies of the rows of the page, with `$context->total`, `$context->page`, `$context->perPage`, `$context->search` (the `SearchContext` of the search), `$context->resource` and `$context->user`, `null` for a guest. Reading a column that the search did not load throws `MissingColumnException`. On a search engine page, the rows can hold a row that the `RestrictsQueries` restrictions would exclude while the index still matches it, since the engine is the proof. The rows can hold columns that the response does not render (`alwaysSelect()` and `AugmentsQueries` columns, and the columns of the fields that `NarrowsFields` hides, loaded for the policies): keep them out of the meta, which the client receives. A `searchMeta()` or `detailsMeta()` key of the resource that equals the name of an extension that adds meta, an extension that adds search meta named `instructions` or like `rest.gates.key`, and a value that JSON cannot encode (an object that is not `stdClass`, `JsonSerializable` or a backed enum, a model, an Eloquent collection or a `JsonResource` (a `ResourceCollection` too), also inside a collection, a paginator or what the `jsonSerialize()` of another value returns (a `Fluent`, a DTO), a pure enum, a float that is not finite, a string or key that is not UTF-8, an object that holds itself, a value nested deeper than 256 levels, or a `jsonSerialize()` result that JSON refuses) throw `Lomkit\Rest\Exceptions\InvalidMetaExtensionException`, which extends `ExtensionException` too: each message names the extension by its name and the class it is registered with, also when the container builds a subclass, and `concerns($class)` tells whether it is about that class. A taken name is settled with another `name()`: the package returns another one, or the app lists a subclass that overrides `name()` in `extensions` and the package class in `disabled_extensions`. `rest:check` reports such a name for each reached resource.
- `AddsDetailsMeta::detailsMeta(DetailsMetaContext $context)` does the same under `meta.{name}` of `/details`, after the `detailsMeta()` keys, for the user of the request, and in `json_encode($resource)` for the user of its context. The same names and values are refused, with the same exception.
- `DocumentsExtension::documentOperation(OperationDocumentationContext $context)` and `documentMeta(MetaDocumentationContext $context)` document an extension in the OpenAPI document, one method per moment of the document. `documentOperation()` runs at the end of each operation of the document, after the responses of the package, with the resource class, `endpoint`, `declaration` and `authenticates`: `$context->response(429, 'Exceeded', 'The monthly quota is reached', $body)` adds the shared response `quota.Exceeded`, and `$context->documents(429)` tells whether the operation has that status. A response name holds one status and one content: the same name with another one throws `Lomkit\Rest\Exceptions\InvalidDocumentationException`, and so does a body changed after `response()` received it. A status from 400 to 599 only, and one response per status: a status that the package or another extension documents throws `Lomkit\Rest\Exceptions\InvalidDocumentationExtensionException` (an `ExtensionException` too, which names the extension by its name and its registered class, with `concerns($class)`), and so do a response name that is not letters and digits and a search (or details) meta schema of an extension that does not implement `AddsSearchMeta` (or `AddsDetailsMeta`). The responses stay sorted by status. `documentMeta()` gives the schema of the meta of the extension with `searchMeta(ObjectType $schema)` and `detailsMeta(ObjectType $schema)`. Each extension that adds meta is one required property of the meta schema, since its key always renders (`{}` when empty), an open object without a schema, and the meta of a resource without `searchMeta()` stays closed to other keys. Without these extensions the document does not change.
- `ChecksResources::checkResource(ResourceCheckContext $context)` adds checks to `rest:check` for each resource that the checked controllers reach. `$context->resource` is the resource instance, built in the context of `rest:check` like the resource of `RestrictionContext` and `FieldsContext`, so a check can call `text()`, `fields()` or `relations()`; `$context->resource::class` is its class. A resource that cannot be built is one `declarations` problem that names its class, the relations that reach it and the error: no check runs on it, and the other resources are still checked. `$context->problem('...')` reports one, and an exception that a check or its `appliesTo()` throws is a problem that names the extension by its name and its registered class. They show under `extension checks` and the new `extension_checks` key of `--json`; they share the extensions that the other checks build.
- `rest:check` names the `RestrictsQueries` extensions that restrict the rows of each resource (the new `rows.restricted` key, `restricted by acl` lines and a count in the `rows` summary). A resource without `perimeterQuery()` or `#[WithoutPerimeter]` is still a problem when only plain `RestrictsQueries` extensions restrict it, and the problem then names the extensions. It passes when at least one `ProvidesPerimeter` extension that applies to it restricts it: it gets a `perimeter from acl` line, an entry of the new `rows.extension_perimeter` key (`{resource, extensions}`, with the `ProvidesPerimeter` extensions only, next to `rows.restricted`) and its own count in the `rows` summary (`1 with a perimeter from extensions`). A resource that overrides `perimeterQuery()` or carries `#[WithoutPerimeter]` keeps its report. `rest:check` reads the config of the environment it runs in: there, a `ProvidesPerimeter` extension that is disabled, or whose `appliesTo()` leaves the resource out, brings the problem back, so run it with the extensions of production. A `RestrictsQueries` extension whose `appliesTo()` throws for a resource is a `rows` problem that names it; the extensions that answer are still named for that resource, and the other resources are still checked.
- `ScoutEngine::servesLists(bool $serves = true)` lets the lists of a resource run on its search engine when the request asks for it. It forces nothing: a search without text, or with a blank text, still runs the normal SQL search of the resource, with its whole grammar, `perimeterQuery()` and the `RestrictsQueries` restrictions, as in 3.5, unless its body sends `"source": "engine"` at the root of `search`. `source` takes `engine` or `database`, the default of a list, which names the SQL search of the resource, not the Scout `database` driver. A filled text always runs on the engine: `"source": "engine"` is accepted with it, and `"source": "database"` with it answers 422 under `search.source` with "The search.source field cannot be database with a text: a text search runs on the search engine." (the translation key `rest::validation.source_with_text`). The key applies to HTTP searches, to the bodies of `Rest::search()->page()`, `render()` and `lazy()`, and to the actions whose target is the search, queued or not, batched or not: their rows come from the engine with `"source": "engine"`, and from the SQL search otherwise (see the `lazy()` bullet below). With `"source": "engine"` and no text, the engine runs its match-all query with the filters, sorts, page and total of the request, and the rows of the page load by key in SQL, as for a text search, without the `RestrictsQueries` restrictions, which reach the engine through `RestrictsEngineQueries`: `perimeterQuery()` does not apply to these engine lists, so every condition that keeps rows from some users must be in `perimeter()` or in a `RestrictsEngineQueries` extension. `rest:check` notes each resource that serves its lists and overrides `perimeterQuery()`, without failing: mirror that perimeter in `ScoutEngine::perimeter()`. `trashed` needs an index that keeps the trashed rows (`scout.soft_delete`), and is refused with the same 422 otherwise. `perimeter()` or `withoutPerimeter()` stays required; `RestrictsEngineQueries` and `DeclaresIndexAttributes` apply as for a text search, and so does the refusal of a `RestrictsQueries` extension that does not reach the engine. To keep one vocabulary for both sources, index the related values that clients filter on as flat attributes, and write the scopes that clients need as instructions that implement `AppliesToEngine`.
- Without text, an engine list (`"source": "engine"`) takes the grammar of the engine: filters on `filterable()` attributes, sorts on `sortable()` attributes, `page`, `limit`, `trashed`, the instructions that implement `AppliesToEngine`, and `includes`, `aggregates`, `selects` and `gates`, which run in SQL on the rows of the page. A scope, a relation path in a filter or a sort, an attribute outside the grammar of the engine, an instruction that does not apply to the engine and `@relevance` without text answer 422 with "The search.scopes field is refused: a list sent with source engine runs on the search engine, which does not run it." (the translation key `rest::validation.served_list`). A refused engine list never falls back to SQL.
- An engine list sent without a sort is ordered descending, as a SQL search is: on the attribute of `ScoutEngine::tieBreaker()` when the resource declares one, otherwise on the scout key when the engine can sort on it, so that pages do not overlap. The `database`, `collection` and `null` engines and Turbopuffer always sort on the key; Meilisearch and Typesense do when `sortable()` declares it. On `database`, `collection` and `null`, the key is also the implicit tie-breaker of an engine list that the client sorts: it ends the sorts, descending, like the key that ends every SQL order. Otherwise the engine list keeps the order of the engine, and Algolia has no stable order without a sort. An engine list does not apply the `defaultOrderBy()` of the resource, which the engine cannot run: declare `tieBreaker()` instead, and `rest:check` notes a resource that overrides it. A text search keeps its relevance order.
- `ScoutEngine::tieBreaker(string $attribute)` names a unique attribute of the index that the engine sorts, for a resource that serves its lists. An engine list sent without a sort follows it, descending, and an engine list that the client sorts ends its sorts on it, descending, unless a requested sort already holds it, so that rows with equal sort values keep one order across pages. The package cannot check that the attribute is unique: values that two rows share bring the ties back. The attribute needs no `filterable()` or `sortable()` entry and follows the name rules of the index attributes, and the index must sort it: `sort: true` in the Typesense schema (a string field too), `sortableAttributes` on Meilisearch. A ULID or UUID v7 key is unique and ordered by time, so a string copy of the key makes a natural tie-breaker, and `desc` on it reads the newest rows first, as the default order of a SQL search does. SQL lists end on the key `desc`: for both sources to order ties the same way, choose that string copy of the key as tie-breaker, and index sorted attributes with the precision of their column (a timestamp indexed to the second does not order rows of the same second like the database). Typesense takes 3 sorts: the tie-breaker keeps one, so the client sends 2 at most and `max_list_sorts` is `2`. Meilisearch, `database`, `collection` and `null` take any number of sorts and always append it. Turbopuffer takes one sort without text: the tie-breaker orders the engine lists sent without a sort, and is not appended behind a client sort, whose order is then stable only when the sorted attribute is unique. Algolia takes no sort without text: `tieBreaker()` there throws `InvalidTextSearchException` at the first search, with a message that names the resource and the fix (a `customRanking` that ends on a unique attribute), and `rest:check` reports it as a problem. `tieBreaker()` without `servesLists()` throws `InvalidTextSearchException` too, since a text search keeps its relevance order. A profile provided by an extension follows the same rule from its `listSortKeys()`: `PHP_INT_MAX` appends the tie-breaker, a bound above 1 keeps one sort for it, 1 uses it for the lists sent without a sort only, and 0 refuses it.
- `Lomkit\Rest\Text\Engine\Profiles\ListsWithoutText` is a new optional interface of engine profiles, checked with `instanceof` like `MatchesStringLists`: `matchAll(): string` returns the query that matches every document of the engine, and `listSortKeys(): int` the most sorts of a search without text (`PHP_INT_MAX` when unbounded). The built-in profiles implement it: Typesense (`*`, 3 sorts), Meilisearch (empty query), Algolia (empty query, no sort), Turbopuffer (empty query, one sort, which ranks the documents; `sortable()` is accepted on Turbopuffer for a resource that serves its lists, while a text search still sorts on the text only), database, collection and null. `servesLists()` on an engine whose profile does not implement it throws `InvalidTextSearchException` at the first search of the resource, with a message that names the resource, the engine and the fix, and `rest:check` reports it. `EngineTextSearch::query()` keeps its non-null `TextQuery`: a custom `EngineTextSearch` is not offered lists in 3.6. The `collection` engine loads every matching row to page them: keep it for tests and small tables. The `null` engine answers empty pages.
- Every page of a search on an engine, with or without text, adds `dropped` after `total` (and after `total_capped` when present): the number of rows that the engine returned for the page and that the SQL read by key left out: a row deleted since indexing, or a row that a global scope or `search.trashed` leaves out. They are missing from `data` and still counted in `total`. It is `0` in the normal case; above, the index holds rows that the database no longer serves. The `RestrictsQueries` restrictions do not apply to this read, so they never count in `dropped`: the engine applies them through `RestrictsEngineQueries`. The SQL read stays, for text and list searches alike, with no option to turn it off. A SQL page has no `dropped`.
- `Lomkit\Rest\Query\EngineSearch::rows(array $keys)` reads the keys through the `RestrictsQueries` restrictions, as actions on search results do, unlike the rows of a page, which load without them.
- An engine page adds `total_capped` when the engine caps its total: Turbopuffer answers `true` when its total reaches 10,000, the most that Scout counts. Typesense, Meilisearch and Algolia leave the key out: Scout pages Meilisearch with `page` and `hitsPerPage`, whose `totalHits` stays exact beyond the `pagination.maxTotalHits` of the index (only the pages past that setting come back empty), and Typesense and Algolia report their total without a cap.
- `/details` adds `"lists": true` and `max_list_sorts` to the `engine` block of `text` for a resource that serves its lists, and `tie_breaker` when it declares one, so name an attribute that every client may see. `lists` tells that engine lists are available on request: a search without text that sends `"source": "engine"` follows this block, and one without it keeps the field entries of the SQL search. `max_list_sorts` counts the sorts left to the client in an engine list, `2` on Typesense with a tie-breaker. The block of any other resource does not change. The OpenAPI document gives the search and the action search of such a resource a `oneOf` of two named branches. `{Resource}DatabaseSearch` (and `{Resource}DatabaseActionSearch`) is the default: `source` absent or `database`, the SQL filters, scopes, instructions and sorts, without `@relevance`, the SQL `trashed`, and a `text` whose `value` must be blank (`pattern` `^\s*$`, or `null`). `{Resource}EngineSearch` (and `{Resource}EngineActionSearch`) requires `"source": "engine"`, accepts a text and follows the grammar of the engine: `{Resource}EngineFilter`, `{Resource}EngineSort` (with `@relevance`, for a text), `{Resource}EngineInstruction`, and `scopes` set to `false`. The schemas of every other resource do not change. The page of a resource with a `ScoutEngine` documents `dropped` and `total_capped` as optional.
- `rest:check` adds `engine_lists` to its JSON report (`resources`, `problems` and `notes`) and an `engine lists` section: the resources that serve their lists on request (`"source": "engine"`); as problems, a profile without `ListsWithoutText` and a Scout engine that cannot be resolved; as notes, which never fail the check, a resource that overrides `perimeterQuery()` or `defaultOrderBy()`, which do not apply to its engine lists, the order of engine lists that can repeat or skip rows between pages, and the `null` driver, on which its engine lists are empty. The order notes are: on Typesense, a resource without `tieBreaker()` (declare one, never `id`); on Meilisearch, and on a profile of an extension that sorts without text but not on the key, a resource with neither `tieBreaker()` nor its scout key in `sortable()`; on Turbopuffer, a resource whose `sortable()` holds an attribute other than the key and the tie-breaker, since an engine list that the client sorts keeps no tie-breaker there; on Algolia, that the order follows the ranking of the index (end its `customRanking` on a unique attribute). A declaration that the engine search refuses, such as `tieBreaker()` on Algolia or `id` in `sortable()` on Typesense, is a problem of the `rows` section, for every resource searched through `ScoutEngine`. Run `rest:check` with the Scout driver of production (`SCOUT_DRIVER`). To find them it reads `text()` of the checked resources, and it leaves a `text()` that throws to the other sections.
- `EngineRestriction::whereAny(Closure $group)` lets a `RestrictsEngineQueries` extension group its conditions: `$context->query->whereAny(fn (EngineConditionGroup $group) => $group->where('owner_id', '=', $id)->whereAll(fn (EngineConditionGroup $all) => $all->where('public', '=', true)->whereIn('team_id', $teams)))`. The closure receives a `Lomkit\Rest\Text\Engine\EngineConditionGroup`, which offers `where()`, `whereIn()`, `whereNotIn()`, `whereAll()` for a group whose conditions are AND-ed and `whereAny()` for a group whose conditions are OR-ed. The whole group is one condition of the extension, AND-ed with every other restriction, the perimeter, the instructions, the lists of strings and the client filters, so an extension widens only within its own condition, never another extension's or the perimeter. A group takes the attributes of the flat methods (the `filterable()`, `indexAttributes()` and `perimeter()` attributes and the attributes that extensions declare), and a list of strings keeps its rule there: `whereIn()` matches a row that shares at least one value, `whereNotIn()` one that shares none. A group without any condition matches nothing, like `matchNothing()`; `whereIn()` with an empty list is false and `whereNotIn()` with one is true, so a true condition in a `whereAny()` group, such as `whereNotIn()` with an excluded list read from the database that comes back empty, removes the whole condition of that extension. A condition added to a group after its closure returned throws `InvalidEngineQueryException`. A refused condition inside a group throws `InvalidEngineExtensionException`, which names the extension, as for the flat methods. Groups need the internal `FiltersWithGroups` of the built-in Typesense, Meilisearch, Turbopuffer, `database`, `collection` and `null` profiles: the new `$context->filtersWithGroups` tells whether the engine accepts them, and `whereAny()` on Algolia, or on a profile that an extension provides (which cannot implement the internal `FiltersWithGroups`), throws `InvalidEngineExtensionException`, which names the extension, its registered class, the resource and the engine. Each built-in profile writes the extension groups into the one native filter, beside the flat conditions and the client block, all joined with `and` at the top level: a search where no extension groups and the client sends no group keeps its filter unchanged.
- `EngineQuery::whereAny(Closure $group)` lets an instruction that implements `AppliesToEngine` group its conditions in `handleEngine()`: `$query->whereAny(fn (EngineConditionGroup $group) => $group->where('status', '=', 'open')->whereIn('assignee_id', $ids))`. The closure receives the same `Lomkit\Rest\Text\Engine\EngineConditionGroup` as an extension, with `where()`, `whereIn()`, `whereNotIn()`, `whereAll()` and `whereAny()`. The group is one condition, AND-ed with the perimeter, the `RestrictsEngineQueries` restrictions, the other conditions of the instructions, the string lists and the client filters, so an instruction never widens past them, whatever value the client sends it; a group without any condition matches nothing. A true member makes the whole group true: `whereNotIn()` with an empty list is true, so inside `whereAny()` an empty list sent by the client removes the condition of the instruction; refuse or replace an empty list before grouping it. `EngineQuery::filtersWithGroups(): bool` tells whether the engine accepts groups, as `$context->filtersWithGroups` does for an extension. On Algolia, and on a profile that an extension provides, `whereAny()` throws `InvalidEngineQueryException`, which names the instruction, the resource and the engine (`ScoutEngine::perimeter()` instead of an instruction when the perimeter calls it): check `filtersWithGroups()` first. There is no `whereAll()` on `EngineQuery`: its conditions are already AND-ed.
- Engine searches, with a text or with `"source": "engine"` on a resource that serves its lists, accept `"type": "or"` and `nested` groups of filters on the built-in Typesense, Meilisearch, Turbopuffer, `database`, `collection` and `null` profiles. Each of them writes the whole native filter of the engine from the flat conditions (the `RestrictsEngineQueries` restrictions, the `ScoutEngine::perimeter()` conditions, the engine instructions, the string lists and the trashed condition) and the tree of the client filters. The interface that these profiles implement, `FiltersWithGroups`, is internal, like the tree that it receives, so it is not one of the optional interfaces of engine profiles: a profile of its own that an extension provides through `ProvidesEngineProfiles` answers 422 for `or` and `nested`, like Algolia.
- The client filters form one parenthesized block, which the native filter joins with `and` to the flat conditions at the top level, so a client `or` never widens what a restriction, the perimeter or an instruction keeps out. `type` joins a filter to the previous one, and `and` binds tighter than `or`, as in the SQL search. A search whose filters hold no `or` and no group keeps sending the conditions as before.
- Typesense receives the whole `filter_by`, with `&&`, `||` and parentheses and the values written as the backtick literals of the existing filters. Meilisearch receives the whole `filter`, with `AND`, `OR` and parentheses, and Scout's own conditions are emptied so that they do not replace it. Turbopuffer receives native `And` and `Or` filters, beside the string lists, which Scout joins with its own conditions. The `database` and `collection` engines add nested `where` groups. The `null` engine accepts groups and answers an empty page. The Algolia profile accepts no groups: its `filters` option is replaced by the filters that Scout writes, so `or` and `nested` keep answering 422 there.
- On Typesense, a search whose query string would pass 3,500 characters now runs through the `/multi_search` endpoint, with the same parameters (less the `null` ones, which the GET leaves out too) and its `collection`, instead of the GET search endpoint, which Typesense refuses above 4,000 characters ("Use the /multi_search end-point for larger payloads"). Long filters come from long lists: many values in a `whereIn()`, many `or` filters from a client, or access conditions in `perimeter()` and the `RestrictsEngineQueries` restrictions. The switch is automatic and takes no option; shorter searches are sent as before, byte for byte, and a vector search (`vector_query`) is left to Scout, which already sends it through `/multi_search`.
- `/multi_search` answers `200` with an error inside its result: the package throws `Lomkit\Rest\Exceptions\EngineSearchException`, which names the collection, the error and its code, keeps the code, and keeps as previous exception the Typesense exception that Scout builds for the same answer of a vector search (`RequestMalformed`, `RequestUnauthorized`, `ObjectNotFound`, `ObjectAlreadyExists`, `ObjectUnprocessable`, `ServiceUnavailable`, else `TypesenseClientError`), so a handler of `TypesenseClientError` still sees it through `getPrevious()`. A missing collection behaves differently on each side of the threshold: under it, Scout creates the collection and the page comes back empty; above it, the search throws `EngineSearchException` (code 404), so a missing index never answers as an empty result there.
- A search-only API key (`documents:search`) may call `/multi_search`, checked with Typesense Server 30.1.
- An application that subclasses Scout's `TypesenseEngine` and overrides `executeSearch()` or `performSearch()` keeps its override under the threshold only: above it, the package runs the search through the builder callback.
- Keep access filters compact all the same: index the keys that may read a row as one `string[]` attribute and match it with one `whereIn()` (`StringListAttribute`, declared in `ScoutEngine::indexAttributes()` or by an extension), rather than many `or` conditions.
- Groups follow the limits of the SQL filters: `rest.limits.depths.filters` for the depth, `sizes.filters` for each list and `totals.filters` for the whole search. Relation paths, relation groups and scopes stay refused in engine searches: to filter on a related value, index it as a flat attribute and declare it in `filterable()`.
- `/details` adds `"groups": true` to the `engine` block of `text` when the profile accepts groups. The OpenAPI document of a resource that serves its lists on such an engine documents `type` (`and` or `or`): its `{Resource}EngineFilter` becomes a `oneOf` of `{Resource}EngineFieldFilter`, the conditions on the attributes, and `{Resource}EngineFilterGroup`, a group with `nested`.
- `Rest::search()->lazy()` reads the searches that run on a search engine, with the same signature: a text search on a `ScoutEngine` resource, which threw `SearchRunException` up to 3.5, and `"source": "engine"` on a resource that serves its lists. `source` keeps the 422 of `page()` on the other resources, and `"source": "database"` still streams in SQL. When `lazy()` is called, it reads every key of the search from the engine, whatever `chunk`: in one page on the Scout `database`, `collection` and `null` drivers, which read locally, and elsewhere in pages of the largest size that the engine takes, 1,000 when its profile sets no bound: 250 on Typesense, 1,000 on Meilisearch, Algolia, Turbopuffer and the profiles that extensions provide. While you iterate, the rows load by chunks of `chunk` keys, in the order of the engine, each once, as the rows of an engine page: with the global scopes of the model and `search.trashed`, without `perimeterQuery()` and without the `RestrictsQueries` restrictions, so `lazy()` returns the rows that the pages of the endpoint show, through `ScoutEngine::perimeter()` and the `RestrictsEngineQueries` restrictions, which apply when the keys are read. A row whose key was read and that leaves the perimeter during a long stream is therefore still streamed, as a page loaded before the change would show it. A row deleted since indexing is skipped. Only the keys stay in memory, as in SQL, and `max` caps the keys read from the engine. Every refusal throws `Lomkit\Rest\Exceptions\SearchRunException` when `lazy()` is called, before a streamed response starts:
  - `SearchRunException::engineWindow()` when the search can match more results than the engine returns, the result window (10,000 on Turbopuffer) or the reach that the engine reports (`pagination.maxTotalHits` on Meilisearch, `paginationLimitedTo` on Algolia), and `max` does not fit within it, and when the engine does not report its reach (settings that the key of the application cannot read) and `lazy()` has no `max`. Its message now advises a `max`. It now returns the new `Lomkit\Rest\Exceptions\EngineWindowException`, whose `window` holds the result window or the reach that refused the search, and `null` when the engine reports no reach.
  - The new `SearchRunException::engineResultsChanged(string $resource)` when a key comes back twice or the total changes while the keys are read: call `lazy()` again, and set `scout.after_commit` to `true` so that the index changes once the transactions commit. It returns the new `Lomkit\Rest\Exceptions\EngineResultsChangedException`.
  - On Turbopuffer, whose total does not count the text, the keys are read until a page is not full: a row that moves from one page to another while they are read cannot be detected there. On such an engine, a reach that the profile reports still bounds the walk: when the keys read reach it and `max` is absent or above it, `lazy()` throws `engineWindow()`.
  - `SearchRunException` is no longer `final`, and both new classes extend it, so a `catch (SearchRunException)` written for 3.5 keeps catching them. Catch them apart to answer each refusal:

    ```php
    try {
        $rows = $search->lazy();
    } catch (EngineResultsChangedException) {
        $rows = $search->lazy();
    } catch (EngineWindowException $e) {
        // narrow the search, or lazy(max: $e->window ?? 1000)
    }
    ```
- `ResolvedText::matchesNothing(): bool`, on the text search that `$request->context()->text($resource)` returns, is true when the request sends a text without terms, which matches no row (see the behaviour change above). Its `query` and `clause()` are then `null`, as without text: code that applies `clause()` to a query of its own checks `matchesNothing()` first and reads no row, as the package does.
- `TextQuery::termless(): bool` is true for a value that is not blank and holds no term (no letter or digit), a text that matches nothing. Extensions and resources receive the `TextQuery` of a search through `SearchContext::$text` (`searching()`, `searchMeta()`, `AddsSearchMeta`): one that computes its own counts or rows from it treats a termless text as matching nothing, not as no text.
- A search page returns the totals of every row that its search matches, next to its rows, when the search body asks for them under `search.totals`. `measures` lists measures over all the rows (`{"type": "sum", "field": "duration"}`, with `sum`, `avg`, `min` or `max`), and `groups` lists independent distributions (`{"field": "nature", "limit": 10}`), each counting the rows per value of one field. The answer is a new root key `totals`, next to `total` (and `total_capped` and `dropped` when present), present only when the request asks for it; `meta` stays for the app and the extensions:

  ```json
  {"search": {
    "filters": [{"field": "status", "value": "closed"}],
    "totals": {
      "measures": [{"type": "sum", "field": "duration"}, {"type": "avg", "field": "cost"}],
      "groups": [{"field": "nature"}]
    }
  }}
  ```

  ```json
  {"current_page": 1, "data": ["..."], "total": 412,
   "totals": {
     "exact": true,
     "all": {"count": 412, "sum_duration": 98450, "avg_cost": 12.5},
     "groups": [{"field": "nature",
                 "buckets": [{"value": "incoming", "count": 301}, {"value": "outgoing", "count": 96}],
                 "other": {"count": 15}, "truncated": false}]
   },
   "meta": {}}
  ```

- The totals count exactly the rows of the page's search: the same perimeter, `RestrictsQueries` restrictions, scopes, instructions, filters, text and `trashed`, and `all.count` equals `total`. `count` is always returned and is not a measure type. A measure is returned under `<type>_<field>`: `sum`, `min` and `max` of an `Integer` field are integers, those of a `Number` field and every `avg` are floats in PHP (`Rest::search()->render()`); JSON keeps the fraction of a whole float, such as `150.0`. Over no row, `sum` is `0` and `avg`, `min` and `max` are `null`; the measures ignore `null` values. A bucket `value` is typed like its field, the backed value for an `Enum`. Buckets come by `count`, descending, then by value; when values tie at the `limit`, the database or the engine chooses which tied value it returns, and the buckets are then sorted again by count and value, so the order of tied values can differ from the database order while the counts and `other` stay right. A group reads at most its `limit` values, `rest.limits.sizes.groups` (100) by default: `other.count` counts the rows outside the buckets, the other values and the rows without a value, so the buckets plus `other.count` add up to `all.count`, and `truncated` is `true` when at least one other value exists. A row without a value never forms a bucket. `exact` is always `true` in 3.6: every figure counts every matched row. A backend that cannot count exactly refuses: with a `422` when the request asks for what it cannot compute, and with an `EngineSearchException` when the answer of the engine reveals an inexact count.
- The fields declare what the totals accept, with the new methods of `Lomkit\Rest\Fields\Field`: `groupable(bool $groupable = true)` and `isGroupable()`, `measurable(bool $measurable = true)` and `isMeasurable()`, and `FieldSet::groupable()` and `FieldSet::measurable()` list them. `groupable()` takes an `Enum`, `Boolean`, `Text`, `Integer` or `ID` field with one value per row, and `measurable()` an `Integer` or `Number` field. The definition of the resource refuses, with `InvalidFieldException`, a `groupable()` field of another type (`ungroupableType()`) or a `measurable()` one (`unmeasurableType()`), either one on a virtual, `resolveUsing()`, `inputOnly()` or `writeOnly()` field (`totalsWithoutColumn()`, `inputOnlyWith()`), `measurable()` with `selectable(false)` and `groupable()` with `filterable(false)` or `filterUsing()` (`totalsConflict()`). A field that `NarrowsFields` hides or makes unfilterable for the user is neither groupable nor measurable, and answers as an unknown field.
- `search.totals` answers `422` for: a field that is not groupable or measurable (`validation.in` under `search.totals.groups.N.field` or `search.totals.measures.N.field`), another measure type (`validation.enum` under `search.totals.measures.N.type`), a repeated group or measure (`validation.distinct`), a `limit` that is not an integer from 1 to `rest.limits.sizes.groups`, a list over its size, and a `totals` without measures or groups (`{}`: `The search.totals field must ask for measures or groups.`, the new translation key `rest::validation.empty_totals`). A resource whose fields declare no total prohibits the key (`validation.prohibited`). A resource whose count is capped, by `$maxTotal` or by a `NarrowsLimits` extension for the user, prohibits it too (`The search.totals field is prohibited: this resource caps the count of its rows.`, `rest::validation.capped_totals`), since counting every row would pass the cap that the resource sets, and so does a resource that overrides `paginate()`, whose page the package cannot count the same way (`The search.totals field is prohibited: this resource counts its pages itself.`, `rest::validation.custom_page_totals`). `totals` is refused in includes, in the search of an action or a metric, and in `Rest::search()->lazy()`.
- The SQL totals run one query for `all`, `count(*)` with the measures, and one query per group, `GROUP BY` the column with `limit + 1` rows, on the query that counts `total`. Each group counts its own rows with a window function (`sum(count(*)) over ()`, MySQL 8, MariaDB 10.2, PostgreSQL and SQLite 3.25 or later), so its buckets and `other` always add up. The page and the totals are separate queries: they agree when no write happens between them. The totals count the rows that `total` counts: a scope that joins counts each joined row, `distinct()` does not change the count (as in the count of `total`, which leaves it out), a scope that groups (`groupBy()`, `having()`) counts each group over a subquery of the grouped rows, and a `union()` counts the rows of the whole union. One case differs: when a page holds every row of a search with `distinct()` and a join, `total` counts the distinct rows of that page and the totals count the joined rows. A grouped `Text` column follows its collation: a case-insensitive MySQL collation counts `Jazz` and `jazz` as one value. Ask for totals when the filters change rather than on each page.
- `Rest::search()->render()` returns the same root `totals`. `Rest::search()->page()` throws the new `SearchRunException::totalsOnPage()` when the payload holds `totals`, since a paginator holds the rows only: call `render()`. `Lomkit\Rest\Pagination\LengthAwarePaginator` takes a last constructor argument, `?SearchTotals $totals = null`; `SearchTotals` and the classes of `Lomkit\Rest\Search\Totals` are internal.
- `/details` adds two keys to each field with `fields.capabilities`: `group`, true when `search.totals.groups` accepts the field, and `measures`, the measure types that `search.totals.measures` accepts on it. Both are `false` and `[]` when the resource refuses totals to the user (a capped count, a `paginate()` override). The pivot fields of a relation do not have them.
- The OpenAPI document adds `search.totals` to the search of a resource that declares totals, as `{Resource}SearchTotals`, with the enums of its fields and measure types and the sizes as `maxItems`, and an optional root `totals` to its page, `{Resource}Totals` with `{Resource}TotalsGroup`, whose bucket `value` takes the types of the grouped fields.
- Two new keys of `rest.limits.sizes` bound the totals: `measures` (20), the most measures of one search, and `totals_groups` (3), the most groups. Their entries also count in `rest.limits.totals.entries`. A published config gets them from the package config, which is merged recursively.
- A search on a search engine computes totals too, with the same request and the same root `totals`, when the `ScoutEngine` of the resource declares them: `groupable(array $attributes)` and `measurable(array $attributes)` take names of its `filterable()` list, never of `indexAttributes()`, as `sortable()` does. A grouped attribute is an `ID`, `Integer`, `Text`, `Boolean` or `Enum` field with one value per row, a measured one an `Integer` or `Number` field. The first search of the resource, `/details?with=text` and `rest:check` (under `rows`) refuse, with `InvalidTextSearchException`, a name outside `filterable()` (`ungroupableAttribute()`, `unmeasurableAttribute()`), a type that the engine does not group or measure (`ungroupableAttributeType()`, `unmeasurableAttributeType()`), a repeated name, and these declarations on an engine that computes no totals (`untotalledEngine()`). A field that `NarrowsFields` hides or makes unfilterable leaves both lists for the user and answers as an unknown attribute.

  ```php
  return ScoutEngine::make()
      ->filterable(['nature', 'status', 'agent_id', 'duration'])
      ->groupable(['nature', 'status', 'agent_id'])
      ->measurable(['duration'])
      ->perimeter(fn (EngineQuery $query) => $query->whereIn('team_id', $this->request()->user()->teamIds()))
      ->indexAttributes([Integer::make('team_id')])
      ->servesLists();
  ```
- In 3.6 every built-in engine computes totals: Typesense, Meilisearch, Algolia, Turbopuffer and the Scout `database`, `collection` and `null` drivers. A measure that an engine does not compute exactly answers `422` under `search.totals.measures.N.type` (`The search.totals.measures.0.type field holds a measure that the search engine of this resource does not compute on this field.`, the new translation key `rest::validation.engine_measure`), and `/details` leaves it out: Meilisearch, which bounds the values of an attribute only, computes `min` and `max`; Algolia computes `sum`, `min` and `max`, and refuses `avg`, which it does not return exactly. A measured attribute must be indexed as a JSON number: on Algolia, an attribute indexed as a string returns no statistics, and the search throws `EngineSearchException::unmeasurableFacet()`. Algolia leaves a facet out both when the attribute is not faceted and when no matched row has a value, so the package reads `attributesForFaceting` from the index settings at each search with totals: a facet left out of a faceted attribute counts as rows without a value (`sum` 0, `min`, `max` and `avg` `null`, as in SQL), an attribute that the settings do not facet throws `missingFacet()`, unreadable settings throw `unreadFaceting()`, and an index that keeps one hit per distinct value (`distinct` with `attributeForDistinct`) throws `EngineSearchException::distinctFacets()`. On Algolia, a group returns at most 999 values (`limit` above 999 answers `422`). On Turbopuffer, whose count leaves the text out, totals are computed for lists without text only: a text search with `totals` answers `422` (`The search.totals field is refused: the search engine of this resource computes totals for a list without text only.`, the new translation key `rest::validation.engine_text_totals`); the totals there come from aggregation queries apart from the page, with the same filters and a strong consistency, so they agree with the page when no write happens between them, a group reads at most 9,999 values, the most that one query returns (more throw `EngineSearchException::cappedFacetValues()`), the measures are sent in batches of at most 8 aggregate functions per query, a missing count throws `EngineSearchException::missingCount()`, and `all.count` counts every matched row while `total` stops at 10,000 (`total_capped`). The Turbopuffer figures rely on the aggregations that its documentation describes; they could not be checked against a live server. The profiles that extensions provide compute none: `search.totals` answers `422` there (`The search.totals field is refused: the search engine of this resource computes no totals.`, the new translation key `rest::validation.engine_totals`). A resource whose engine computes totals but declares none prohibits the key (`validation.prohibited`).
- The engine totals come from the search that reads the page, with the same filters, text, perimeter, restrictions and trashed rows: the counts and `total` describe the same matched rows. They count the index, as `total` does, so a row that the database no longer serves (counted in `dropped`) is counted in the totals too. When the engine curates results, the totals follow the listed rows: a pinned row that the filters keep is counted, a hidden one is not, and nothing outside the filters is. The `database` driver computes the totals in SQL on the query that it builds, with the `RestrictsQueries` restrictions; the `collection` driver computes them in PHP on the rows that it matched; the `null` driver returns empty totals. A text without a term returns empty totals without calling the engine.
- The index must facet each grouped and measured attribute, as it must sort a `sortable()` one. A search whose engine answers that it cannot facet an attribute, or leaves one out of its facets, throws the new `EngineSearchException::missingFacet()`, which names the resource, the attribute and the engine and keeps the error of the engine as previous exception.
- The package refuses rather than shows a figure that does not count every matched row: `EngineSearchException::partialFacets()` when the engine reports that it stopped early or sampled the facets, `EngineSearchException::multiValuedFacet()` when the values of a group count more than the matched rows (the attribute holds several values per row: a grouped attribute must hold one; when a group is cut at its `limit`, this check cannot see every value), `EngineSearchException::cappedFacetValues()` when the index caps the values that it returns for an attribute without sorting them by count, so that the most frequent values cannot be known (raise the cap of the index, or sort its values by count and keep `limit` below the cap), and `EngineSearchException::unreadFaceting()` when the package cannot read that cap. On Meilisearch, a search with groups reads the faceting settings of the index once.
- A resource whose `ScoutEngine` declares totals owns the options that make its facets exact, on every search, with or without totals: `EngineQuery::options()` refuses them with `InvalidEngineQueryException`, and a model that returns one from its search parameters throws `InvalidTextSearchException` at the first search, which `rest:check` reports under `rows`. On Typesense they are `facet_by`, `max_facet_values`, `facet_query`, `facet_strategy`, `facet_sample_percent`, `facet_sample_threshold`, `facet_return_parent`, `search_cutoff_ms`, `pinned_hits` and `hidden_hits`; on Meilisearch `facets` and `distinct` (its facet counts follow `distinct`, as its hit count does); on Algolia `facets`, `maxValuesPerFacet`, `facetingAfterDistinct`, `sortFacetValuesBy` and `facetFilters`; on Turbopuffer `aggregate_by`, `group_by` and `consistency`. On Algolia, the package asks for the facets sorted by count, after `distinct`, with `maxValuesPerFacet` one above the largest `limit`, and refuses an answer that reports a count, a facet or a value list that is not exhaustive. With totals, the package asks Typesense for exhaustive facets without sampling, with `facet_strategy: exhaustive`, `facet_sample_percent: 100`, `facet_sample_threshold: 0` and `max_facet_values` one above the largest `limit`, through the search endpoint or `/multi_search` alike.
- A search engine may store decimal numbers with limited precision. The package rounds the measures of a `Number` attribute to the scale of its `decimal:N` cast on the model, and on such an engine (Typesense) it requires that cast: `measurable()` without it throws `InvalidTextSearchException::unscaledMeasure()` at the first search, which `rest:check` reports under `rows`. `avg` is rounded to the same scale. There, a single value above about 167,772 with cents is no longer exact to the cent: index money as integer cents in an `Integer` attribute, whose measures stay exact. On the `collection` driver, the measures are rounded to the cast scale when the attribute has one.
- On an engine with a typed index schema (Typesense), each search with totals reads the schema of the index first: a grouped attribute must be a facet with one value per row (a list type throws `EngineSearchException::multiValuedFacet()`), a measured one a numeric facet (`EngineSearchException::unmeasurableFacet()`), an attribute that is not a facet throws `missingFacet()`, and a schema that cannot be read throws `EngineSearchException::unreadSchema()`. On an engine without such types, keep a grouped attribute to one value per row yourself. Typesense cannot facet on the document `id`: grouping it throws `InvalidTextSearchException::ungroupableAttributeType()`.
- An engine may normalize text values when it groups them, as a database collation does: Meilisearch, for example, counts values that differ in letter case as one bucket, shown in one of their forms.
- `/details?with=text` adds `totals` to the `engine` block of a resource whose engine declares totals: `{"groups": ["nature", "status"], "measures": {"duration": ["sum", "avg", "min", "max"]}, "lists_only": false}`, for the user of the request, with the measure types that the engine computes on each attribute (`min` and `max` on Meilisearch), and `lists_only`, `true` when the engine computes totals for engine lists only (Turbopuffer) and `false` otherwise. The OpenAPI document adds `search.totals` to the `{Resource}EngineSearch` branch as `{Resource}EngineSearchTotals`, with the attributes and measure types of the engine, and the root `totals` of the page lists the grouped values of both branches.

## 3.5 additions

Version 3.5 adds features.

- `instructions()` accepts class names next to instances: `return [HeldByInstruction::class, UnendedInstruction::make()->meta(['group' => 'dates'])];`. The container builds the listed classes the first time the resource reads its instructions in a request: a search that sends `instructions`, at its root or in an include of this resource, the search of an action or a metric, or `/details`. Reading one instruction builds the whole list of the resource, so keep the constructors light and do the work in `handle()`. Each class is built once per resource definition, that is once per request; the OpenAPI document and `rest:check` build their own. A request that reads no instruction, such as a mutation or a search without `instructions`, builds none, and registering the routes reads no instruction. Move the settings of an instruction into its properties (`public ?string $name = 'Held by';`) and list it by its class, so that its constructor can inject services; keep the instance form for one built with arguments or reused with other settings. An instruction listed by its class can still override `name()` or `uriKey()`. When the instructions are read, `Lomkit\Rest\Exceptions\InvalidInstructionException` refuses a name that is not a class extending `Instruction`, `Instruction::class` itself, an abstract class and a container binding that returns another class, with a message that names the resource. `php artisan rest:check` builds every instruction of the resources of the checked controllers and of every resource that their relations reach, at any depth, since an include can read them. It reports these errors, a constructor parameter that the container cannot resolve and any other error of a constructor in its `declarations` section, each with the name of the resource, and the section now counts the instructions built (`4 actions, 2 metrics, 3 instructions built`, and `"instructions": 3` in the `declarations` key of `--json`).

## 3.4 additions

Version 3.4 adds features.

- The typed readers of `ActionFields` and `InstructionFields` take `required: true`: `$fields->date('last_day', required: true)` returns a `CarbonImmutable` instead of a `?CarbonImmutable`, and PHPStan reads the non-null type. A `null` value then throws `Lomkit\Rest\Exceptions\InvalidFieldException`: give the input the `required` rule. For `enum()`, the argument comes after the enum class: `$fields->enum('status', Status::class, required: true)`. The conversion rules do not change, and a read without `required` still returns `null` for a `null` value.
- `actions()` and `metrics()` accept class names next to instances: `return [CloseTickets::class, ExportTickets::make()->middleware('throttle:exports')];`. When the routes register, the package reads the route key of a class from the default value of `$uriKey`, else of `$name`, else from the class name, and its middleware from the defaults of `$middleware` and `$withoutMiddleware`, without building it. The container builds the class only when it is used: an `operate` or metric request for its key, `/details`, the OpenAPI document, `rest:check` or a queued run. Move the settings of an action or a metric into its properties (`public ?string $name = 'Close';`, `public array $middleware = ['throttle:tickets'];`, `public bool $destructive = true;`) and list it by its class; keep the instance form for one reused with other settings in several resources. `InvalidActionException` or `InvalidMetricException` refuses, when the routes register, a class that overrides `name()` or `uriKey()` (set `$uriKey` and `$name`, or list it as an instance), `Action::class` or `Metric::class` itself, a class of the other kind and an abstract class. A built class whose key, `$middleware` or `$withoutMiddleware` differ from the defaults of its properties, such as a constructor that calls `$this->middleware()` or sets `$uriKey`, throws and does not run, and so does a container binding that returns another class. The other declaration errors of a class, such as `InvalidActionException::skipWithoutAbility()` or a constructor parameter that the container cannot resolve, throw when it is first built instead of when the routes register: `php artisan rest:check` builds every action and metric and reports these errors in a `declarations` section (and a `declarations` key with `--json`), so run it in CI. The routes, their names, middleware and defaults, the OpenAPI document and `/details` stay the same for a class and the matching instance.
- Actions and metrics have a `$uriKey` property: it sets the route key apart from the name. `public ?string $uriKey = 'end';` on `EndAttachmentAction` gives `POST tickets/actions/end`, named `tickets.operate.end`, while `/details` keeps the name `End Attachment`. Without `$uriKey`, the key still comes from the name. To list by its class an action or a metric that overrides `uriKey()`, move the key into `$uriKey` and remove the override.
- Each action and metric route records the route key and middleware it was registered with, also through `php artisan route:cache`. When a request or a queued run builds the action or metric with another key or other middleware, it throws `InvalidActionException` or `InvalidMetricException` and does not run, where it used to run with the middleware of the route. After you change the key or the middleware of an action or a metric, run `php artisan route:cache` again.
- In a test suite, every test boots the application again and registers the routes again, which builds every resource. Add Laravel's `Illuminate\Foundation\Testing\WithCachedRoutes` trait to your base test case: the first test compiles the routes in memory, and the following tests receive them before the application boots, so the route files, `Rest::resource()` included, no longer run. The routes that the first test registers serve the whole suite: a test that needs other routes, such as one that changes `actions()` or calls `Rest::resource()` itself, extends a base test case without the trait. With the trait, a route registered after the application booted, by a test or by a provider of a test fixture, is matched by URL, but `route('name')`, `Route::has()` and the lookups by name or by action can miss it: Laravel does not refresh the name and action lookups of compiled routes. Register those routes in a test case without the trait.

## 3.3 additions

Version 3.3 adds features.

- `ActionFields` and `InstructionFields` read an input in a given type: `$fields->string('reason')`, `integer()`, `float()`, `boolean()`, `date()` (a `CarbonImmutable`), `enum('status', Status::class)` and `array()`. Each returns the value that the field cast, or `null` when the value is `null`: sent as `null`, or not sent and without default. `float()` also converts an `int` or a numeric string (`"19.99"` gives `19.99`), and `integer()` a string that is exactly an integer (`"3"` gives `3`; `"3.5"` and `"1e3"` throw). The other readers convert nothing. A value of another type, a case of another enum included, throws `Lomkit\Rest\Exceptions\InvalidFieldException`, as a name that `fields()` does not declare does. `$fields->amount` still returns the value as the field cast it, so a `Number` sent as `"19.99"` stays that string. `has()`, `filled()`, `only()` and `toArray()` do not change.
- `PivotWrite::user()` returns the user that the package checked the policies for, `null` for a guest, as `ActionFields::user()` does: a `PivotPersister` can record who linked a row without reading the authentication state. The user is an optional last argument of the `PivotWrite` constructor, so code that builds a `PivotWrite` keeps working.
- `Action` and `Instruction` declare the model they run on as a PHPStan template with a default, `@template TModel of Model = Model`, applied to `handle()`, `beforeRow()` and `handleRow()` of an action and to `handle()` of an instruction. An action that reads its own model declares it with `/** @extends Action<Invoice> */` above the class and narrows its parameters with `@param Collection<array-key, Invoice> $models` (or `@param Invoice $row`); an instruction with `/** @extends Instruction<Invoice> */` and `@param Builder<Invoice> $query`. A class without `@extends` keeps `Model` and gets no new PHPStan error at any level.
- A `HasMany` or `MorphMany` relation can accept `sync` with `->syncable()`. On such a relation, `sync` checks a complete list and writes nothing: it lists the children to keep, and next to it `create`, `update` of listed keys, and `delete` or `detach` of other keys write the changes. Together they must account for every child that the user can see. After the policies, which answer `403` first, and before any write, the package locks the synced parents and reads, through the `perimeterQuery()` of the related resource, one child that each list neither keeps nor removes; when there is one, the request answers `409` with a `conflicts` item for each such sync (`"reason": "unlisted"`, the `path` of the sync entry, and the `key` of the child) and writes nothing. Rows that a global scope hides, trashed rows included, do not count. A `409` usually comes from a list read through an include that stopped at its limit (`@more`), a filtered include, or a child added since the read: read the relation again without include limits or filters, then send the request again. A list holds at most `limits.sizes.values` keys (100 by default), so a parent with more visible children cannot be synced until the limit is raised; under a key list of parents, each listed key must be a child of every parent, so in practice only `[]` works. An entry that deletes, detaches or moves a row that a sync of its parent keeps is a `422`. The check holds when it runs: syncs of the same parent wait for each other on the parent lock, but another writer can still add a child after the check, notably on PostgreSQL and on a `MorphMany`; index the foreign key column of a synced relation. Without `syncable()`, a relation accepts no `sync`, as before.
- Each item of the `conflicts` of a `409` now has a `reason`: `"version"` on a version conflict, which keeps its `path`, `key` and `version`, and `"unlisted"` on a sync conflict. The OpenAPI document describes the items as a `oneOf` of these two shapes, and lists the `409` on a mutation that reaches a `syncable()` relation.
- `/details` adds `sync` to each relation, with `relations.operations`: `"replace"` on a many-to-many relation, `"link"` when a `sync` only links the listed rows (a custom relation that lists `sync`, or a many-to-many relation without `detach`), `"check"` on a `syncable()` has-many relation, and `null` when the relation takes no `sync`. A client that compares relation entries key by key sees the new key.
- A custom relation that lists `MutationOperation::Sync` in `mutationOperations()` keeps its sync, which links the rows that it names and checks nothing; `syncable()` on it throws `InvalidRelationException`. A relation subclass that already declares `syncable()`, `isSyncable()` or `syncsChildren()` renames its method.

## 3.2 additions

Version 3.2 adds features; a few many-to-many write details change, listed below.

- `inputOnly()` declares a field that `mutate` validates and hands to the hooks without writing it on the model: `Text::make('delivery_address')->inputOnly()->rules('max:200')`. The value is in `$entry->attributes` in `mutating()` and `mutated()`, and in the `Changes` of the `update` policy on `update`, `sync` and `toggle`; the draft of a `create` check does not hold it. `creatable()`, `updatable()` and `readonly()` apply. The field is never selected, sorted, filtered, searched, aggregated or returned. `/details` and the OpenAPI document show it as a write-only field. It replaces `virtual()->writeOnly()->fillUsing(fn () => null)`. With `fillUsing()`, `resolveUsing()`, `filterUsing()`, `sortUsing()`, `searchable()`, `filterable()`, `sortable()` or `selectable()`, in any order, or in `pivotFields()`, it throws `Lomkit\Rest\Exceptions\InvalidFieldException`; `filterable(false)`, `sortable(false)` and `selectable(false)` are accepted. The attributes that the client sends are written after `mutating()`: a column that the hook fills must not also be a writable field, or the sent value overwrites the value of the hook. Declare that column `readonly()`, `creatable(false)` or `updatable(false)`, or leave it out of `fields()`.
- A many-to-many relation can write its pivot rows through the application: `BelongsToMany::make('members', MemberResource::class)->persistedBy(ProjectMemberships::class)`. The class implements `Lomkit\Rest\Contracts\PivotPersister`: `attach()`, `detach()` and `updatePivot()` each receive a `Lomkit\Rest\Mutations\PivotWrite` (the parent, the relation, the related rows, the pivot values and the entry). The container resolves it. Validation, the policy and link checks, the transaction and its retries stay with the package, which splits each operation into these calls: `sync` detaches the rows it removes, attaches the new rows and updates the pivot of the kept rows when `pivot` is sent; `toggle` detaches the attached rows it names and attaches the others; `update` attaches the rows that are not attached and updates the pivot of the others when `pivot` is sent. After `attach()` and `detach()`, the package reads the links through the Eloquent relation and throws `Lomkit\Rest\Exceptions\PivotPersisterException` when a row is not linked, or still linked. A persister that keeps withdrawn rows declares the condition on the Eloquent relation, such as `->wherePivotNull('withdrawn_at')`. A deadlock retry runs a persister again: send mail, HTTP calls and jobs after the commit. Without `persistedBy()`, `Lomkit\Rest\Mutations\EloquentPivots` writes the pivot table.
- An `update` entry under a many-to-many relation reads whether the rows it names are attached, through the `perimeterQuery()` of the related resource, as `toggle` does.
- A `toggle` leaves attached a row that the pivot table links but that the conditions of the Eloquent relation on the related table hide (`->where('tags.active', true)`), as its checks expect; it used to detach it.
- A many-to-many `sync` or `toggle` writes its deletes, then its inserts, then its pivot updates. A `toggle` that both detaches and attaches, and a `sync` that both attaches rows and updates the pivot of others, touch the models of `$touches` twice instead of once.
- 3.2.1: a `DateTime` value with an offset (`2026-10-12T08:00:00+02:00`) is now converted to `config('app.timezone')` in filters, in `mutate` attributes and pivot fields, and in the inputs of scopes, instructions and actions; before, the offset was dropped. An application that relied on the wall time being stored as sent now stores other values: send the time in the application timezone, or override `normalize()` in a `DateTime` subclass.
- 3.2.3: PHPStan no longer requires a constructor without arguments on an action, an instruction or a metric, so one whose constructor injects a service passes; `make()` still passes its arguments to the constructor. The package ships an `extension.neon` that lets PHPStan read the inputs of `ActionFields` and `InstructionFields` as properties (`$fields->reason`). `phpstan/extension-installer` includes it; without it, add `- vendor/lomkit/laravel-rest-api/extension.neon` to the `includes` of your `phpstan.neon`. A subclass that redefines `make()` with `new static(...)` now gets PHPStan's "Unsafe usage of new static()": add `/** @phpstan-consistent-constructor */` on that class.

## 3.1 additions

Version 3.1 adds features, and one check is stricter: `rest:check` now fails for each relation that accepts `detach` while its foreign key or morph type does not accept null. An application generated with 3.0 sees `rest:check` exit 1 until it adds `->withoutOperations(MutationOperation::Detach)` to these relations or makes the columns nullable.

- A relation can limit its mutation operations: `HasMany::make('lines', LineResource::class)->withoutOperations(MutationOperation::Detach)` withdraws some, `->onlyOperations(MutationOperation::Attach, MutationOperation::Sync)` keeps only some, and `->onlyOperations()` makes the relation read-only. Validation, `/details` and the OpenAPI document follow. A many-to-many relation that does not accept `detach` does not accept `toggle` either, and `sync` then needs `"without_detaching": true`.
- A `detach` that would set a foreign key or morph type that does not accept null answers a `422` on the `key` of the entry. On MySQL without strict mode, such a detach used to write `0` or `''`: it is now refused.
- A relation whose `update` is left out by `onlyOperations()` or `withoutOperations()` refuses `attributes` on `sync` and `toggle` and `relations` on its link entries; the pivot of these entries is still written.
- The OpenAPI document now lists the `409` of a mutation that reaches a versioned resource through any operation that takes `relations`, so a custom relation without `update` (an `attach` with nested `relations`) can add it.
- `rest:resource --generate` and `rest:quick-start` withdraw `detach` from a relation whose foreign key or morph type does not accept null.
- `rest:check` reads the database schema and reports each relation that accepts `detach` while its foreign key or morph type does not accept null (exit 1). A table that does not exist yet is listed as skipped, and a schema that cannot be read is a problem that names the table and the connection. Its `--json` report adds `relations` (`detachable`, `skipped`, `problems`).

## Upgrading to 3.0 from 2.x

This guide lists every breaking change of version 3.0, area by area. Update the requirements first, then go through the sections of the features that your application uses.

### Requirements

- PHP 8.3 or later.
- Laravel 13.30 or later. Applications on Laravel 12 stay on 2.x, and applications on an earlier Laravel 13 release update Laravel first: `composer update laravel/framework`.
- Laravel Scout 11.9 or later, when Scout is installed: Composer refuses earlier releases next to the package. Scout is only needed for the `ScoutEngine` text search, see [Search engines](#search-engines).

### Configuration

This section lists each change to `config/rest.php`. Compare your published file with `vendor/lomkit/laravel-rest-api/config/rest.php`, then apply the changes below.

`authorizations.enabled` and `gates.enabled` are removed. To turn the policies or the gates off for the whole application, override `isAuthorizingEnabled()` or `isGatingEnabled()` in your base resource, `app/Rest/Resources/Resource.php`, which your resources extend, and return `false`:

```php
namespace App\Rest\Resources;

use Lomkit\Rest\Http\Resource as RestResource;

abstract class Resource extends RestResource
{
    public function isAuthorizingEnabled(): bool
    {
        return false;
    }

    public function isGatingEnabled(): bool
    {
        return false;
    }
}
```

`Resource::isAuthorizingEnabled()` and `Resource::isGatingEnabled()` return `true` and no longer read the config. Override them the same way in one resource to turn its policies or its gates off. The `Lomkit\Rest\Concerns\Resource\DisableAuthorizations` and `DisableGates` traits are removed: a resource that uses one overrides the method instead.

The keys that change:

| Key | Change |
| --- | --- |
| `authorizations.enabled` | Removed. Override `isAuthorizingEnabled()` and return `false`. |
| `gates.enabled` | Removed. Override `isGatingEnabled()` and return `false`. |
| `authorizations.strict` | Added. `false` by default, or the value of `REST_AUTHORIZATIONS_STRICT`. |
| `authorizations.cache.enabled` | `true` by default, or the value of `REST_AUTHORIZATIONS_CACHE_ENABLED`. Only the decisions that a resource declares in `authorizationCache()` and the results of the metrics that declare `cacheFor()` are kept, see "Cache" in [Authorization](#authorization). |
| `authorizations.cache.default` | Removed. Each resource gives the seconds of each ability in `authorizationCache()`. |
| `authorizations.cache.store` | Added. The cache store of the decisions and of the metric results, the default store when `null`, or the value of `REST_AUTHORIZATIONS_CACHE_STORE`. |
| `limits` | Added, in four groups: `sizes`, `depths`, `totals` and `lengths`. |
| `search.max_nesting_depth` | Moved to `limits.depths.filters`. |
| `documentation` | Removed with the documentation generator. |
| `morph.type_key` | Added. `@type` by default, see [Responses](#responses). |
| `search.select_columns` | Added. `true` by default, see [Selects, sorts and aggregates](#selects-sorts-and-aggregates). |
| `transactions.attempts` | Added. `1` by default, or the value of `REST_TRANSACTION_ATTEMPTS`: how many times a write runs on a deadlock, see [Writes](#writes). |
| `search.more_key` | Added. `@more` by default, see [Search](#search). |
| `gates.message.enabled` | Removed. Each answer of `gates` holds `allowed` and `message`, see [Responses](#responses). |

`gates.key`, `gates.names` and `precognition.enabled` keep their name and their default. `gates.names` also renames the gates that a resource declares, by their default name, such as `'authorized_to_download' => 'can_download'`, see [Responses](#responses). The blocks are now in this order: `authorizations`, `gates`, `morph`, `search`, `transactions`, `limits`, `precognition`.

Before, in the file that 2.x published, without its comments and its `documentation` block:

```php
'gates' => [
    'enabled' => true,
    'key' => 'gates',
    'message' => [
        'enabled' => false,
    ],
    'names' => [
        // the six names below
    ],
],

'authorizations' => [
    'enabled' => true,
    'cache' => [
        'enabled' => true,
        'default' => 5,
    ],
],

'search' => [
    'max_nesting_depth' => 1,
],

'precognition' => [
    'enabled' => false,
],
```

After, in 3.0:

```php
'authorizations' => [
    'strict' => env('REST_AUTHORIZATIONS_STRICT', false),

    'cache' => [
        'enabled' => env('REST_AUTHORIZATIONS_CACHE_ENABLED', true),
        'store' => env('REST_AUTHORIZATIONS_CACHE_STORE') ?: null,
    ],
],

'gates' => [
    'key' => 'gates',

    'names' => [
        'authorized_to_view' => 'authorized_to_view',
        'authorized_to_create' => 'authorized_to_create',
        'authorized_to_update' => 'authorized_to_update',
        'authorized_to_delete' => 'authorized_to_delete',
        'authorized_to_restore' => 'authorized_to_restore',
        'authorized_to_force_delete' => 'authorized_to_force_delete',
    ],
],

'morph' => [
    'type_key' => '@type',
],

'search' => [
    'select_columns' => true,

    'more_key' => '@more',
],

'transactions' => [
    'attempts' => env('REST_TRANSACTION_ATTEMPTS', 1),
],

'limits' => [
    'sizes' => [
        'filters' => 100,
        'sorts' => 20,
        'selects' => 100,
        'scopes' => 10,
        'aggregates' => 20,
        'includes' => 20,
        'instructions' => 10,
        'fields' => 100,
        'values' => 100,
        'mutate' => 100,
        'relation_entries' => 100,
        'resources' => 1000,
        'jobs' => 100,
        'rows' => 10000,
        'groups' => 100,
    ],

    'depths' => [
        'filters' => 1,
        'includes' => 3,
        'mutations' => 3,
    ],

    'totals' => [
        'filters' => 500,
        'entries' => 1000,
        'relations' => 20,
        'patterns' => 10,
    ],

    'lengths' => [
        'patterns' => 255,
        'values' => 1000,
    ],
],

'precognition' => [
    'enabled' => false,
],
```

Authorizations:

- `authorizations.strict` turns strict mode on, see "Checks the request did not plan" in [Authorization](#authorization). Turn it on in your test suite, for example with `<env name="REST_AUTHORIZATIONS_STRICT" value="true"/>` in `phpunit.xml`.
- The cache of decisions between requests is on, and keeps only the decisions that a resource declares in `authorizationCache()`: an application that declares none keeps no decision between requests. `REST_AUTHORIZATIONS_CACHE_ENABLED=false` turns it off. `authorizations.cache.store` names the cache store, the default store when `null`; `REST_AUTHORIZATIONS_CACHE_STORE` sets it. See "Cache" in [Authorization](#authorization).

Limits:

- The `limits` block sets the most entries of each list of a request, how deep filters, includes and relations nest, four totals, and the most characters of a pattern. See "Limits" in [Validation engine](#validation-engine) for what each key covers.
- `search.max_nesting_depth` moved to `limits.depths.filters`, with the same default of 1 and the same meaning. Move its value to the new key, and remove `max_nesting_depth` from the `search` block, which now holds `select_columns`.
- `limits.sizes` has no `gates` key: a `gates` list takes each ability once, see [Responses](#responses). Remove `limits.sizes.gates` from your file if it lists it.

Published files:

- The package defaults merge into your published `config/rest.php` at every level. A nested key that your file leaves out, such as `gates.names.authorized_to_restore` or `limits.sizes.filters`, gets its default value. Before, a top-level key such as `gates` replaced all the defaults under it.
- Remove from your file the keys that 3.0 removed or moved: `authorizations.enabled`, `authorizations.cache.default`, `gates.enabled`, `gates.message`, `search.max_nesting_depth` and the `documentation` block, after moving the value of `search.max_nesting_depth` to `limits.depths.filters`.
- A key under `limits` that the package does not know throws an exception that names it, so that a typo does not keep the default without notice: "The [rest.limits.sizes.filter] option does not exist." An unknown key elsewhere is ignored.

Types:

- Each request reads the values once, and checks their type. A value of the wrong type throws an exception that names the key. Before, the values were cast without a check: the string `"false"` turned strict mode, the cache and Precognition on.
  - `authorizations.strict`, `authorizations.cache.enabled`, `search.select_columns` and `precognition.enabled` take `true`, `false`, or the strings `"1"`, `"0"`, `"true"` and `"false"`. Anything else throws, `null` included: "The [rest.authorizations.strict] option must be a boolean."
  - Each value of `limits` takes an integer of 0 or more, or a string of digits, as `env()` gives it: "The [rest.limits.sizes.filters] option must be an integer of 0 or more."
  - `transactions.attempts` takes an integer of 1 or more, or a string of digits: "The [rest.transactions.attempts] option must be an integer of 1 or more."
  - `gates.key`, `morph.type_key` and `search.more_key` take a string that is not empty: "The [rest.gates.key] option must be a non-empty string."
  - `authorizations.cache.store` takes `null` or a string that is not empty: "The [rest.authorizations.cache.store] option must be null or a non-empty string."
  - `gates.names` takes a map of strings that holds the six names above: "The [rest.gates.names] option must be a map of strings." for another value, and "The [rest.gates.names.authorized_to_view] option must be a string." for a missing name or one that is not a string.
- `precognition.enabled` is read when the routes are registered, `limits` when a request first reads the limits, and the other values together, the first time a request needs one of them.
- The exception is `Lomkit\Rest\Exceptions\InvalidConfigException`, which extends `InvalidArgumentException`.

### Built-in documentation generator removed

The package no longer generates its own OpenAPI document. The Scramble extension is now the only way to document the API.

These items are removed:

- the `/api-documentation` route and its Swagger UI page
- the `rest:documentation` and `rest:documentation-provider` commands, and the `rest.rest-documentation-service-provider.stub` stub
- the `documentation` key of `config/rest.php`, see [Configuration](#configuration)
- `Rest::withDocumentationCallback()`
- the `Lomkit\Rest\Documentation` namespace
- the controller methods `generateDocumentation*Operation()` and their trait, `ExtendsDocumentationOperations`

To upgrade:

1. Remove the calls to `Rest::withDocumentationCallback()`, and the service provider that `rest:documentation-provider` created.
2. Remove the `generateDocumentation*Operation()` methods from your controllers.
3. Install `dedoc/scramble` 0.13.48 or a later 0.13 release. The package registers its documentation itself, so `config/scramble.php` needs no change. If its `extensions` list `Lomkit\Rest\Scramble\LomkitLaravelRestApiOperationExtension`, remove the line: the class is removed. See [OpenAPI documentation](#openapi-documentation).

### Request context

Each package request now owns a `RestContext`. The context holds the request and one instance of each resource for that request. Resources read the request from their context, not from the container.

These items change:

- `Controller::newResource()` is removed. In a controller action, use `$request->context()->resource(static::resourceClass())`.
- `app(RestRequest::class)` no longer returns the request in progress. It builds a new request. In a resource, read it with `$this->request()`.
- A package request reads its resource from the class of the route controller, which must extend `Lomkit\Rest\Http\Controllers\Controller`. On another route, such as a closure route, the request throws `Lomkit\Rest\Exceptions\InvalidControllerException`. Before, it failed with a PHP error.
- `RestContext` takes an optional third argument, a `Lomkit\Rest\Authorization\ActingUser` (`ActingUser::of($guard, $user)`). The authorizer, the decision cache and the metric cache of that context use its guard and user, also when the user is `null`, instead of the user of the request.

### Resource definitions

A resource holds no request state. Its context evaluates `fields()`, `scopes()`, `relations()`, `instructions()`, `actions()`, `metrics()`, `limits()`, `text()` and `gates()` once per request, when they are first read, and keeps the results until the request ends. The next request evaluates them again, with its own user.

- The declarations take no argument: `fields()`, `relations()`, `scopes()`, `limits()`, `alwaysSelect()`, `actions()`, `instructions()`, `text()`, `defaultOrderBy()`, `rules()`, `createRules()`, `updateRules()` and `gates()` of a resource, and the `fields()` of actions and instructions. `abilities()` takes the endpoint only: `abilities(Endpoint $endpoint): array`. Remove the `RestRequest $request` parameter from each override, and the argument of its `parent::` call: PHP refuses to load a class whose override keeps it, and names the method. A declaration that reads the request or the user calls `$this->request()`, the request of the resource's context: `if ($this->request()->user()?->is_staff) { ... }`. An action or an instruction calls `$this->request()` too: it returns the request of its resource. A resource, action or instruction that already defines a method named `request()` must give it this signature: `request(): Lomkit\Rest\Http\Requests\RestRequest`.
- The `calculatedFields`, `calculatedScopes`, `calculatedRelations`, `calculatedInstructions`, `calculatedActions`, `calculatedLimits`, `calculatedScoutFields` and `calculatedScoutInstructions` properties of resources are removed. Read the declarations from `$resource->definition()`, see below. `getScoutFields()`, `getScoutInstructions()` and `scoutInstruction()` are removed with the declarations they read, and so is the `Lomkit\Rest\Concerns\Resource\Scoutable` trait, see [Search engines](#search-engines).
- A queued or batched action does not carry the resource or its declarations: the worker builds the context again for the user who sent the request, and evaluates the declarations there, see [Actions](#actions). Closures in the declarations, such as field rules, scope fields, relation constraints, or actions and instructions built with closures, never reach the queue, and neither do the action and its input values.
- `Resource` does not define `__sleep()`, and the `Lomkit\Rest\Concerns\Resource\ForgetsRequestState` trait is removed. A resource that overrides `__sleep()` must not call `parent::__sleep()`.
- `$resource->definition()` returns the `Lomkit\Rest\Http\ResourceDefinition` that the context keeps for the request. It reads `fields()` (a `FieldSet`), `relations()`, `scopes()`, `actions()`, `metrics()`, `instructions()`, `limits()`, `text()` and `gates()`, and finds one declaration with `relation($name)` (a dotted path is accepted), `scope($name)`, `instruction($key)`, `actionExists($key)`, `action($key)` and `metric($key)`. `inputFields($actionOrInstruction)` returns the fields of an action or an instruction of the resource, a `FieldSet` read once per request. `getFields()`, `getRelations()`, `getScopes()`, `getLimits()`, `getActions()`, `getInstructions()`, `relation()`, `scope()`, `actionExists()`, `action()` and `instruction()` are removed from `Resource`, and `getFields()` from actions and instructions: replace `$resource->getFields()` with `$resource->definition()->fields()`, `$resource->getLimits()` with `$resource->definition()->limits()->allowed` and `$action->getFields($request)` with `$resource->definition()->inputFields($action)`. An override of a removed method is no longer called: change the declaration instead. A resource that already defines a method named `definition()` must give it this signature: `definition(): Lomkit\Rest\Http\ResourceDefinition`.
- `$resource->definition()->limits()` returns a `Lomkit\Rest\Http\ResourceLimits`: `allowed` holds the values of `limits()`, and `defaultLimit`, `includeLimit` and `maxTotal` the properties of the resource, checked as described in [Search](#search).
- `Lomkit\Rest\Concerns\Resource\ConfiguresRestParameters` is removed. `scopes()` is declared by `Lomkit\Rest\Concerns\Resource\DeclaresScopes`, `limits()` by `Paginable` and `alwaysSelect()` by `DeclaresFields`. A class that used the trait uses these three.

### Routing

- `operate()` takes only the request: `operate(OperateRequest $request)`. `$request->actionKey()` returns the key of the action's route, or `null` on the route of unknown keys, see below. A controller that overrides `operate($request, $action)` no longer loads: remove the second parameter. Actions now also work under route groups with URI or domain parameters, such as `Route::prefix('{tenant}')`.
- `Rest::resource()` now registers its routes through the package's own registrar. The URIs, HTTP methods and route names of the endpoints do not change; each action gets its own route, see below.
- `Rest::resource()` takes two arguments. Replace the `$options` array with the fluent methods: `only()`, `except()`, `names()`, `middleware()` and `withSoftDeletes()`. For the `as` option, use `names('prefix.users')` or a route group with `name()`. PHP ignores a third argument, so search your route files for each call that still passes one: a forgotten `['except' => ['destroy']]` registers `destroy`.
- The resource name must be one URI segment made of letters, digits, `-` and `_`. A dotted name (`users.posts`) throws: its `{user}` parameter was never used, so register the child resource on its own and scope its query in the resource. A slashed name (`admin/users`) throws: wrap the call in `Route::prefix('admin')`.
- `PendingResourceRegistration` is final and no longer extends Laravel's class. It keeps `only()`, `except()`, `withSoftDeletes()`, `names()`, `name()`, `middleware()`, `middlewareFor()`, `withoutMiddleware()`, `withoutMiddlewareFor()` and `register()`. `parameters()`, `parameter()`, `shallow()`, `scoped()`, `missing()` and `withTrashed()` are removed because they have no effect on these routes. `where()` and its variants, `metadata()` and the macros of Laravel's class are removed too: put `where()` or `metadata()` on the enclosing route group, for example `Route::where(['action' => '[a-z-]+'])->group(...)`. Repeated `names()` and `name()` calls add up: a prefix and exact names combine in any order.
- Every method that takes endpoint keys throws on an unknown key. The keys are `details`, `search`, `mutate`, `operate`, `metric`, `destroy`, `restore`, `forceDestroy` and `batch`, or the cases of `Lomkit\Rest\Http\Routing\Endpoint`. `withSoftDeletes()` only accepts `restore` and `forceDestroy`, and repeated calls add up.
- `Endpoint` has a `Batch` case, the opt-in route of `withBatchProgress()`, see [Actions](#actions). A `match` on `Endpoint` without a default arm handles it. `Endpoint::optIns()` is replaced by `Endpoint::softDeletes()`, which returns `Restore` and `ForceDestroy`.
- `withSoftDeletes([...])` no longer overrides `except()`. For example, `except('destroy')->withSoftDeletes('restore')` no longer registers `destroy`.
- `withSoftDeletes()` throws `InvalidResourceException` when the routes are registered if the model of the resource does not use `Illuminate\Database\Eloquent\SoftDeletes`. Add the trait to the model, or remove `withSoftDeletes()`.
- `middleware()` adds to the package middleware instead of replacing it, so `EnforceExpectsJson` stays on every route, next to `HandlePrecognitiveRequests` when precognition is enabled. Requests without `Accept: application/json` now get JSON errors instead of a redirect. Repeated middleware calls add up, resource middleware always comes before endpoint middleware, and endpoint middleware before the middleware of an action.
- `Route::resourceVerbs()` now changes the package URIs through the keys `search`, `mutate`, `actions`, `metrics`, `restore` and `forceDestroy`. An application that already sets one of these keys will see its URIs change.
- Two endpoints of one resource cannot share a URI or a route name: the registration throws.
- Each action that the resource declares has its own route, `POST {name}/actions/{uriKey}`, named `{name}.operate.{uriKey}`, registered before `POST {name}/actions/{action}` (`{name}.operate`). That last route answers the keys of no action: `403` to a user that `viewAny` refuses, `404` to the others, as before. `php artisan route:list` shows one route per action:

  ```
  POST  api/tickets/actions/close-tickets   tickets.operate.close-tickets
  POST  api/tickets/actions/{action}        tickets.operate
  ```

  `names('helpdesk')` gives `helpdesk.operate.close-tickets`, `name('operate', 'tickets.run')` gives `tickets.run.close-tickets`, and `Route::resourceVerbs(['actions' => 'run'])` gives `tickets/run/close-tickets`. `route('tickets.operate', ['action' => 'close-tickets'])` still gives the URL of the action.
- `Rest::resource()` reads the `actions()` of the resource when it registers the routes: at boot, without a user, or during `php artisan route:cache`. Return the same actions for every user and every request: refuse an action to some users with its `abilities()`, not by leaving it out of `actions()`. An action that `actions()` returns only later has no route and gets the answer of an unknown key, and so does a route whose action `actions()` no longer returns. With cached routes, run `php artisan route:cache` after you add, rename or remove an action. Keep `actions()` free of queries. `Rest::resource()` builds the resource through the container, and `actions()` and `metrics()` create the actions and metrics, so their constructors and the services these inject run at that point too: at boot, during every Artisan command such as `package:discover`, and on every request while the routes are not cached. There is no user, no tenant, and possibly no database or key at that point. `X::make()` calls the constructor with the arguments it receives. List an action or a metric that injects services by its class in `actions()` or `metrics()` (from 3.4): the container builds it only when it is used. In an instance, inject only services that need no user, tenant, database or key, and resolve the others when the action runs, in `handle()`. `instructions()` is read when a search or `/details` first needs it, not when the routes register. Cache the routes in production with `php artisan route:cache`. An action that throws when the actions are read, such as `Lomkit\Rest\Exceptions\InvalidActionException`, now throws when the routes register.
- Two actions of one resource with the same `uriKey()` throw `InvalidResourceRouteException` when the routes register: "Two endpoints of the resource use the route [POST tickets/actions/close-tickets].". Before, the second action could not be called.
- Each metric has its own route in the same way: `POST {name}/metrics/{uriKey}`, named `{name}.metric.{uriKey}`, before `POST {name}/metrics/{metric}` (`{name}.metric`). `Rest::resource()` reads `metrics()` with `actions()`, with the same rules: the same metrics for every user, `route:cache` again after a change, two metrics with one `uriKey()` throw, a metric that `metrics()` returns only later gets the answer of an unknown key. See [Metrics](#metrics).
- `Rest` and `PendingResourceRegistration` take the container as a last constructor argument. `Rest` comes from the container as before.
- `Lomkit\Rest\Http\Routing\ResourceRegistrar` is final, no longer extends Laravel's class and has a new API. `Rest` receives it from the container, so remove any container binding of `ResourceRegistrar` to your own class. The `Lomkit\Rest\Contracts\Http\Routing\Registrar` interface is removed.
- The force delete endpoint is renamed `forceDestroy`, like `destroy`, `ForceDestroyRequest` and the `forceDestroying` hooks: the controller method is `forceDestroy()`, the route name is `{name}.forceDestroy`, and the endpoint key and the `Route::resourceVerbs()` key are `forceDestroy`. The URI stays `{name}/force`. The policy ability stays `forceDelete`, like Laravel's, and so does `performForceDelete()`, which calls Eloquent's `forceDelete()`.

### Typed fields

`fields()` returns `Lomkit\Rest\Fields\Field` objects instead of column names. A string, or a name declared twice, throws `Lomkit\Rest\Exceptions\InvalidFieldException` with the name of the resource. Pick the type that matches the column, and add `->nullable()` to nullable columns:

| Column | Field |
| --- | --- |
| primary key | `ID::make('id')` |
| string, text | `Text::make('name')` |
| integer | `Integer::make('views')` |
| decimal, float | `Number::make('price')` |
| boolean | `Boolean::make('featured')` |
| date | `Date::make('published_on')` |
| datetime, timestamp | `DateTime::make('published_at')` |
| enum cast | `Enum::make('status')`, which reads the enum class from the model cast |
| json, jsonb, JSON cast | `Json::make('metadata')`, with or without a JSON cast on the model |

- `Json` works with or without a JSON cast on the model, or on the pivot class for a pivot field. When the model writes the attribute as it is, with no cast or a `string`, `encrypted` or `AsStringable` cast, and no set mutator, the field encodes the value before Eloquent writes it, and the response returns the decoded value. Any other cast, such as `array`, `json`, `collection`, `AsArrayObject`, `AsCollection`, `AsFluent`, `AsVector` or a cast class of the application, and a set mutator (`setMetadataAttribute()` or an `Attribute` with a `set` callback) receive the value as sent and encode it, as before. A `fillUsing()` callback still receives the value as sent. A `json` pivot column on the default `Pivot` class needs no custom pivot model.
- A `Json` value accepts at most 64 levels of nested arrays and objects, the top level included: a deeper value gets a 422 on its key in every write, action and instruction, where MySQL used to give a 500 above 100 levels. Send flatter values.
- `$resource->definition()->fields()` returns a `Lomkit\Rest\Fields\FieldSet` instead of an array of names. Call `->names()` to get the old list.
- A field named like the gates key, `rest.gates.key` (`gates` by default), throws `Lomkit\Rest\Exceptions\InvalidResourceException` when the fields of its resource are first read, because the gates of a row are returned under that key. Rename the field, or set `rest.gates.key` to another name.
- `rest:resource` generates `ID::make()` with the key name of the model, `ID::make('id')` by default. See [Generators](#generators).
- `Lomkit\Rest\Fields\DateTime` has the same short name as PHP's `\DateTime`. In a file that uses both, alias one of them.
- A field can declare `label()` and `messages()`. The label names the field's key in validation messages, and the messages replace Laravel's text for the rules of that key. See "Labels and messages" in [Validation engine](#validation-engine).
- A field gives its OpenAPI type with `toSchema()`, which returns a Scramble type (`Dedoc\Scramble\Support\Generator\Types\Type`): `ID` an `integer` or a `string` from the key type (`format: uuid` for a UUID key), `Text` a `string`, `Number` a `number`, `Integer` an `integer`, `Boolean` a `boolean`, `Date` a `string` with `format: date`, `DateTime` a `string` with `format: date-time`, `Enum` an `enum` of its backing values, `Json` an `object`. The document adds `null` for a `nullable()` field and the `meta()` of the field under `x-lomkit-meta`. A field type of the application documents a `string` until it overrides `toSchema()`. The package reads it only when Scramble builds the document:

  ```php
  use Dedoc\Scramble\Support\Generator\Types\NumberType;
  use Dedoc\Scramble\Support\Generator\Types\Type;

  class Money extends Field
  {
      public function toSchema(): Type
      {
          return new NumberType;
      }
  }
  ```

- A field gives the response form of a value with `render(mixed $value): mixed`, which receives the value read from the model or returned by `resolveUsing()`: `Number` and `Integer` turn a numeric string into a number, `Json` turns an empty array into `{}`, and the other types return the value as it is. A field type of the application that documents another type in `toSchema()` overrides `render()` to return that type. An application field type that already defines a method named `render()` must rename it or give it this signature.
- `examples(...$values)` gives the example values of a field, which its OpenAPI type lists under `examples`: `Text::make('title')->examples('Weekly report')`, `Text::make('priority')->examples('low', 'normal', 'urgent')`. Each call replaces the list. A value is an integer, a float, a string, a boolean, an array or `null`, and is not checked when the field is declared. An `Enum` field lists its cases in `enum` and needs no example. The request examples of the document use the first value.
- An `Enum` field can offer only some cases on writes, with a list of cases or a closure: `Enum::make('status')->offered([PostStatus::Draft, PostStatus::Published])`, `->offered(fn (PostStatus $status): bool => $status !== PostStatus::Archived)`. Without `offered()`, every case is offered. A case left out stays readable, filterable and sortable, so the rows that hold it keep working, but writes refuse it with `The selected {key} is invalid.` on its key: `mutate` attributes at every level, pivot fields, action, instruction and scope fields, Precognition included. The document lists the offered cases in the create, update, pivot and input schemas, and every case in the records and the filters; details add `offered` next to `values`. A case of another enum or a list that offers no case throws `InvalidFieldException` when the offered cases are first read. A field type of the application documents the values that writes accept with `toWriteSchema()`, which returns `toSchema()` unless it is overridden.

### Typed inputs

Scopes, instructions and actions declare their inputs with the same `Field` objects as resources. The payload does not change: scope parameters stay a positional list, and instruction and action fields stay a list of `{name, value}` entries. Input fields take `rules()` only: `creationRules()` and `updateRules()` describe writes, so declaring them on an input field throws `InvalidFieldException`.

```php
public function scopes(): array
{
    return [
        Scope::make('publishedSince')->fields([Date::make('since')]),
        Scope::make('popular')->fields([Integer::make('min_views')->default(100)]),
    ];
}

public function fields(): array // in an instruction or an action
{
    return [Boolean::make('featured')->default(true), Integer::make('min_views')->nullable()];
}
```

Scopes:

- `scopes()` returns `Lomkit\Rest\Scopes\Scope` objects instead of names. A string throws `Lomkit\Rest\Exceptions\InvalidScopeException` with the name of the resource.
- Each parameter binds to the field at the same position, in declared order. Reordering a scope's fields changes the positions clients must send.
- Parameters are validated against the field rules, cast to the field type and filled from `default()`. A position is required unless its field declares `default()`, and a nullable field accepts an explicit `null`. A missing or wrongly typed parameter now gives a 422 instead of a 500. Extra positions used to be ignored and named parameters used to bind by PHP argument name; both are now rejected with a 422, so clients that send them must switch to an exact positional list. The errors are under `search.scopes.<i>.parameters` or `search.scopes.<i>.parameters.<p>`.
- The model scope receives the cast values: a `Date` arrives as a `CarbonImmutable` at the start of the day, an `Integer` as an `int`. Update the scope's parameter types.
- Scopes run through Eloquent's `Builder::scopes()`, so the name must be a local scope of the model (a `scopeX()` method or a `#[Scope]` method). Builder methods and macros can no longer be called as scopes.
- `Builder::scope()` and `applyScopes()` are removed. Each scope of the search runs through `Lomkit\Rest\Query\Clauses\ScopeClause::of()`, with the cast values of its `ScopeNode`.

Instructions:

- `fields()` returns `Field` objects instead of a map of rules: `['min_views' => ['integer']]` becomes `[Integer::make('min_views')]`. The field rules are the type rules, `nullable` and `rules()`; rules that compare fields, such as `required_if:status,published`, `date_equals:since` or `Rule::date()->after('since')`, compare with the other inputs of the instruction, as described under Validation engine.
- `handle()` and `handleEngine()` receive a `Lomkit\Rest\Instructions\InstructionFields`, which reads the inputs as `ActionFields` does, see [Actions](#actions). An entry sent without `value` counts as absent.
- `Builder::instruction()` and `applyInstructions()` are removed. Each instruction of the search runs through `InstructionClause::of()`, with the cast values of its `InstructionNode`.
- An instruction applied to an include receives the relation's Eloquent builder.
- The conditions that a scope or an instruction adds form one group, joined to the rest of the search with `and`: an `orWhere()` at their top level no longer widens `perimeterQuery()`, the filters, the other scopes or the soft-delete condition. Check the scopes and instructions that start with `orWhere()` or hold one at their top level.

Actions:

- `fields()` returns `Field` objects instead of a map of rules.
- `handle()` and `withBatch()` receive the same cast values, with defaults filled in, in a `Lomkit\Rest\Actions\ActionFields`, see [Actions](#actions); a queued action receives them in the worker too. Before, queued and batched actions received the raw list of `{name, value}` entries.
- `OperateRequest::resolveFields()` is removed, see [Actions](#actions).
- The `fields()` of an action run once per request, during validation. Before, they ran twice. The request keeps the fields and the action does not, so a queued job still carries no declarations.

Instructions and actions:

- `Lomkit\Rest\Concerns\Fieldable` and its `field()` helper are removed. Use `$resource->definition()->inputFields($action)->find($name)`, which returns the `Field` or `null`.
- The fields are not bound to a model, so an `Enum` field names its enum class: `Enum::make('status', PostStatus::class)`.
- For actions, an entry without a name, or that is not an object, now gives a 422 under `fields.<i>.name` instead of a 500, as it already did for instructions. A name that is not a string fails with `must be a string`.
- `rest:action` and `rest:instruction` generate a `fields()` method that returns `[]`. Before, it declared a required `id` field that the action or the instruction did not use. See [Generators](#generators).

Meta:

- `Lomkit\Rest\Concerns\Metable` is removed. Actions, instructions and scopes use `Lomkit\Rest\Concerns\HasMeta`: `withMeta([...])` becomes `meta([...])`, which merges, and the `meta()` getter becomes `getMeta()`. The `$meta` property is private.

Details: scopes, instructions and actions list their inputs as entries, see [Details](#details).

### Actions

A queued or batched action no longer serializes its resource, its rows and its input values. The job holds the resource class, the action class and key, the input values as the client sent them, the keys of the rows and the user who sent the request. The worker builds the request context again for that user, finds the action among the `actions()` of the resource, casts the input values with the action's `fields()` and loads the rows by key.

- In the worker, `$this->request()->user()` returns the user who sent the request: in `handle()`, in `perimeterQuery()`, in the declarations and in the policies that the package checks, such as `$this->resource->authorizedTo('update', $post)`. Before, the worker ran as a guest. The worker uses the guard of the request, and logs nobody in: `auth()->user()` and the `Gate` facade still see no user there, so read the user with `$this->request()->user()`. An action whose `abilities()` returns `[]`, sent by a guest, runs as a guest.
- The worker finds the user with the user provider of the guard. When the provider no longer finds the user, or returns a user of another class, the job fails with `Lomkit\Rest\Exceptions\QueuedActionException`: "The queued action cannot find the user [App\Models\User] with the identifier [7] through the [web] guard.". A user whose identifier is not an integer or a string cannot queue an action: the request fails with the same exception.
- The worker loads the rows again by key, in the order of the request, with the global scopes of the model, with `search.trashed` when the search sends it, and through `perimeterQuery()` with the user. A row that was deleted, soft-deleted or moved out of the perimeter before the worker runs is not given to the action, and a job whose rows are all gone does not call `handle()`. Before, the worker restored the rows by key without `perimeterQuery()` and without global scopes, soft-deleted rows included. For a text search on a search engine, the worker loads the keys without `perimeterQuery()`, as the request does, see [Search engines](#search-engines).
- The worker loads the columns of the rows, without the `includes` and `aggregates` of the search. Load the relations that `handle()` needs in `handle()`: `$models->load('author')`. Before, the worker loaded again the relations that the request had loaded.
- The worker finds the action by its `uriKey()` among the `actions()` of the resource, so the options set when declaring it are kept. When the resource no longer declares it, for example after a deploy, or when `actions()` depends on the user, the job fails with `QueuedActionException`: "The resource [App\Rest\Resources\PostResource] no longer declares the action [App\Rest\Actions\PublishPosts] under the key [publish-posts].". The `fields()` of the action run again in the worker.
- The worker finds the user, the resource and the rows on the database connections that are current when the job runs. With several tenants, initialise the tenant in the worker before the job runs, as the `QueueTenancyBootstrapper` of stancl/tenancy 3 does from the job payload. Without it, with a database per tenant, the job fails on the central connection when it looks up the user; with a single database whose tenant scope adds no constraint while no tenant is set, the job loads its rows by key across tenants.
- `Action` no longer uses `Queueable`, `Dispatchable` and `SerializesModels`: `onQueue()`, `onConnection()`, `delay()`, `dispatch()` and the `$connection`, `$queue` and `$delay` properties are removed, and a `$queue` or `$connection` property on an action no longer routes its jobs. Put Laravel's queue attributes on the action, or route the action class with `Queue::route()`:

  ```php
  use Illuminate\Queue\Attributes\Queue;
  use Illuminate\Queue\Attributes\Tries;
  use Lomkit\Rest\Actions\ActionFields;

  #[Queue('exports')]
  #[Tries(3)]
  class ExportOrders extends Action implements ShouldQueue
  {
      public function handle(ActionFields $fields, Collection $models): void
      {
          // Runs in the worker as the user who sent the request.
      }
  }
  ```

  ```php
  Queue::route(ExportOrders::class, 'exports', 'redis');
  ```

  `#[Connection]`, `#[Queue]`, `#[Delay]`, `#[Tries]`, `#[Timeout]`, `#[Backoff]`, `#[MaxExceptions]` and `#[FailOnTimeout]` apply to the jobs of the action. An attribute wins over a route. A batched action sends its batch to the same connection and queue.
- `release()`, `attempts()`, `fail()`, `delete()` and `batch()` work in `handle()`: the worker gives the action its job and its batch.
- An action that implements `Illuminate\Contracts\Queue\ShouldBeEncrypted` gets its queued payload encrypted, input values included.
- One run of a queued or batched action creates at most `limits.sizes.jobs` jobs, 100 by default and at least 1. When its rows need more jobs, each job takes the number of rows divided by `limits.sizes.jobs`, rounded up, instead of `$chunkCount`: 250 rows with a `$chunkCount` of 2 give 84 jobs of 3 rows, not 125 jobs. Raise `limits.sizes.jobs` if each job must keep `$chunkCount` rows.
- The job class is `Lomkit\Rest\Actions\QueuedAction`, and `Lomkit\Rest\Actions\CallRestApiAction` is removed. In tests, assert `Queue::assertPushed(QueuedAction::class)`. The job shows the action class as its name.
- Run the queued actions of the previous version before you deploy this one: a job queued before the upgrade cannot run after it.
- A resource and its `RestContext` can no longer be serialized. Do not put a resource, an action or a context in a job of your own: pass the class names and the keys.
- `Lomkit\Rest\Actions\ActionTarget` sets the rows that an action runs on. It replaces the `$standalone` and `$targeted` properties and the `standalone()`, `targeted()`, `isStandalone()` and `isTargeted()` methods:

  | Target | Request | Rows | Before |
  |---|---|---|---|
  | `ActionTarget::Search`, the default | `search` is required, `resources` is refused | the rows that `search` matches inside `perimeterQuery()`, every row with `"search": {}`, at most `$maxResources` | neither `standalone` nor `targeted` |
  | `ActionTarget::Resources` | `resources` is required, `search` is refused | the rows of the keys in `resources`, at most `$maxResources` | `targeted()` |
  | `ActionTarget::None` | `search` and `resources` are refused | no row: `handle()` receives an empty collection | `standalone()` |

  Set the target as a property of the action, or when the resource declares the action:

  ```php
  use Lomkit\Rest\Actions\ActionTarget;

  class DeactivateUsers extends Action
  {
      public ActionTarget $target = ActionTarget::Resources;
  }
  ```

  ```php
  public function actions(): array
  {
      return [SendDigest::make()->target(ActionTarget::None)];
  }
  ```

- An action with the `Search` target requires `search`. Send `"search": {}` to run an action on every row of the perimeter; a body without `search` answers 422 under `search`: "The search field is required.". Before, a body without `search` ran the action on every row. Add `"search": {}` to each client call that runs such an action without a search.
- Replace `public bool $standalone = true` and `->standalone()` with `public ActionTarget $target = ActionTarget::None` and `->target(ActionTarget::None)`. Replace `public bool $targeted = true` and `->targeted()` with `ActionTarget::Resources`. Replace `$action->isStandalone()` and `$action->isTargeted()` with `$action->target === ActionTarget::None` and `$action->target === ActionTarget::Resources`.
- Search your actions for `standalone` and `targeted` before you deploy. A `$standalone` or `$targeted` property that stays on an action is no longer read: the action then has the `Search` target, a request without `search` answers 422, and a request with `"search": {}` runs it on every row that `perimeterQuery()` returns. A call to `standalone()` or `targeted()` fails with "Call to undefined method".
- `Lomkit\Rest\Exceptions\InvalidActionStateException` is removed. An action has one target.
- In the details response, each action entry gives `target`, `"search"`, `"resources"` or `"none"`, in place of `standalone` and `targeted`:

  ```json
  {"name": "Deactivate Users", "uriKey": "deactivate-users", "target": "resources", "fields": [], "meta": {}, "destructive": false, "confirm": null}
  ```

  Scramble documents `target` as a string with these three values.
- `php artisan rest:action` generates an action without a target: it has the `Search` target.
- `handle()` and `withBatch()` receive a `Lomkit\Rest\Actions\ActionFields` instead of an array, and so does a queued action in the worker. PHP refuses to load an action whose `handle()` or `withBatch()` still declares `array $fields`, and the error names the method:

  | Before | Now |
  |---|---|
  | `handle(array $fields, Collection $models)` | `handle(ActionFields $fields, Collection $models)` |
  | `withBatch(array $fields, PendingBatch $batch)` | `withBatch(ActionFields $fields, PendingBatch $batch)` |
  | `$fields['plan']` | `$fields->plan` |
  | `$fields['reason'] ?? null` | `$fields->reason` |
  | `array_key_exists('reason', $fields)` | `$fields->has('reason')` |
  | `isset($fields['reason'])` | `$fields->filled('reason')` |
  | `$fields` as an array | `$fields->toArray()` |

  ```php
  use Lomkit\Rest\Actions\ActionFields;

  public function handle(ActionFields $fields, Collection $models): void
  {
      foreach ($models as $subscription) {
          $subscription->update(['expires_at' => $fields->expires_at, 'plan' => $fields->plan]);
      }
  }
  ```
- Each input that `fields()` declares is a property, cast to its field type, with its `default()` filled in: a `Date` is a `CarbonImmutable`, an `Enum` the case. An input that the client did not send and that has no default is `null`. `has('reason')` is true when the client sent the input, `null` included, or when its field declares `default()`. `filled('reason')` is true when `has()` is true and the value is not `null`, and so is `isset($fields->reason)`. `only('plan', 'reason')` and `toArray()` return the inputs that `has()` reports, by name, in the order of `fields()`.
- Reading an input that `fields()` does not declare throws `Lomkit\Rest\Exceptions\InvalidFieldException`, a `LogicException`, also through `isset()`, `has()`, `filled()` and `only()`: "App\Rest\Actions\ExtendSubscriptions::fields() does not declare the input [seat].". Before, `$fields['seat'] ?? null` read `null`. Check the actions that extend another action and declare their own `fields()`: the `handle()` that they inherit must read only their inputs.
- `$fields->user()` returns the user who sent the request, `null` for a guest, also in the worker, and `$fields->target()` the `ActionTarget` of the action. `ActionFields` is read only.
- `ActionFields` can be serialized, for example to pass it to a job of your own. It keeps the cast values, the target and a reference to the user, and finds the user again through the user provider of the guard when it is unserialized. When the provider no longer finds the user, `unserialize()` throws `QueuedActionException`.
- `OperateRequest::resolveFields()` is removed. `handle()` receives the values in its `ActionFields`, and `$request->payload()->fields` keeps the input values of the request, see [Validation engine](#validation-engine).
- Instructions: `handle(InstructionFields $fields, Builder $query)` and `AppliesToEngine::handleEngine(InstructionFields $fields, EngineQuery $query)`. `Lomkit\Rest\Instructions\InstructionFields` reads the inputs as `ActionFields` does, without `user()` and `target()`; both extend `Lomkit\Rest\Fields\FieldValues`. Scope parameters do not change: the model scope still receives the cast values as arguments.
- `impacted` in the response of `operate` is the number of rows that the action ran on: the rows given to `handle()`, or the rows put into the jobs of a queued or batched action. Before, an action whose `search` sent a `limit` answered that limit, even when the search matched fewer rows: `{"search": {"limit": 50}}` on 11 rows answered `"impacted": 50`, and now answers `11`. A queued action counts the rows of its jobs when the request ends: the worker can later find fewer rows, see above.
- An action can answer with a result. Override `respond()` and return a `Lomkit\Rest\Actions\ActionResponse`:

  ```php
  use Lomkit\Rest\Actions\ActionFields;
  use Lomkit\Rest\Actions\ActionResponse;

  public function respond(ActionFields $fields, int $impacted): ?ActionResponse
  {
      return ActionResponse::message("{$impacted} subscriptions extended");
  }
  ```

  `respond()` runs once, in the request, after the last chunk: after `handle()` ran on every chunk, or after the jobs or the batch of a queued action were sent. It receives the `ActionFields` that `handle()` received and `impacted`. It does not run when `handle()` throws. It returns `null` by default.
- The response of `operate` gives `result`, `null` when `respond()` returns `null`:

  ```json
  {"data": {"impacted": 11, "result": {"type": "message", "message": "11 subscriptions extended"}}}
  ```

  | `respond()` returns | `result` |
  |---|---|
  | `ActionResponse::message('Done')` | `{"type": "message", "message": "Done"}` |
  | `ActionResponse::danger('2 subscriptions are locked')` | `{"type": "danger", "message": "2 subscriptions are locked"}` |
  | `ActionResponse::download($url, 'subscriptions.csv')` | `{"type": "download", "url": "...", "name": "subscriptions.csv"}` |
  | `ActionResponse::redirect($url)` | `{"type": "redirect", "url": "..."}` |
  | `ActionResponse::created($invoices)` | `{"type": "created", "keys": [29, 30]}` |
  | `ActionResponse::data(['export' => 41, 'rows' => 120])` | `{"type": "data", "data": {"export": 41, "rows": 120}}` |
  | `ActionResponse::message('Export started')->withData(['export' => 41])` | `{"type": "message", "message": "Export started", "data": {"export": 41}}` |
  | `null` | `null` |

  The status stays 200. The package does not send the file or follow the URL: the client acts on the result. `created()` takes the models, in a collection or an array, and gives their keys in that order; read the rows with a search. `data()`, and `withData()` on every type, take an array with string keys and give it as a JSON object, `{}` when empty; a list throws `Lomkit\Rest\Exceptions\InvalidActionException`.
- Clients that compare the whole response body of `operate` now also receive `result`.
- `->destructive()` and `->confirm('Extend the selected subscriptions?')` mark an action for clients, when the resource declares it or as the `$destructive` and `$confirm` properties of the action. The details response gives both in each action entry, after `meta`: `"destructive": false` and `"confirm": null` by default. Scramble documents both. The endpoint runs the action the same way. Each entry also gives `authorized`, see [Details](#details).
- An action can ask for a confirmation that the endpoint checks: `confirmation(ActionFields $fields, int $rows): ?Lomkit\Rest\Confirmation\Confirmation` returns `null` by default. When it returns `Confirmation::make('Extend 37 subscriptions?')`, the endpoint answers `428` with `{"message", "confirmation": {"token", "expires_at", "data"}}` and runs nothing; the same body sent again with `"confirmation": "<token>"` runs the action. The token is signed with `app.key`: set `APP_KEY` before an action returns a confirmation. Each action entry of the details response gives `confirmation`, after `confirm`: `true` when the action declares `confirmation()`. An action that already defines `confirmation()` or `requiresConfirmation()` gives them this signature and this meaning. The operate body reads `confirmation` as a string: another type is a `422`.
- `Action::handleRequest()` returns `Lomkit\Rest\Http\OperateResponse`, which holds `impacted` and `result`, instead of the count, and the `operate()` method of the controller returns that `OperateResponse`. A class that overrides one of them declares the new return type: PHP refuses to load an override that keeps `int` or `Illuminate\Http\Response`, and names the method.
- An action can check a policy ability on each row it runs on. Return the ability from `authorizeEach()`:

  ```php
  public function authorizeEach(): ?string
  {
      return 'update';
  }
  ```

  The action checks the ability through the resource's `authorizedTo()` on every row before it runs on any row: it reads the rows chunk by chunk, checks them, then reads them again to run. A refused row gives the status and the message of the first refusal, `{"message": "Closed tickets are read-only."}`, and `AuthorizationDenied` holds every refused row, at most 50, under `resources.<index>` for the `Resources` target or `search` for the `Search` target. No row is handled, no job is queued and no batch is created. `authorizeEach()` returns `null` by default: no row is checked.
- With `->skipUnauthorized()` when the resource declares the action, or `public bool $skipUnauthorized = true`, the action runs on the allowed rows only: each chunk is checked just before it is handled or queued, a refused row is left out, and `impacted` counts the rows handled. A chunk without an allowed row is not handled.
- The rows are checked in the request. A queued action does not check them again in the worker: call `$this->resource->authorizedTo('update', $model)` in `handle()` to check the rows as they are when the job runs.
- A row is checked as the request reads it. A search with `sorts` or a `limit`, and the `Resources` target, run the action on the rows whose keys were checked: a row that enters the search after the checks is not given to the action. A search without `sorts` and without `limit` reads its rows again after the checks: a row that enters the search in between is given to the action without a check. A row that changes after its check is not checked again.
- An action that calls `skipUnauthorized()` without an ability in `authorizeEach()`, or returns an ability on the `None` target, throws `Lomkit\Rest\Exceptions\InvalidActionException` when the resource's actions are read, for example on the details endpoint.
- An action that already defines `authorizeEach()`, `skipUnauthorized()` or `ensureValid()`, or a `$skipUnauthorized` property, gives them these signatures and this meaning.
- An action reads its rows in chunks that stay in place when the action changes them. Without `sorts` and without `limit` in its `search`, it reads the rows in the order of their key, from the lowest, each chunk after the last key of the previous one. With `sorts` or a `limit`, it reads the keys of the rows first, in the order of the search, then loads each chunk of keys through the same search. Before, it read pages of `chunkCount` rows by offset, so an action that changed a column that its search filters on skipped rows: a search on `status` `open` that closed 1,000 open tickets closed 500 of them. It now closes 1,000.
- The chunks of a search without `sorts` and without `limit` come in the order of the key, from the lowest, and no longer in the order of `defaultOrderBy()`. Add `sorts` to choose the order.
- A row that no longer matches the search when its chunk is loaded is not given to the action, and `impacted` does not count it.
- An action with the `Resources` target gives `handle()` its rows in the order of `resources`, in chunks of `chunkCount` keys. Before, they came in the order of `defaultOrderBy()`.
- Every target is capped by the `$maxResources` property of the action, 1000 by default. An action whose `search` matches more rows answers 422 under `search` before it runs on any row: "This action can be run on at most 1000 resources; narrow the search.". Before, only the `Resources` target and a text search on a search engine were capped. A search without `sorts` and without `limit` counts its rows first; with `sorts` or a `limit`, the action reads at most `$maxResources` + 1 keys. Raise the cap on an action that runs on more rows, or set it to `null` to remove it: the action then runs on every row that its search matches or that `resources` names, and does not count them first. A redeclared property takes the `?int` type:

  ```php
  public ?int $maxResources = 5000;
  ```

  `->maxResources(5000)` or `->maxResources(null)` sets it when the resource declares the action.
- Each chunk of an action runs in a database transaction on the connection of the model of the resource, in the request or, for a queued action, around `handle()` in the worker. Before, a synchronous chunk ran on the default connection, so the rows of a model on another connection were written outside it, and a queued job ran without a transaction: when `handle()` throws on row 50 of a job, rows 1 to 49 of that job are now rolled back. Call `->withoutTransaction()` on a queued action that must keep them.
- The `$transaction` property of the action chooses its transactions: `ActionTransaction::Chunk`, the default, gives each chunk its own; `ActionTransaction::Whole`, or `->atomic()` when the resource declares the action, runs every chunk in one, so that when `handle()` throws on a chunk, the rows of every chunk are rolled back; `ActionTransaction::None`, or `->withoutTransaction()`, opens none, so that each row is written when `handle()` writes it, for an action that calls an external service on each row or commits its own progress. Without `Whole`, the rows written before a failure stay written and the request answers with the error. `respond()` runs after the commit.

  ```php
  use Lomkit\Rest\Actions\ActionTransaction;

  public ActionTransaction $transaction = ActionTransaction::None;
  ```

  An action that implements `ShouldQueue` and runs with `Whole` throws `Lomkit\Rest\Exceptions\InvalidActionException` when the resource's actions are read: "App\Rest\Actions\ExportOrders runs its chunks in one transaction (ActionTransaction::Whole), but it implements ShouldQueue: its chunks run in the worker, outside the request."
- `ActionTransaction::Row`, or `->transactionPerRow()` when the resource declares the action, runs each row in its own transaction, in the request and in the jobs of a queued action, whatever `$chunkCount`. The rows reach `handleRow(ActionFields $fields, Model $row): void`, inside the transaction of the row, instead of `handle()`; `beforeRow(ActionFields $fields, Model $row): void` runs just before, outside any transaction, for a call to an external service. When a row throws, its transaction is rolled back, the run (or the job) stops there and the rows before it stay written. A deadlock runs the transaction of the row again, `handleRow()` included, but not `beforeRow()`.

  ```php
  use Illuminate\Database\Eloquent\Model;
  use Lomkit\Rest\Actions\ActionFields;
  use Lomkit\Rest\Actions\ActionTransaction;

  public ActionTransaction $transaction = ActionTransaction::Row;

  public function beforeRow(ActionFields $fields, Model $row): void
  {
      $this->billing->reserveInvoiceNumber($row);
  }

  public function handleRow(ActionFields $fields, Model $row): void
  {
      $row->update(['status' => 'invoiced']);
  }
  ```

  An action with `Row` throws `Lomkit\Rest\Exceptions\InvalidActionException` when the resource's actions are read if it does not declare `handleRow()`, if it declares `handle()`, or if its target is `None`, and so does an action that declares `handleRow()` or `beforeRow()` without `Row`: "App\Rest\Actions\InvoiceOrders runs each row in its own transaction (ActionTransaction::Row), but it does not declare handleRow(): with Row, each row reaches handleRow(ActionFields $fields, Model $row) instead of handle()."
- An action that already defines `atomic()`, `transactionPerRow()`, `withoutTransaction()`, `beforeRow()`, `handleRow()` or a `$transaction` property gives them this signature and this meaning.
- A batched action (`BatchableAction`) gives the id of its batch in the response, between `impacted` and `result`:

  ```json
  {"data": {"impacted": 250, "batch": "9f0c4d2e-5a1b-4c3d-8e7f-0a1b2c3d4e5f", "result": null}}
  ```

  Read the batch with `Bus::findBatch($id)`. The batch keeps the resource, the action and the user who started it in its options, under `lomkit_rest_owner`.
- `withBatchProgress()` on `Rest::resource()` adds `GET {name}/actions/{action}/batches/{batch}`, named `{name}.batch`:

  ```php
  Rest::resource('invoices', InvoiceController::class)->withBatchProgress();
  ```

  It answers the user who started the batch, through the same guard:

  ```json
  {"data": {"id": "9f0c4d2e-5a1b-4c3d-8e7f-0a1b2c3d4e5f", "total_jobs": 3, "pending_jobs": 1, "failed_jobs": 0, "progress": 67, "finished": false, "cancelled": false}}
  ```

  Another user, a guest, another action and an unknown batch get a 404, and so does every batch started by a guest. The route checks the abilities that the resource's `abilities()` returns for `Endpoint::Batch`, none by default.
- The jobs of a batched action skip their rows once the batch is cancelled, with Laravel's `SkipIfBatchCancelled` middleware: `$this->batch()?->cancel()` in `handle()`, or `Bus::findBatch($id)?->cancel()`, stops the jobs that did not run yet.
- `DispatchAction::dispatch()` returns the `OperateResponse` of the action, without `result`; `OperateResponse::answer()` gives a copy with the result.
- An action can carry its own route middleware. Add it when the resource declares the action, or as properties of the action:

  ```php
  public function actions(): array
  {
      return [
          ExportTickets::make()->middleware('throttle:exports'),
          ReportOutage::make()->withoutMiddleware('auth:sanctum'),
      ];
  }
  ```

  ```php
  class ExportTickets extends Action
  {
      public array $middleware = ['throttle:exports'];
  }
  ```

  The route of the action gets the package middleware, the middleware of the resource, the middleware of `middlewareFor('operate', ...)`, then its own. `withoutMiddleware()` removes a middleware of any of these, of the route group and of the controller. Name the middleware as it is declared, with its parameters: `withoutMiddleware('auth:sanctum')` for `->middleware('auth:sanctum')`. An action whose `abilities()` returns `[]` and that removes the authentication middleware runs for guests. `middlewareFor('operate', ...)` and `withoutMiddlewareFor('operate', ...)` still apply to every action.
- An action that already defines `middleware()` or `withoutMiddleware()`, or a `$middleware` or `$withoutMiddleware` property, gives them these signatures and this meaning.

### Events

The controller hooks are removed. The resource has endpoint events instead: public methods that receive a typed payload and run at fixed moments. Override them on the resource:

| Controller hook (removed) | Resource event | When it runs |
|---|---|---|
| `beforeDetails()` | `describing(): void` | once `viewAny` passed, before the details are built |
| (none) | `described(array $details): void` | after the details are built |
| `beforeSearch()` | `searching(SearchContext $search): void` | after validation, before any query; also for the search of an action or a metric |
| `afterSearch()` | `searched(LengthAwarePaginator $page): void` | after the query and the includes are read, before the rows are rendered |
| `beforeMutate()` | `mutatingAll(array $entries): void` | inside the transaction, after the row checks, before the first write |
| `afterMutate()` | `mutatedAll(array $operations): void` | inside the transaction, after the last write; the `response` block is read after the commit |
| `beforeOperate()` | `operating(Action $action, ActionFields $fields): void` | after the row checks of `authorizeEach()`, before the first chunk; inside the transaction of an action with `ActionTransaction::Whole` (`atomic()`) |
| `afterOperate()` | `operated(Action $action, ActionFields $fields, int $impacted): void` | after the last chunk, before `respond()`; inside the transaction of an action with `ActionTransaction::Whole` (`atomic()`) |
| `beforeDestroy()`, `beforeRestore()`, `beforeForceDestroy()` | `destroyingAll(Collection $models)`, `restoringAll()`, `forceDestroyingAll()` | inside the transaction, after the row checks, before the first row |
| `afterDestroy()`, `afterRestore()`, `afterForceDestroy()` | `destroyedAll(Collection $models)`, `restoredAll()`, `forceDestroyedAll()` | inside the transaction, after the last row |

- Move the code of each hook to its event on the resource, and delete the hook. PHP refuses to load a controller that marks a removed hook with `#[\Override]`, and names the method; a hook without the attribute is no longer called. The controller keeps `$resource` only.
- The events run after the entry checks and the validation. The events of `mutate`, `operate`, `destroy`, `restore` and `forceDestroy` also run after the checks of each row: where `beforeMutate()` or `beforeDestroy()` ran before them, their events run after them, and a row that a policy refuses runs no event. `searching()` runs before any row is read.
- An event that throws stops the endpoint. A `ValidationException` gives a 422 and an `AuthorizationException` a 403. Inside a transaction, the throw rolls it back: `mutatedAll()` and `destroyedAll()` can undo the write. Before, `afterMutate()` and `afterDestroy()` ran after the commit. An action without `ActionTransaction::Whole` commits each chunk, or writes each row at once with `ActionTransaction::None`: a throw in `operated()` leaves the rows written and skips `respond()`. Jobs of a queued action are pushed when their chunk is read, unless a `GuardsWrites` extension applies (then once every chunk passed, after `operated()`); a throw in `operated()` does not recall them, and a batch is not dispatched.
- `searched()` receives the page that the response renders. Before, `afterSearch()` ran before the query. `described()` is new: the controller had no hook after the details.
- An event cannot change what the endpoint does: it returns nothing, and its payload is read-only. Do not change the rows, the page or the operations it receives. Read the request with `$this->request()`: it is the request of the endpoint. An edit of its input changes nothing.
- `mutatingAll()` receives the entries of the mutation, each a `Lomkit\Rest\Mutations\MutationNode` with its `operation`, `key`, `attributes` and `relations`. `mutatedAll()` receives the operations that the response returns under `operations`.
- Refuse a search that combines filters in `searching()`. The check also applies to the search of an action, before any row is read, and to the search of a metric:

  ```php
  use Illuminate\Validation\ValidationException;
  use Lomkit\Rest\Search\SearchContext;

  public function searching(SearchContext $search): void
  {
      if ($search->filtersOn('from') && ! $search->filtersOn('to')) {
          throw ValidationException::withMessages(['search.filters' => 'The from filter requires a to filter.']);
      }
  }
  ```

- Log a deletion:

  ```php
  use Illuminate\Database\Eloquent\Collection;

  public function destroyedAll(Collection $tickets): void
  {
      ActivityLog::record('tickets.destroyed', $tickets->modelKeys());
  }
  ```

- The resource now declares `describing()`, `described()`, `searching()`, `searched()`, `mutatingAll()`, `mutatedAll()`, `operating()`, `operated()`, `destroyingAll()`, `destroyedAll()`, `restoringAll()`, `restoredAll()`, `forceDestroyingAll()` and `forceDestroyedAll()`. A resource method with one of these names and another signature no longer loads: rename it.
- The queued jobs of an action run no event: the events run in the request.

Laravel events:

- After each write, the package dispatches a Laravel event through the event dispatcher, for every resource. Listen to it with `Event::listen()` in place of a resource event that only reports the write. `resource` is the class of the resource:

  | Event (`Lomkit\Rest\Events`) | Endpoint | Properties |
  |---|---|---|
  | `ResourceMutated` | `mutate` | `resource`, `operations` (the `operations` of the response, as arrays) |
  | `ResourceDestroyed`, `ResourceForceDestroyed` | `destroy`, `forceDestroy` | `resource`, `model` (the class of the model), `keys` (the keys of the rows, in the order of `resources`) |
  | `ResourceRestored` | `restore` | `resource`, `models` (the `Collection` that `restoredAll()` receives) |
  | `ActionOperated` | `operate` | `resource`, `action` (the class of the action), `uriKey`, `fields` (the values of the fields, by name), `impacted`, `batch` (the id of the batch, or `null`) |

- The event is dispatched once the write is committed, once per request: never for a write that rolls back, nor for an attempt that a deadlock runs again. The events implement `ShouldDispatchAfterCommit`: inside a transaction of your application, they wait for its commit, and a rollback drops them. A listener cannot refuse or change the write: refuse it in the resource events.
- `ActionOperated` is dispatched once the run ends without error: after the last chunk, after the commit of `ActionTransaction::Whole`, and, for a queued action, in the request once the jobs are queued and the batch is dispatched. A run that throws dispatches nothing, even when earlier chunks stay committed. The queued jobs dispatch no event. Searches, details and metrics dispatch none.
- A listener filters by resource: `$event->resource === TicketResource::class`. Log every deletion:

  ```php
  use Illuminate\Support\Facades\Event;
  use Lomkit\Rest\Events\ResourceDestroyed;

  Event::listen(ResourceDestroyed::class, fn (ResourceDestroyed $event) => ActivityLog::record($event->resource, 'destroyed', $event->keys));
  ```

- A listener may implement `ShouldQueue`. The events serialize: `ResourceRestored` uses `SerializesModels`, so the worker reloads its rows. `ResourceDestroyed` and `ResourceForceDestroyed` carry keys, since a deleted row may no longer load.
- A resource method that already dispatches its own event for these writes now runs next to the package event: remove one of the two.
- `KeysOutOfReach` (`Lomkit\Rest\Events`) is new: the package dispatches it when a request names keys that the `perimeterQuery()` of their resource does not return, so a listener can record it. It covers the `key` of a `mutate` entry and of a relation entry (`attach`, `detach`, `update`, `sync`, `toggle`, `delete`), the `resources` of an action, `destroy`, `restore` and `forceDestroy`. One event per resource and per request, dispatched before the `422`, which does not change. Properties: `resource`, `model` (the class of the model), `endpoint` (an `Endpoint` case), `keys` (at most 50), `paths` (the payload paths of the keys, such as `mutate.0.relations.tags.1.key`, at most 50), `capped` (`true` when keys or paths were left out), `guard`, `user` (the identifier of the user, or `null`). A key refused for another reason (its type, a repeated key, a list over its limit) dispatches nothing. A Precognition request dispatches it when it validates the keys.

Hooks of each row and the perimeter:

- The hooks of each row, the `perform*()` methods, `perimeterQuery()` and the closure of `ScoutEngine::perimeter()` no longer take the request. Read it with `$this->request()`: it is the request of the endpoint, such as `DestroyRequest`, also in the hooks and the perimeter of a nested entry or an include, and in the worker of a queued action. Remove the request parameter from each override, and the argument of its `parent::` call. PHP refuses to load a class whose override keeps it, and names the method. A perimeter closure that keeps it throws an `ArgumentCountError` when a text search runs.

  | Before | Now |
  |---|---|
  | `mutating(MutateRequest $request, array $requestBody, Model $model)` | `mutating(MutationNode $entry, Model $model)` |
  | `mutated(MutateRequest $request, array $requestBody, Model $model)` | `mutated(MutationNode $entry, Model $model)` |
  | `destroying(DestroyRequest $request, Model $model)`, `destroyed()` | `destroying(Model $model)`, `destroyed(Model $model)` |
  | `restoring(RestoreRequest $request, Model $model)`, `restored()` | `restoring(Model $model)`, `restored(Model $model)` |
  | `forceDestroying(ForceDestroyRequest $request, Model $model)`, `forceDestroyed()` | `forceDestroying(Model $model)`, `forceDestroyed(Model $model)` |
  | `performDelete(RestRequest $request, Model $model)`, `performRestore()`, `performForceDelete()` | `performDelete(Model $model)`, `performRestore(Model $model)`, `performForceDelete(Model $model)` |
  | `perimeterQuery(RestRequest $request, Builder $query): Builder` | `perimeterQuery(Builder $query): Builder` |
  | `ScoutEngine::make()->perimeter(fn (EngineQuery $query, RestRequest $request) => ...)` | `ScoutEngine::make()->perimeter(fn (EngineQuery $query) => ...)` |

- `mutating()` and `mutated()` receive the entry as a `Lomkit\Rest\Mutations\MutationNode`, the node of `$request->payload()` itself, instead of an array: `operation` (a `Lomkit\Rest\Fields\MutationOperation`), `key` (`null` on `create`, a list for an entry that sends several keys), `attributes`, `pivot`, `withoutDetaching`, `relations` (the nodes of each relation that the entry sends), `type` (the morph type of a `MorphTo` entry), `depth` and `path`. Replace `$requestBody['attributes']['title']` with `$entry->attributes['title']`, and `$requestBody['operation'] === 'create'` with `$entry->operation === MutationOperation::Create`. `MutationNode::toArray()` is removed.
- The hooks run at the same moments as before, inside the transaction of their endpoint.

  ```php
  use Illuminate\Contracts\Database\Eloquent\Builder;
  use Illuminate\Database\Eloquent\Model;
  use Lomkit\Rest\Fields\Integer;
  use Lomkit\Rest\Fields\MutationOperation;
  use Lomkit\Rest\Mutations\MutationNode;
  use Lomkit\Rest\Text\Engine\EngineQuery;
  use Lomkit\Rest\Text\ScoutEngine;
  use Lomkit\Rest\Text\TextSearch;

  public function perimeterQuery(Builder $query): Builder
  {
      return $query->where('team_id', $this->request()->user()->team_id);
  }

  public function text(): ?TextSearch
  {
      return ScoutEngine::make()->perimeter(
          fn (EngineQuery $query) => $query->where('team_id', '=', $this->request()->user()->team_id),
          [Integer::make('team_id')],
      );
  }

  public function mutating(MutationNode $entry, Model $model): void
  {
      if ($entry->operation === MutationOperation::Create) {
          $model->setAttribute('created_by', $this->request()->user()->id);
      }
  }
  ```

- The callbacks of `requiredOnCreation()` and the other relation constraints keep their request argument.

### Metrics

Metrics are new in 3.0. A resource declares them in `metrics()`, and each metric gets its own route, `POST {name}/metrics/{uriKey}`. A metric extends `Lomkit\Rest\Metrics\Metric`, names the type of its result in `type()` and computes it in `calculate()`. The query it receives holds the perimeter of the resource and the search of the request.

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Metric;
use Lomkit\Rest\Metrics\MetricResult;

class TicketBacklog extends Metric
{
    public function type(): string
    {
        return 'gauge';
    }

    public function calculate(Builder $query): MetricResult
    {
        return new Gauge($query->where('status', 'open')->count(), 500);
    }
}

final readonly class Gauge implements MetricResult
{
    public function __construct(private int $value, private int $max) {}

    public function jsonSerialize(): array
    {
        return ['value' => $this->value, 'max' => $this->max];
    }
}

// TicketResource
public function metrics(): array
{
    return [TicketBacklog::make()];
}
```

`POST /api/tickets/metrics/ticket-backlog` with `{}` answers `{"data": {"type": "gauge", "value": 42, "max": 500}}`.

- The resource now declares `metrics()`. A resource method named `metrics()` with another signature no longer loads: rename it.
- Every resource gets `POST {name}/metrics/{metric}`, named `{name}.metric`, also without metrics. It answers the keys of no metric: `403` to a user that `viewAny` refuses, `404` to the others. `except('metric')` removes the metric routes. `php artisan route:list` and `rest:check` count one more route for each resource.
- The details response has a new `metrics` key, after `actions`: `[]` for a resource without metrics. Each entry ends with `authorized`, see [Details](#details).
- `Lomkit\Rest\Http\Routing\Endpoint` has a `Metric` case, after `Operate`. A `match` on `Endpoint` without a default arm handles it.

Three built-in types compute the usual results in one query: `Value`, `Partition` and `Progress`. They read the fields that the resource declares.

```php
use Illuminate\Database\Eloquent\Builder;
use Lomkit\Rest\Metrics\Value;
use Lomkit\Rest\Metrics\ValueResult;

class TotalRevenue extends Value
{
    public function calculate(Builder $query): ValueResult
    {
        return $this->sum($query, 'price', 'placed_at');
    }

    public function ranges(): array
    {
        return [30 => '30 days', 90 => '90 days'];
    }
}
```

`POST /api/orders/metrics/total-revenue` with `{}` answers `{"data": {"type": "value", "value": 52.0, "previous": 37.25}}`: the total of the last 30 days and of the 30 days before. `{"range": 90}` selects the second range. A `Partition` gives one part per value of a column, and `->limit(5)` folds all but the 5 largest parts into `other`. With `dateColumn: 'placed_at'` and ranges, a `Partition` reads the last N days, as a `Value` does, and gives each part and `other` a `previous` value over the N days before, `null` for a key without rows in that period. A `Progress` gives a value and its target: `$this->sum($query, 'price', target: 100000)`. A `Trend` gives one value per day, week or month, `$this->sumByMonths($query, 'price', 'placed_at')`, and its range keys count periods; `splitBy` adds one series per value of a column, and `->limit(5)` folds all but the 5 largest splits into `other`. Without `limit()`, a partition keeps its `limits.sizes.groups` largest parts and a trend its largest splits, 100 by default: set `limit()` on a metric that needs more. Weeks start on Monday unless the metric declares `->weekStartsOn(Carbon::SUNDAY)`. A request can send `timezone` (`{"timezone": "Europe/Paris"}`) to count the periods of a trend in that zone; without it, the periods follow `config('app.timezone')`. A `Table` gives the top rows of a grouped aggregate, one column per count, sum, average, min, max, median or percentile: `$this->rows($query, 'customer', ['orders' => TableColumn::count(), 'revenue' => TableColumn::sum('price')], orderBy: 'revenue')`. `median()` and `percentile()` give the median or a percentile of a column, from 0 to 1, interpolated between the two nearest rows as PostgreSQL `percentile_cont()` and without the rows that have no value: `$this->percentile($query, 'price', 0.9, 'placed_at')` on a `Value` or a `Partition`, `medianByMonths()` and `percentileByMonths()` on a `Trend`, `TableColumn::median('price')` and `TableColumn::percentile('price', 0.9)` on a `Table`. On a `Partition`, `median()` and `percentile()` take `dateColumn` too: `$this->median($query, 'price', 'status', dateColumn: 'placed_at')` gives each part and `other` its median over the N days before in `previous`.

- A metric declares its ranges in `ranges()`, and the request picks one with `range`: the first one when it sends none. A key that the metric does not declare is a `422`, and so is `range` for a metric without ranges. The details entry of a metric lists them in `ranges`.
- The floats of a metric response keep their fraction: `52.0`, not `52`.
- `->cacheFor(600)` keeps the result of a metric between requests for 600 seconds; it also takes a `DateInterval` or an instant, `->cacheFor(now()->addMinutes(10))`. Each user gets their own result. `->cacheScope('global')` shares one result between the users whose `perimeterQuery()` compiles to the same SQL and bindings: the users of one team share it, and another team gets its own. The key holds the SQL of `perimeterQuery()` only: a perimeter that also depends on something else, such as a global scope of the model or one that it removes for some users, adds that to `authorizationCacheContext()`. With several tenants, add the tenant to it: with a database per tenant, `perimeterQuery()` compiles to the same SQL in every tenant, and the global scope of a single database is not part of the key, so without it the tenants share one global result, see "Cache" in [Authorization](#authorization). A metric class can declare `public ?int $cacheFor = 600;` and `public CacheScope $cacheScope = CacheScope::Global;` (`Lomkit\Rest\Metrics\CacheScope`) instead. The results go to the store of `authorizations.cache.store`, under the stamps of the decisions: `Rest::forgetAuthorizationsFor($user)` drops the results of a user, `Rest::forgetAuthorizations()` drops every result, and with `authorizations.cache.enabled` set to `false` no result is kept. See "Cache" in [Authorization](#authorization).
- A metric describes its result for the OpenAPI document with `schema()`, which returns a Scramble type (`Dedoc\Scramble\Support\Generator\Types\Type`) or `null`, the default. The built-in types return the schema of their result, built by `Lomkit\Rest\Metrics\ResultSchemas` (`value()`, `trend()`, `partition()`, `table()` and `progress()`). A metric of your own type documents only its `type` until it declares `schema()`, and a metric that extends a built-in type and changes its result declares it too, for example from `ResultSchemas::trend()`. Declare the return type `?Type`, as `Metric` does: another return type, such as `ObjectType`, stops the class from loading when Scramble is not installed. The package reads it only when Scramble builds the document:

  ```php
  use Dedoc\Scramble\Support\Generator\Types\IntegerType;
  use Dedoc\Scramble\Support\Generator\Types\ObjectType;
  use Dedoc\Scramble\Support\Generator\Types\Type;

  // TicketBacklog
  public function schema(): ?Type
  {
      $schema = new ObjectType;
      $schema->addProperty('value', new IntegerType);
      $schema->addProperty('max', new IntegerType);
      $schema->setRequired(['value', 'max']);

      return $schema;
  }
  ```

- `php artisan rest:metric` writes a metric of each built-in type, or of a type of your own: see [Generators](#generators).

### Native types

The members that applications redeclare or override declare native PHP types. PHP checks a subclass when it loads it: a redeclared property must keep the parent's type, and an overriding method must declare a compatible return type. A class that does not match stops with a fatal error.

Resources and controllers:

- `$model` and `$resource` are declared `public static string`. Redeclare them with the type:

  ```php
  class PostResource extends Resource
  {
      public static string $model = Post::class;
  }

  class PostsController extends Controller
  {
      public static string $resource = PostResource::class;
  }
  ```

- A resource without `$model` throws `Lomkit\Rest\Exceptions\InvalidResourceException`, and a controller without `$resource` throws `Lomkit\Rest\Exceptions\InvalidControllerException`. Both messages name your class. Read the values with `Resource::modelClass()` and `Controller::resourceClass()`, which throw these exceptions, instead of `static::$model` and `static::$resource`.
- `Rest::resource()` loads the controller class and checks its resource when the routes register. A controller that PHP cannot load, such as one that still declares an untyped `$resource`, now stops the route files and every Artisan command, not only its own endpoints. Routes served from the route cache skip this check: their controller throws on its first request instead.
- `rest:resource` and `rest:controller` generate the typed properties.

Query hooks:

- `searchQuery()` is renamed `perimeterQuery()`: it sets the rows that exist for the client on every endpoint, see "Rows that a write reaches" in [Writes](#writes). Rename each override and its `parent::` call. An override that keeps the old name is no longer called.
- `mutateQuery()`, `destroyQuery()`, `restoreQuery()` and `forceDeleteQuery()` are removed. Move the conditions of each override to a policy or to `perimeterQuery()`, as "Rows that a write reaches" in [Writes](#writes) describes, then delete it.
- PHP refuses to load a class that marks an override of a renamed or removed hook with `#[\Override]`, and names the method. Find the other overrides by name, including the five hooks that `rest:base-resource` wrote in `app/Rest/Resources/Resource.php` under 2.x: `rest:base-resource` no longer generates them, and a hook that only returns `$query` can be deleted.
- `perimeterQuery()` returns `Illuminate\Contracts\Database\Eloquent\Builder`. Add the return type to the override. The parameter keeps the contract type, and the return type may be the Eloquent `Builder` instead of the contract:

  ```php
  use Illuminate\Contracts\Database\Eloquent\Builder;

  public function perimeterQuery(Builder $query): Builder
  {
      return $query->where('team_id', $this->request()->user()->team_id);
  }
  ```

- An override must return the builder: one that changes `$query` and returns nothing now throws a `TypeError`. The package ignores the returned builder, so apply the constraints to `$query` itself, as before.
- `Lomkit\Rest\Relations\Relation::applySearchQuery()` is renamed `applyPerimeter()` and returns `void`. A custom relation that overrides it renames the override.

Responses:

- `$response` is declared `public static string`, and `newResponse()` returns `Lomkit\Rest\Http\Response`. The class it names must extend `Lomkit\Rest\Http\Response`, otherwise the endpoints throw a `TypeError`.

Validation rules:

- `rules()`, `createRules()` and `updateRules()` return `array`.

Actions, instructions and relations:

- `Action`, `Instruction` and `BatchableAction` declare native types:
  - a redeclared property keeps its type: `public ?string $name`, `public ActionTarget $target`, `public int $chunkCount`;
  - an override declares its return type: `handle(): void`, `withBatch(): void`, `name(): string`, `uriKey(): string`, `target(): static`, `destructive(): static`, `confirm(): static`, `respond(): ?ActionResponse`, `handleRequest(): OperateResponse`.
- `Lomkit\Rest\Actions\DispatchAction` is final and readonly. `dispatch()` takes no argument. `handleClassic()`, `handleTargeted()`, `handleStandalone()`, `dispatchInChunks()` and `modelsQuery()` are removed: the rows of each target come from a class of `Lomkit\Rest\Actions\Rows`, and `EngineTargets::dispatch()` is renamed `each()`. To change how an action runs, override `handleRequest()` on the action.
- An action's `handle()` returns `void`. Before, a synchronous action that returned `false` stopped the remaining chunks; the chunks now always run.
- `make()` returns `static`. An action or instruction that redefines it must declare `: static`. On relations, `make()` takes the arguments of the constructor: `make(string $relation, string $type)`, and `make(string $relation, string|array $types)` on `MorphTo`. A relation that redefines it declares them. `make()` no longer passes every argument to the constructor: a relation whose constructor takes more arguments redefines `make()` to pass them, and gives them a default value, or PHPStan reports a constructor that differs from `__construct(string $relation, string $type)`.
- Relations declare native types: `__construct(string $relation, string $type)`, `name(): string`, `hasMultipleEntries(): bool`, `resource(): Resource` and `rules(Resource $resource, string $prefix): array`, where `Resource` is `Lomkit\Rest\Http\Resource`. A relation that overrides one of them declares the same types.
- On relations, `requiredOnCreation()`, `prohibitedOnCreation()`, `requiredOnUpdate()` and `prohibitedOnUpdate()` return `static`. A relation that overrides one of them must declare `: static`. Their callbacks receive the request and the related resource, `null` on a `MorphTo` with several targets: `fn (RestRequest $request, ?Resource $resource): bool`. The request is the request of the resource that declares the relation.
- The public `relationRequiredOnCreationCallback`, `relationProhibitedOnCreationCallback`, `relationRequiredOnUpdateCallback` and `relationProhibitedOnUpdateCallback` properties of relations are removed: the constraints are now private. Set them with `requiredOnCreation()`, `prohibitedOnCreation()`, `requiredOnUpdate()` and `prohibitedOnUpdate()`, and read them with `isRequiredOnCreation()`, `isProhibitedOnCreation()`, `isRequiredOnUpdate()` and `isProhibitedOnUpdate()`, which take no argument.
- `resource(Resource $resource)` returns `static` on actions, instructions and requests.

Other resource methods:

- `newModel(): Model`.
- `instructionExists()` is removed. `$resource->definition()->instruction($key) !== null` gives the same answer.
- `Lomkit\Rest\Validation\KeysGrammar::of()` and `idOf()`, and `Lomkit\Rest\Text\TextTarget::of()`, no longer take the request.
- `performDelete()`, `performRestore()` and `performForceDelete()` return `void`.
- `paginate(Builder $query, int $perPage, int $page)` receives the query of the search, the page size and the page number, and returns `Illuminate\Contracts\Pagination\LengthAwarePaginator`. Read the size and the page from these parameters, not from the request: the package passes `search.limit`, or `$defaultLimit` when it is not sent, and `search.page`, or 1. The default `paginate()` runs the page query first and the count query only when the page is full, or empty after the first page: otherwise `total` is the number of rows before the page plus the rows of the page, and no count query runs. Before, the count ran first, on every search. An override that calls `$query->paginate()` keeps Laravel's count, which runs first; `(new Lomkit\Rest\Query\PageQuery($query, $this->definition()->limits()->maxTotal))->paginate($perPage, $page)` gives the default behaviour.

Controller endpoints:

- `details()` returns `array`, `mutate()` returns `Lomkit\Rest\Http\MutateResponse`, `operate()` returns `Lomkit\Rest\Http\OperateResponse`, and `search()`, `destroy()`, `restore()` and `forceDestroy()` return `Lomkit\Rest\Http\Response`.

Requests:

- `authorize()` returns `bool|Illuminate\Auth\Access\Response`, so it can still return `Response::deny()`.
- `rules()` returns `array`.
- `Lomkit\Rest\Http\Requests\ActionsRequest` is removed. Nothing used it: the operate hooks receive an `OperateRequest`.

Service provider and facade:

- `RestServiceProvider::register()` and `boot()` return `void`, and the `Rest` facade's `getFacadeAccessor()` returns `string`.

### Search

Text search (`search.text`). A resource now declares its text search with `text()`, see [Text search](#text-search) and [Search engines](#search-engines):

- A request runs a text search when `search.text.value` is filled. A blank, `null` or missing value runs the normal search and returns the normal list, and the rest of the payload is validated as a normal search. Before, a blank or `null` value returned an empty page.
- `search.text.value` accepts at most 255 characters.
- `search.text.trashed` is removed and gives a 422. Send `search.trashed` instead, see [Text search](#text-search).
- `viewAny` is checked before any search runs, including a text search without hits and a page past the last one.
- Includes and aggregates are validated as in a search without text, also next to a text search, because they run in SQL: their filters, sorts, selects and scopes use the fields and operators of the related resource. An include or an aggregate whose `relation` is missing or not declared gives a 422.
- The actions of a resource that does not declare `text()` refuse `search.text` with a 422 under `search.text`: "The search.text field is prohibited.", as on the search endpoint. The actions of a resource that declares it act on the matching rows, see [Text search](#text-search).

Validation:

- `search.page` must be an integer of at least 1, with or without text. Before, a page below 1 was accepted.
- `search.page` must be at most `intdiv(PHP_INT_MAX, L) + 1`, L being the largest value of the `limits()` of the resource, so that the offset of the page stays an integer (184467440737095517 with the default `limits()`). A larger page gives a 422 on SQL and on search engines: "The search.page field must not be greater than 184467440737095517." Before, it could answer 500.
- `search.aggregates.*.type` is required, and `search.aggregates.*.alias` must be a string when it is sent. A `null` alias gives a 422, "The search.aggregates.0.alias field must be a string.": leave the key out to keep the default name.
- An include or an aggregate whose `relation` is a dotted path with an unknown first relation (`suppliers.country`) gives a 422 under its `relation` key.
- A filter whose `field` is not a string gives a 422 under its `field` key, in `search.filters`, in nested filters and in the filters of includes and aggregates.
- On an action, `search` must be an object (a JSON array of keys and values) when it is sent. It no longer accepts `page`: "The search.page field is prohibited." Before, `page` was validated and then ignored, and with `limit` the action acted on the first rows of the search.
- A name repeated in the `fields` of an action or an instruction gives a 422 under each repeated entry: `fields.{index}.name` for an action, `search.instructions.{index}.fields.{position}.name` for an instruction. Before, the last value won.
- Each entry of `search.instructions` needs its own key: its new `alias`, or else its `name`. The same instruction sent twice without an alias gives a 422 under each `search.instructions.{index}.alias`, "The search.instructions.0.alias field is required, because the key highlight-posts is already used.", at every level of a search, in the search of an action and of a metric. Before, both entries ran. Give one of them an `alias`: an identifier (`^[A-Za-z_][A-Za-z0-9_]*$`) of at most 255 characters, such as `{"name": "highlight-posts", "alias": "busy"}`.
- Each entry of `resources` on `destroy`, `restore` and `forceDestroy` must be a key typed like the resource's `ID` field: an integer for integer keys, and a string, a UUID or a ULID for the other key types (a resource without an `ID` field uses the model's key type). A list, an object or `null` gives a 422 under `resources.{index}`. The other checks of `resources` are listed under "Resource keys" in [Validation engine](#validation-engine).
- In `mutate`, an `attributes`, `relations` or `pivot` value that is not an object gives one 422 message under its key.
- The checks of field, scope, instruction and action field names use a new rule, `Lomkit\Rest\Rules\OneOf`, instead of `Rule::in()`. The message is still `validation.in` ("The selected :attribute is invalid."), but a custom message written for the `in` rule of these attributes no longer applies. A sort field is checked by `Lomkit\Rest\Validation\Search\SortPaths`, which accepts the names of a `OneOf` and checks a `<relation>.<field>` path against its own relation: `SearchRequest::rules()` holds it under `search.sorts.<i>.field`. Both implement `Lomkit\Rest\Rules\AllowedValues`, which `SearchGrammar::sortFields()` returns.

Limits:

- Each include returns at most a set number of rows for each parent row: its `limit`, or else the `$includeLimit` of the related resource, 10 by default. Before, an include without `limit` returned every related row. The rows kept are the first ones in the order of the include: its `sorts`, or else the `defaultOrderBy()` of its resource. This applies to every include other than `BelongsTo` and `MorphTo` (below), `HasOne` and the `*OfMany` relations included, at every level, aliased or not, in a search, in the search of an action, next to a text search on an engine, and in the `response` block of a mutation. An include that needs more rows sends a `limit` that the `limits()` of its resource holds, or the resource sets a higher `$includeLimit`, for example on the base resource class of the application:

  ```php
  public int $includeLimit = 25;
  ```

- A row whose level includes a to-many relation (`HasMany`, `MorphMany`, `BelongsToMany`, `MorphToMany`, `MorphedByMany` or `HasManyThrough`) ends with `@more`, the keys of those includes that have more rows than they returned, `[]` when none: `{"id": 1, "name": "Billing", "tickets": [...], "@more": ["tickets"]}`. Read it to tell a client that a list is not complete. Each such include reads one more row for each parent and drops it before `searched()`, the gates and `map()`. `search.more_key` in `config/rest.php` renames the key: a resource that declares a field named like it throws `Lomkit\Rest\Exceptions\InvalidResourceException`, and an include or aggregate alias named like it gives a 422.
- The relation that a dotted include goes through, such as `posts` in `posts.comments`, is limited the same way: each parent row keeps the first `$includeLimit` rows of the relation in the `defaultOrderBy()` of its resource, and the rows below come from those. Before, it loaded every row, in no set order. List `posts` as an include of its own, with its `limit` and `sorts`, to choose its rows.
- `$defaultLimit` and `$includeLimit` must be values that `limits()` returns. When one is not, the first read of the limits of the resource in a request (a search, an action, the details) throws `Lomkit\Rest\Exceptions\InvalidResourceException`: `The resource [App\Rest\Resources\PostResource] sets $defaultLimit to 32, which is not one of its limits() [10, 25, 50]. Return 32 from limits(), or set $defaultLimit to one of them.` Before, a `$defaultLimit` outside `limits()` sized the page. The default `limits()`, `[10, 25, 50]`, holds both defaults; a resource that returns other values from `limits()` returns 10 there or sets its `$includeLimit`.
- A `BelongsTo` or `MorphTo` include loads the one related row of each parent row, with no limit and no order. `limit` and `sorts` there give a 422 under each key: `The search.includes.0.limit field is prohibited: this relation loads at most one record per parent.` Before, the `limit` of a `BelongsTo` include applied to the query of all the parent rows, so some rows returned `null` instead of their related row, and its `sorts` changed nothing in the response. `BelongsTo` and `MorphTo` implement `Lomkit\Rest\Contracts\OwnerRelation`, and a relation class that extends them keeps it. In a `MorphTo` type block, `limit` and `sorts` give the same 422.
- Aggregates count every related row, the rows of an action keep the `limit` of its search, without a default, and the records of a mutation hold one row per entry.
- A resource over a large table can cap the count of its searches with `public ?int $maxTotal = 10000;`: the count reads at most 10,001 rows, without the order of the search. When more rows match, a page answers `"total": 10000` and `"total_capped": true` after `total`, and `last_page` follows that total (200 with `per_page` 50); otherwise it answers the exact `total` and `"total_capped": false`. A page past the capped total still answers its rows, and its `total` is at least the rows before it plus its own. `null`, the default, counts every row and leaves `total_capped` out. `$maxTotal` must be at least the largest value of `limits()`, or the first read of the limits throws `InvalidResourceException`: `The resource [App\Rest\Resources\LogResource] sets $maxTotal to 20, which is below its largest limit 50. Set $maxTotal to 50 or more, or to null to count every row.` A text search on a search engine keeps the total of the engine.

Order:

- Every SQL search now ends its order with the model key, in descending order, unless the order already holds the key: `"sorts": [{"field": "status"}]` runs `order by tickets.status asc, tickets.id desc`. This applies to `sorts`, `defaultOrderBy()`, the relevance order, every include level and the rows of a sorted action, so rows with equal sort values come in one fixed order and no longer appear on two pages or on none. To order ties by another column, add that column to `sorts` or to `defaultOrderBy()`.

Meta:

- The new `searchMeta(SearchContext $search, LengthAwarePaginator $page): array` method of the resource adds keys to the `meta` of a search page, after the `create` gate. It runs after `searched()`, with the same page, on the database and on a search engine, and reads the columns of the rows under the same check: a column that the search did not load throws `Lomkit\Rest\Exceptions\MissingColumnException`. It does not run for the rows of an action, a mutation or a deletion.
- The new `searchMeta(InstructionFields $fields): array` method of an instruction adds an object under `meta.instructions`, keyed by the `alias` of its entry or else its name, for each instruction at the root of the search. An instruction that returns `[]` adds nothing, and so do the instructions of an include. For example, `{"meta": {"read_at": "2026-12-01T10:00:00+00:00", "instructions": {"last-twelve-months": {"notice": "Results limited to the last 12 months."}}}}`.
- A `searchMeta()` of the resource that returns the gates key (`gates.key` in `config/rest.php`) or `instructions` throws `Lomkit\Rest\Exceptions\InvalidResourceException`, which names the key and the resource.
- A resource or an instruction that already defines a method named `searchMeta()` must give it this signature.


Query builder and requests:

- `Lomkit\Rest\Query\Builder`, the `Lomkit\Rest\Contracts\QueryBuilder` contract, the `QueryBuilder` binding and the `Lomkit\Rest\Query\Traits\PerformSearch` trait are removed. The package builds each search from the query of the model and applies the `Lomkit\Rest\Search\Plan\QueryPlan` that it builds from `$request->payload()`; it no longer resolves a query builder from the container. Move the logic of a custom binding, or of a class that extends `Builder`, to the resource or the model: limit the rows of a resource in `perimeterQuery()`, limit the rows of a model with a global scope of the model, which also applies to the rows of a search engine page, or refuse a search in `searching()`, see [Events](#events). `scopes()`, `instructions()`, `defaultOrderBy()` and `paginate()` change a search too.
- `disableSecurity()` is removed with `Builder`. `perimeterQuery()` applies to every SQL search; the rows of a search engine page come from the index, see [Search engines](#search-engines).
- `RestRequest::isScoutMode()` is removed. `$request->context()->text($resource)` returns the text search of the resource for the request, a `Lomkit\Rest\Text\ResolvedText`: its `usesEngine()` is true when the request runs its text on a search engine, see [Search engines](#search-engines), and its `query` holds the text of the search, or `null` when the request has no text or a text without terms (no letter or digit). Since 3.6, `matchesNothing()` is true for a text without terms: the search then matches no row, and `query` and `clause()` are `null`, so code that applies `clause()` to a query of its own must check `matchesNothing()` first, or it reads the whole table.
- The search parser validates `text` and `trashed` at the root of the search, and an include refuses them: "The search.includes.0.text field is prohibited."
- `$resource->definition()->relation()` returns `null` for a dotted path whose first relation is not declared. Before, it failed with an error.
- `Lomkit\Rest\Search\Plan\RowSource` and `KeySet` gain `perimeter(Resource $resource): array`, the clauses that limit the first level of a plan: `SqlRows` and the keys of the `response` block of a mutation return the `perimeterQuery()` of the resource, the keys of a search engine page return none. A class that implements one of them adds the method.
- The clauses of `Lomkit\Rest\Query\Clauses` are built from the nodes of `payload()`: `FilterGroupClause::of()`, `RelationGroupClause::of()`, `SortClause::of()`, `RelationSortClause::of()`, `AggregateSortClause::of()`, `TrashedClause::of()`, `ScopeClause::of()`, `InstructionClause::of()` and `AggregateClause::of()`. `fromPayload()`, `fromSort()`, `fromAggregate()`, `RelevanceClause::requestedBy()` and `RelevanceClause::fromSort()` are removed.
- An edit of the `search` input after validation, in an event such as `searching()` or `operating()`, does not change the search, on the database or on a search engine: neither its rows, its page and its page size, nor the rows that an action runs on, nor the fields, gates, aggregates and includes of the response. Read the search with `$request->payload()`.
- `SearchRequest::searchContext()` returns a `Lomkit\Rest\Search\SearchContext`, built once from `payload()`, for checks that read several parts of a search. Its `filters` list each filter as a `Lomkit\Rest\Search\FlatFilter` with its `path`, `operator`, `value` and `exists`: the filters of nested groups come with the others, a filter of a relation group takes the relation as a prefix (`posts.status`), and `exists` is `false` under a relation group whose `exists` is `false`. `filtersOn($path)` and `sortsOn($field)` tell whether the search filters or sorts on a name, a relation path such as `author.last_name` or the key of an aggregate included, `scopes()` and `includes()` list the names of its scopes and includes, and `text` and `trashed` hold those parts of the search. Like `payload()`, it throws a `LogicException` before the request passed validation. The resource's `searching()` event receives it, see [Events](#events): throw a `ValidationException` there to refuse a search; the response is a 422, and the search does not run.

  ```php
  use Illuminate\Validation\ValidationException;
  use Lomkit\Rest\Search\SearchContext;

  public function searching(SearchContext $search): void
  {
      if ($search->filtersOn('starts_at') && ! $search->filtersOn('ends_at')) {
          throw ValidationException::withMessages(['search.filters' => 'A starts_at filter needs an ends_at filter.']);
      }
  }
  ```

- A `SearchRequest` subclass whose `failedValidation()` does not throw gets the `LogicException` of `payload()` when the search runs: "The search was read before the request passed validation."
- An include that a dotted include goes through, such as `posts` next to `posts.author`, keeps its filters, sorts, scopes, instructions, limit, includes, aggregates and the `perimeterQuery()` of its resource whatever their order in `includes`. Before, it lost them when it was listed first.
- Each relation of a dotted include applies the `perimeterQuery()` of its resource, also when it is not listed as an include of its own: `posts` in `posts.author` loads only the posts that the `perimeterQuery()` of their resource returns, and `author` in `author.tags` renders `null` for an author that the `perimeterQuery()` of its resource leaves out. The rows below a left-out row are not rendered, and the limit of the relation counts the rows that `perimeterQuery()` keeps. Before, these levels ignored `perimeterQuery()` and rendered every row.
- When `includes` lists one relation twice without an alias, directly or through dotted paths, the response renders the last entry: its `selects`, `gates`, `aggregates` and `includes`, as its rows already did. Before, the response rendered the first entry over the rows of the last.
- `OperationNode::search()` returns the search of the action, empty when it is not sent. `Lomkit\Rest\Query\EngineSearch` takes the search as a third constructor argument and reads it: `query()` takes no argument, `paginate()` takes none and returns a `Lomkit\Rest\Search\Plan\PlannedPage`, which holds the `plan` of the page and the paginator of its `rows`, and `rows(array $keys)` loads the rows of these keys.

### Searching outside HTTP

`Rest::search()` runs the search of a resource from PHP, for a given user, as the search endpoint runs it. Use it to replay a search payload that a client built, outside its request: a saved search that a scheduled job sends each morning, or a console command that reruns it. To read rows that your own code chooses, keep using Eloquent.

```php
use Lomkit\Rest\Facades\Rest;

$search = Rest::search(TicketResource::class)
    ->as($user)
    ->payload($savedSearch);

$page = $search->page();
$body = $search->render(page: 2);
```

- `payload()` takes the value of the `search` key of the endpoint body. It is validated with the rules and limits of the endpoint: a failure throws `Illuminate\Validation\ValidationException` with the keys and messages of the endpoint, such as `search.filters.0.field`. Without `payload()`, the search runs as an endpoint body without `search`.
- `as()` is required: a search without it throws `Lomkit\Rest\Exceptions\SearchRunException`. `as(null)` searches as a guest, also when a user is logged in. `as($user, 'api')` names the guard of the user; the default guard applies otherwise.
- The given user is the one that `$this->request()->user()` returns in `perimeterQuery()`, the declarations of the resources and their hooks, at every include level. The policies and the decision cache use that user and guard. The logged-in user and the default guard of the application do not change.
- `viewAny` is checked before the search, as on the endpoint: a denial throws `Lomkit\Rest\Exceptions\AuthorizationDenied`.
- `page()` returns the `Illuminate\Contracts\Pagination\LengthAwarePaginator` of the models of the page, with their includes cut to their limits. `render()` returns the body of the endpoint as an array: `json_encode()` turns it into the content of the endpoint response. The objects that stay `{}` when empty, such as `meta`, `pivot` and `gates`, are `stdClass` instances in that array.
- `page(page: 2)` and `render(page: 2)` read that page instead of the `page` of the payload. It is validated as `search.page`.
- `page()` and `render()` run `searching()` before the query and `searched()` after it, as on the endpoint.

`lazy()` reads every row of the search, for an export of what a user sees or a job that goes through the rows of a saved search:

```php
use Lomkit\Rest\Facades\Rest;

$rows = Rest::search(TicketResource::class)
    ->as($request->user())
    ->payload($request->input('search', []))
    ->lazy();

return response()->streamDownload(function () use ($rows): void {
    $file = fopen('php://output', 'w');

    foreach ($rows as $row) {
        fputcsv($file, [$row['id'], $row['title'], $row['status']]);
    }

    fclose($file);
}, 'tickets.csv');
```

- `lazy(chunk: 500, max: null)` returns an `Illuminate\Support\LazyCollection` of rendered rows. Each row is the row that the endpoint returns in `data`: its fields, its includes cut to their limits with `@more`, and the `gates` that the payload asks for. In order, `lazy()` returns the rows of every page of the endpoint, each row once.
- When `lazy()` is called, it validates the payload, checks `viewAny`, runs `searching()` and reads the keys of the rows in the order of the search. A validation error or a denial throws there, before a streamed response starts.
- The rows load and render by chunks of `chunk` keys while you iterate, with their includes and aggregates. The query of the keys selects the model key only, so only the keys of all rows stay in memory. A row deleted after its key was read is skipped. Each iteration loads the rows again.
- `max` reads the first `max` rows only. `lazy()` ignores the `limit` and the `page` of the payload. `searched()` does not run, and an override of `paginate()` in the resource does not apply to `lazy()`.
- Since 3.6, a search that runs on a search engine, a text search on a `ScoutEngine` resource or `"source": "engine"` on a resource that serves its lists, reads its keys from the engine when `lazy()` is called, then loads its rows by chunks in the order of the engine, without `perimeterQuery()`, as the pages of the endpoint. The engine perimeter applies when the keys are read: a row that leaves it during a long stream is still streamed. When the engine cannot return every result and `max` does not fit within its window, or when the results change while the keys are read, `lazy()` throws `Lomkit\Rest\Exceptions\SearchRunException` there (see [3.6 additions](#36-additions)).
- A `chunk` below 1 or a negative `max` throws `SearchRunException`.

### Text search

A resource declares its text search with `text()`. With the `Contains` and `FullText` strategies, `searchable()` marks the fields to search, and the text becomes one more condition of the SQL search: filters, scopes, instructions, includes, aggregates, sorts, pagination, `perimeterQuery()` and actions work with it as they do without it. `ScoutEngine` runs the text on a search engine instead, see [Search engines](#search-engines).

```php
use Lomkit\Rest\Fields\ID;
use Lomkit\Rest\Fields\Integer;
use Lomkit\Rest\Fields\Text;
use Lomkit\Rest\Text\Contains;
use Lomkit\Rest\Text\FullText;
use Lomkit\Rest\Text\TextSearch;

public function fields(): array
{
    return [
        ID::make('id'),
        Text::make('name')->searchable(),
        Text::make('description')->searchable(),
        Integer::make('price'),
    ];
}

public function text(): ?TextSearch
{
    return FullText::make()
        ->index('name', 'description')
        ->otherwise(Contains::make());
}
```

Declaration:

- `Resource::text(): ?TextSearch` returns `null` by default. A resource without text search refuses `search.text` with a 422, "The search.text field is prohibited.". A model that uses `Laravel\Scout\Searchable` no longer gives its resource a text search: declare `text()` on the resource. If one of your resources already has a method named `text()`, rename it.
- `searchable()` marks a field that the `Contains` and `FullText` strategies read. Only `Text` fields, and app types that extend `Text`, can be searchable: `searchable()` throws `Lomkit\Rest\Exceptions\InvalidFieldException` on another type, and on a `virtual()` or `writeOnly()` field, whatever the order of the calls. `Lomkit\Rest\Fields\FieldSet::searchable()` returns the searchable fields.
- A resource whose `text()` returns `Contains` or `FullText` but that has no searchable field throws `Lomkit\Rest\Exceptions\InvalidTextSearchException` when it is searched.
- A text search implements `Lomkit\Rest\Text\TextSearch`, which only declares `capabilities()`. The strategies that add a condition to the SQL query implement `Lomkit\Rest\Text\QueryTextSearch`, and the strategies that run on a search engine implement `Lomkit\Rest\Text\EngineTextSearch`. A strategy that implements neither throws `InvalidTextSearchException` when the resource is searched, and so does an `EngineTextSearch` whose `capabilities()` return no engine grammar in `TextCapabilities::$engine`: the request is validated against that grammar.
- The strategies are in the `Lomkit\Rest\Text` namespace:
  - `Contains::make()` runs on every database. Each word of the text must appear in one of the searchable fields, as a part of its value. The words match in any order, and the words after the tenth are ignored. It runs `ILIKE` on PostgreSQL and `LIKE` on the other databases, and the `%`, `_` and `\` characters of the text match as they are typed. It supports the `words` and `phrase` modes, and does not order by relevance.
  - `FullText::make()` runs the full-text search of MySQL, MariaDB and PostgreSQL. It supports the four modes and orders by relevance.
    - `index('name', 'description')` declares a group of columns. Call it once per FULLTEXT index: a row matches when one of the groups matches. Without `index()`, the searchable fields form one group. A column that is not a searchable field throws `InvalidTextSearchException` when the resource is searched.
    - `language('english')` names the PostgreSQL text search configuration, `english` by default: letters, digits and `_` only. MySQL and MariaDB ignore it.
    - `otherwise(Contains::make())` runs another strategy on the other databases, such as SQLite and SQL Server. Without it, searching the resource on these databases throws `InvalidTextSearchException`, which names the resource and the database driver.
    - On MySQL and MariaDB, each group needs a FULLTEXT index on exactly its columns. A group without one throws `InvalidTextSearchException`, which names the table and the groups. Create one index per group in a migration: `$table->fullText(['name', 'description'])`. On PostgreSQL, the search runs without index, and the same call, with `->language(...)` when the configuration is not `english`, creates the index that the search uses.
    - `otherwise()` takes a strategy that adds a condition to the SQL query: a `ScoutEngine` there is a `TypeError`.
  - `ScoutEngine::make()` runs the text, the filters, the sorts and the pagination on the search engine of a Scout model, then loads the page in SQL, see [Search engines](#search-engines).

Request:

- `search.text` is an object: `{"value": "desk lamp", "mode": "phrase"}`. `value` is a string of at most 255 characters. A blank, `null` or missing value runs the search without text and returns the normal list, in SQL unless the request asks for the engine on a resource that serves its lists (`"source": "engine"` with `ScoutEngine::servesLists()`, see [3.6 additions](#36-additions)). Up to 3.5, a value without a letter or a digit, such as `*` or `%`, did the same; from 3.6, it is validated as a search without text and matches no row (see [3.6 additions](#36-additions)). A text made only of words that FullText ignores, such as stopwords, returns no row: see the database differences below.
- `mode`, `words` by default, is a case of `Lomkit\Rest\Text\TextMode`. A mode that the strategy does not support gives a 422 under `search.text.mode`.
  - `words`: the words of the text, in any order. With Contains and on PostgreSQL, a row must hold every word. On MySQL and MariaDB, a row matches when it holds one of the words, and without `sorts` the rows that hold more of them come first.
  - `phrase`: the words of the text, next to each other and in this order.
  - `prefix`: each word starts a word of the row, for a search box that shows results while the user types: `lam` finds `lamp`.
  - `websearch`: words, `"quoted phrases"`, `-excluded` words, and `or` between two alternatives.
- FullText keeps the letters and digits of the text. The other characters, such as `+`, `*`, `:`, `&`, `|` and `!`, separate words and have no meaning, except the quotes, `-` and `or` of the `websearch` mode. On MySQL and MariaDB, an `_` between two letters or digits stays in the word, as in their FULLTEXT index: `snake_case` is one word there, and two words on PostgreSQL.
- With `Contains` and `FullText`, the full search grammar works with text: filters with `or`, `nested`, relation paths and every operator, scopes, instructions, includes, aggregates, sorts, `page` and `limit`. `total` counts the matching rows. The text narrows the searched resource only: it does not narrow includes, aggregates or relation filters, and `text` in an include gives a 422. `viewAny` is checked before the search runs, and `perimeterQuery()` applies as in any search.
- With a strategy that orders by relevance, a search with text and without `sorts` returns the most relevant rows first, then follows `defaultOrderBy()`. The sort field `@relevance` places the relevance among the other sorts, `desc` when `direction` is omitted: `"sorts": [{"field": "featured", "direction": "desc"}, {"field": "@relevance"}]`. `@relevance` gives a 422 under `search.sorts.<i>.field` without text, in includes, and with a strategy that does not order by relevance, such as Contains or the `otherwise()` strategy of FullText.
- `search.trashed` replaces `search.text.trashed`, with or without text: `with` adds the soft-deleted rows, and `only` returns them alone. It gives a 422 on a model without `SoftDeletes` and in includes. `search.text.trashed` gives a 422.
- An action of a resource that declares `text()` accepts `search.text` and acts on the matching rows only. A blank text acts on every row that the rest of the search resolves. `search.trashed` applies to actions too.

Database differences:

- Contains: `ILIKE` ignores case on PostgreSQL. On MySQL and MariaDB, `LIKE` follows the collation of the column: the default `_ci` collations ignore case. On SQLite, `LIKE` ignores the case of ASCII letters only.
- FullText on MySQL and MariaDB:
  - Words are not stemmed: `lamps` does not find `lamp`.
  - Words shorter than `innodb_ft_min_token_size` (3 by default) and the InnoDB stopwords, such as `the` or `with`, are not indexed. The `words` mode ignores them and the `phrase` mode skips them, but a text made of such words only returns no row.
  - In the `prefix` mode, each word of the text must start an indexed word of the row. Short beginnings work: `l` and `la` find `lamp`. A stopword or a short word of the text only finds the longer indexed words that start with it: `the lam` finds `Theme lamp` but not `The lamp`, whose `the` is not indexed.
  - In the `websearch` mode each word is required, so a stopword or a short word finds no row and the search returns nothing. To search such words, lower `innodb_ft_min_token_size` or change the stopword list, then rebuild the indexes.
  - A `websearch` text made of excluded words only returns no row.
  - InnoDB only finds committed rows: in tests that run each test in a transaction, such as tests that use `RefreshDatabase`, a FullText search finds no row that the test wrote.
- FullText on PostgreSQL:
  - `language()` sets how words are read. With `english`, words are stemmed (`lamps` finds `lamp`) and English stopwords are ignored. A text made of stopwords only returns no row. With `simple`, words are only lowercased. Give the index the same configuration, `$table->fullText([...])->language('simple')`, otherwise PostgreSQL does not use it.
  - A row whose value is `null` in one column of a group does not match through that group. Declare the columns of a group `NOT NULL`, or give a nullable column its own `index()` group.
  - A `websearch` text made of excluded words only returns the rows without these words.

Query builder:

- `Builder::applySorts()` is removed. `@relevance` is a `RelevanceSort` in `payload()`.

Scramble:

- The search body documents `text` only on the resources with a text search: `value`, a string or `null` of at most the `max_length` of the strategy, and the `mode`s of the strategy. The `fields` key of `text`, which the package never read, is removed.
- `trashed` is documented on the resources whose model uses `SoftDeletes`, and the sort `field` lists `@relevance` when the strategy orders by relevance.

### Search engines

`Lomkit\Rest\Text\ScoutEngine` runs the text search of a resource on the search engine of its Laravel Scout model. The engine matches the text, applies the filters and the sorts, pages the results and counts them, then the package loads the rows of the page in one SQL query. It replaces the Scout text search that 2.x ran on every resource whose model used `Laravel\Scout\Searchable`.

```php
use Lomkit\Rest\Fields\Integer;
use Lomkit\Rest\Fields\Number;
use Lomkit\Rest\Text\Engine\EngineQuery;
use Lomkit\Rest\Text\ScoutEngine;
use Lomkit\Rest\Text\TextSearch;

public function text(): ?TextSearch
{
    return ScoutEngine::make()
        ->filterable([Integer::make('category_id'), Number::make('price'), 'status'])
        ->sortable(['price'])
        ->perimeter(
            fn (EngineQuery $query) => $query->where('team_id', '=', $this->request()->user()->team_id),
            [Integer::make('team_id')],
        );
}
```

Declaration:

- The model uses `Laravel\Scout\Searchable`, and its engine, the result of `searchableUsing()`, is a Scout engine or a class that extends one: `collection`, `database`, `meilisearch`, `typesense`, `algolia`, `turbopuffer` or `null`. Another engine is refused, because the package cannot know which filters and sorts it runs.
- `filterable()` lists the index attributes that clients may filter on: fields, such as `Integer::make('category_id')`, or the names of fields of the resource, such as `'status'`, which take the type and the operators of that field. A name that points to a field declared `selectable(false)` needs that field to be declared `filterable()`; the attributes of `perimeter()` take such a field as it is. An attribute is an `ID`, `Integer`, `Number`, `Boolean`, `Text` or `Enum` field without `filterUsing()` or `sortUsing()`. `Date`, `DateTime`, `Json` and the app types that extend a field type are refused: index a date as a timestamp and declare it as an `Integer`. A name starts with a letter or `_` and holds only letters, digits and `_`, and `__soft_deleted` is reserved. An `Enum` field declared here reads its enum class from the casts of the model. Declare an attribute that holds the cases of an enum as an `Enum` rather than a `Text`, so that a value outside the enum answers 422, as an `Enum` field does in a SQL search.
- `sortable()` names the `filterable()` attributes that clients may sort on.
- The index perimeter is required: declare `perimeter()` or `withoutPerimeter()`, and not both. The closure of `perimeter()` receives the `EngineQuery` of each search, and reads the request with `$this->request()`. Its conditions narrow every search of the resource, its total and its pages included, and clients cannot widen them. Its second argument lists server-only attributes, which the perimeter, the `RestrictsEngineQueries` restrictions and the engine instructions may compare and clients cannot filter or sort on. This argument is deprecated since 3.6 and will be removed in 4.0: declare these attributes with `ScoutEngine::indexAttributes()` (see the 3.6 additions).
- The perimeter decides which rows a text search returns: the rows of a page are loaded without `perimeterQuery()` (see Pages and totals). Declare in `perimeter()` every condition that keeps rows from some users, on attributes that the index holds and filters on, and keep these attributes in sync with the database: set `scout.after_commit` to `true`, and leave `scout.queue` off for a model whose perimeter keeps rows from some users, so that a change reaches the index before the next search. Until the index holds a change, a text search returns the row as the index matches it, with its current values. On an engine with its own index (Meilisearch, Typesense, Algolia, Turbopuffer), a mass `query()->update()`, or a change in another table that an indexed attribute comes from (permissions, membership, a `readers` list), never reindexes by itself: call `searchable()` on the affected models, or run `scout:import`. Until then, a change carried by the index (an indexed attribute of the row) has no effect on the pages, while a condition that `restrictEngine()` reads live, such as a `whereIn()` on keys read from the database, applies at once. On the Scout `database` and `collection` drivers, the perimeter and the restrictions run on the live table, so a change applies at once.
- `searchable()` does not apply to `ScoutEngine`, which needs no searchable field.
- The declaration is checked when the resource is first searched in a request. A missing perimeter, a model without `Searchable`, another engine, a refused type, a callback, a refused name, an attribute declared twice or a sort on an attribute that is not filterable throws `Lomkit\Rest\Exceptions\InvalidTextSearchException`, which names the resource.

What the text matches:

- With `ScoutEngine`, `search.text` matches the attributes your index searches (with the `database` and `collection` engines, every key of `toSearchableArray()`); fields' `->searchable()` does not restrict them. Index only attributes that every user who can list the resource may read.
- Totals and pages follow the index perimeter: use `withoutPerimeter()` only when every such user may see every indexed row.
- The engine receives the words of the text: its letters and digits, separated by single spaces. The other characters separate words, so the query syntax of the engine, such as quotes or `-`, has no effect. Since 3.7, `ScoutEngine::keepsTypedWords()` sends the words as they were typed instead (see [3.7 additions](#37-additions)). `search.text.mode` accepts `words` only.
- A search engine may relax a text that finds nothing: it can drop words, tolerate typos, or match the last word as a prefix, so a text can return rows that hold only some of its words. The rows always stay inside the perimeter, the `RestrictsEngineQueries` restrictions, the instructions and the client filters, which the engine applies as strict filters. Relevance is tuned in the engine, for example through `typesenseSearchParameters()` or the settings of the index. To find an exact code, declare it in `filterable()` and compare it with `=`.
- A blank text runs the normal SQL search, with its whole grammar, unless the request asks for the engine on a resource that serves its lists (`"source": "engine"` with `ScoutEngine::servesLists()`, see [3.6 additions](#36-additions)). A text without a letter or a digit takes the same grammar and, since 3.6, matches no row: the engine never receives it, so it cannot relax it into matches (see [3.6 additions](#36-additions)).

Request:

- `search.filters` take the `filterable()` attributes, combined with `and`: the `or` type, `nested`, relation paths and relation groups give a 422. Since 3.6, the `or` type and `nested` groups are accepted on the built-in profiles but Algolia, and refused on a profile that an extension provides (see [3.6 additions](#36-additions)). `=`, `!=`, `in` and `not in` work on every attribute, and `>`, `>=`, `<` and `<=` on the `Integer` and `Number` attributes, among the operators of the field. `in` and `not in` need a list of at least one value, and `null` gives a 422. Each value is validated by the rules of its field, then converted to the type of the attribute: a number that is not finite gives a 422.
- `search.sorts` take the `sortable()` attributes. `@relevance` keeps the order of the engine: it is accepted alone, without `direction` or with `desc`. `asc` gives a 422 under `search.sorts.0.direction`, and `@relevance` next to another sort gives a 422.
- `search.scopes` gives a 422. `search.instructions` takes the instructions that implement `AppliesToEngine`, see the instructions below.
- `search.trashed` needs a model that uses `SoftDeletes` and `scout.soft_delete` set to `true`, so that the index keeps the trashed models. Otherwise it gives a 422 next to a text. Without text, it follows the rules of the SQL search.
- `includes`, `aggregates`, `selects` and `gates` are validated and applied as in a SQL search, on the rows of the page. Each include and aggregate applies the `perimeterQuery()` of its own resource, at every level: the include of a row that the index returned can be `null` or leave rows out. The `update`, `delete`, `restore` and `forceDelete` gates of a page row answer `false` when `perimeterQuery()` leaves the row out, see [Responses](#responses).

Pages and totals:

- The engine pages the results with `search.limit` and `search.page`. `total` and `last_page` are the engine's, and the rows keep the order of the engine.
- The package loads the rows of the page in one SQL query, by their scout key (`getScoutKeyName()`), with the global scopes of the model and its soft deletes, as `search.trashed` sets them, and without `perimeterQuery()`: the index and its perimeter decide the rows, so a page holds `limit` rows and `total` counts the rows that the pages hold. A row that the index returns and that the database no longer holds, or that a global scope leaves out, is left out of `data`, and `total` still counts it. Since 3.6, each engine page counts the rows left out in `dropped` (see [3.6 additions](#36-additions)). Before, `perimeterQuery()` applied to these rows too: a row that it left out was missing from `data` and counted in `total`. Move the conditions of `perimeterQuery()` that text searches need into `perimeter()`.
- Scout indexes a model when it is saved, whatever the global scopes of the model. On the `meilisearch`, `typesense`, `algolia` and `turbopuffer` engines, a row that a global scope leaves out can therefore be in the index: it is left out of `data`, and `total` still counts it. Keep these rows out of the index with `shouldBeSearchable()`, or add the condition of the scope to the perimeter.
- The keys follow `getScoutKeyType()`: `int` or `integer` gives integer keys, and any other type string keys. Scout returns the key type of the model by default, so a model whose scout key is not its primary key, such as a `code` column, declares `getScoutKeyType()`. A key that does not match the type throws `Lomkit\Rest\Exceptions\InvalidResourceException`.
- The package builds Scout's `Laravel\Scout\Builder` itself: an override of the model's `search()` method is not used, and the overrides of `getScoutModelsByIds()` and `queryScoutModelsByIds()` do not apply to the rows of the page. `Resource::paginate()` serves the SQL searches only.

Engines:

- `collection` and `database`: every operator and sort, exact totals. On PostgreSQL, Scout's `database` engine compares every key of `toSearchableArray()` with `ilike`, so return text columns only there. Scout's `database` engine selects only the `getScoutKeyName()` column of the rows that match, without the default eager loads of the model, then the package loads the rows of the page by those keys, as above: `getScoutKey()` returns the value of that column, as Scout's default does.
- `meilisearch`: exact totals, up to the `pagination.maxTotalHits` setting of the index (1000 by default). The index declares the `filterable()` and server-only attributes (`indexAttributes()` since 3.6, or the deprecated second argument of `perimeter()`) in `filterableAttributes` and the `sortable()` attributes in `sortableAttributes`, for example through `scout.meilisearch.index-settings` and `php artisan scout:sync-index-settings`, which adds `__soft_deleted` when `scout.soft_delete` is `true`.
- `typesense`: exact totals. The model needs `query_by` in `scout.typesense.model-settings.<model class>.search-parameters`, or in `typesenseSearchParameters()`, otherwise the declaration throws. Since 3.6, `typesenseSearchParameters()` must not return the parameters that the package sends (see [3.6 additions](#36-additions)). A page holds at most 250 rows: a larger `search.limit` gives a 422, so keep the `limits()` of the resource at 250 or below. A search takes at most 3 sorts.
- `algolia`: exact totals, no sorts: Scout's Algolia engine ignores them, so `sortable()` throws, and `@relevance` alone is accepted.
- `turbopuffer`: no sorts, because Turbopuffer refuses sorts next to a text: `sortable()` throws, unless the resource serves its lists on request (one sort in an engine list without text, see [3.6 additions](#36-additions)), and `@relevance` alone is accepted. A page must end within the first 10,000 results, otherwise `search.page` gives a 422. The total that Scout reports counts the documents that match the filters, not the text: `total` and `last_page` are given as Scout reports them, and can exceed the matching rows.
- `null`: an empty page and a total of 0, without SQL query.
- Meilisearch and Typesense compare filter strings without regard to case: prefer `Integer`, `ID`, `Boolean` or `Enum` server-only attributes for the perimeter.
- Every search engine receives filter values as literals. A string value that holds a backtick or a colon followed by `(` or `[ (`, ends with `*`, is wrapped in double quotes, or is a number written with `+` gives a 422 as a filter value, and an `InvalidEngineQueryException` in the perimeter. Since 3.6, such a value, or a value that the attribute cannot take, passed by an instruction to `where()`, `whereIn()` or `whereNotIn()` answers 422 under `search.instructions.N` (it threw `InvalidEngineQueryException` up to 3.5), while the perimeter still throws `InvalidEngineQueryException`: normalise the values that clients type, such as a phone number with `+`, in the instruction before it passes them to the engine query.

Engine queries:

- The perimeter and the instructions receive a `Lomkit\Rest\Text\Engine\EngineQuery`, not Scout's builder:
  - `where($attribute, $operator, $value)` takes `=`, `!=`, `<`, `>`, `<=` or `>=`, as a string or a `FilterOperator`. `whereIn($attribute, $values)` and `whereNotIn($attribute, $values)` take a list.
  - The attribute must be declared in `filterable()` or in the perimeter, with this operator. The value is converted to the type of the attribute, a backed enum to its value. Another attribute or operator, `null`, an array, an object or a number that is not finite throws `Lomkit\Rest\Exceptions\InvalidEngineQueryException`, a `\LogicException`.
  - The conditions add up and never replace each other: two `whereIn()` on one attribute keep the values that both lists hold, and two `whereNotIn()` exclude the values of both lists. An empty `whereIn()` list matches nothing, and the search then returns an empty page without calling the engine. An empty `whereNotIn()` list changes nothing.
  - `orderBy($attribute, $direction)` sorts on a `sortable()` attribute.
  - `options([...])` adds options for the engine to the options already set. An option set again with another value throws, and so do the options that the package sets itself, such as `filter`, `sort`, `page` and `hitsPerPage` on Meilisearch.
  - It has no `query()` or search callback.

Instructions:

- `instructions()` is the only list of instructions. An instruction applies to a text search on a search engine when it implements `Lomkit\Rest\Instructions\AppliesToEngine`, whose `handleEngine(InstructionFields $fields, EngineQuery $query): void` receives the input values, as `handle()` does. Another instruction gives a 422 there. From 3.6, `$query->whereAny()` groups conditions (see the 3.6 additions).
- An instruction that implements `AppliesToEngine` and does not override `handle()` only applies to these searches: it gives a 422 in a SQL search, such as a search or an action without text, or with a blank text, that does not send `"source": "engine"`, an include, or the search of a `Contains` or `FullText` resource.

  ```php
  use Illuminate\Database\Eloquent\Builder;
  use Lomkit\Rest\Fields\Number;
  use Lomkit\Rest\Instructions\AppliesToEngine;
  use Lomkit\Rest\Instructions\Instruction;
  use Lomkit\Rest\Instructions\InstructionFields;
  use Lomkit\Rest\Text\Engine\EngineQuery;

  class PricedUpTo extends Instruction implements AppliesToEngine
  {
      public function fields(): array
      {
          return [Number::make('max')->rules('required')];
      }

      public function handle(InstructionFields $fields, Builder $query): void
      {
          $query->where('price', '<=', $fields->max);
      }

      public function handleEngine(InstructionFields $fields, EngineQuery $query): void
      {
          $query->where('price', '<=', $fields->max);
      }
  }
  ```

- In the details, each instruction adds `text`: whether it applies to a search with text on this resource. It is `false` on a resource without text search; on `Contains` and `FullText`, `true` unless the instruction only applies to search engines; on `ScoutEngine`, `true` for the instructions that implement `AppliesToEngine`.

Actions:

- An action whose search has a text on a search engine resolves its targets before it runs, is queued or starts a batch: it reads the keys from the engine in pages of `chunkCount`, then loads each chunk in SQL by key, with the global scopes and `search.trashed`, without `perimeterQuery()`, as the rows of a page. Before, `perimeterQuery()` applied there too, and the action skipped the rows that it left out. An action that changes indexed attributes still acts on each matching row once, and `impacted` is the number of models given to `handle()`.
- A search that matches more than `maxResources` resources gives a 422 under `search`, and the action does not run: "This action can be run on at most 1000 resources; narrow the search." The count is the engine's total, the rows that the action acts on. With `search.limit`, the action acts on the first `limit` results.
- Meilisearch and Algolia count the results up to a setting of the index: `pagination.maxTotalHits` on Meilisearch and `paginationLimitedTo` on Algolia. Without `search.limit`, the action reads this setting, so the key of the application must be allowed to read the settings of the index. Set it above the `maxResources` of the actions: when it is not above, or the action has no cap, and the search reaches it, the action gives a 422, "The search engine returns at most 1000 results for this search; narrow the search.". When the settings cannot be read, the action gives a 422, "The search engine does not report how many results this search can reach; give the search a limit.".
- On Turbopuffer, whose total does not count the text, the action reads the keys until a page is not full.
- When the results change while the action reads them, it gives a 422, "The search results changed while the action was resolving them; run the action again.". Set `scout.after_commit` to `true`, so that the index changes once the database transactions commit.
- The actions of `Contains` and `FullText` resources act on the rows of the SQL search, in chunks, capped by `maxResources` as well, see [Actions](#actions).

From the Scout text search of 2.x:

| 2.x | 3.0 |
| --- | --- |
| `use Searchable` on the model enables `search.text` | `text()` returns `ScoutEngine::make()` |
| `scoutFields()` | `ScoutEngine::make()->filterable([...])->sortable([...])` |
| `scoutInstructions()` | `instructions()`, with `AppliesToEngine` on each instruction |
| `handleScout(array $fields, Builder $query)` | `handleEngine(InstructionFields $fields, EngineQuery $query)` |
| `searchScoutQuery()` | `ScoutEngine::make()->perimeter(...)` |
| `isModelSearchable()` | removed |

- These methods and `isModelSearchable()` no longer exist on the package classes: an override marked `#[\Override]` is a fatal error when PHP loads the class, and a method without the attribute is no longer called. Delete them.
- `Lomkit\Rest\Query\ScoutBuilder` is removed.
- The rows of a search engine page are loaded by key from the query of the model, with its global scopes, `search.trashed` and the includes and aggregates of the search, without `perimeterQuery()`.
- The engine query is built from the nodes of `payload()`: `Lomkit\Rest\Text\Engine\EngineCriteria::of(FilterGroup $filters, array $sorts)` applies the `EngineFilterCondition` filters and the `EngineSort` sorts, and leaves `@relevance` to the order of the engine, and `EngineInstruction::of(InstructionNode $node)` passes the `InstructionFields` of an instruction to `handleEngine()`. `fromSearch()` is removed from both, and so is `InvalidInstructionException::undeclared()`.
- The details response no longer has the `scout_fields` and `scout_instructions` keys.

Scramble:

- On a `ScoutEngine` resource, `text` documents `value` and the `words` mode, and `trashed` says when it cannot be combined with a text. `filters` and `sorts` keep the schema of the SQL search, which applies without text; on a resource that serves its lists, the search is a `oneOf` of the SQL search and the engine search, which `"source": "engine"` selects (see [3.6 additions](#36-additions)).

### Validation engine

Each package request validates its payload with one Laravel validator, in one pass. Before validating, the request turns its payload into rules on explicit keys, and the validator checks those keys. Parsers read the `search` payload, the operate payload and the `mutate` payload into rules on explicit keys, such as `search.filters.0.field`, `fields.0.name` and `mutate.0.attributes.name`. No package payload is compiled from a rule tree any more.

Custom rules:

- `Lomkit\Rest\Rules\RestRule`, `Lomkit\Rest\Rules\MaxItems`, `Lomkit\Rest\Rules\ArrayWithKey`, the classes of `Lomkit\Rest\Rules\Mutate` and `Lomkit\Rest\Rules\Resource`, and `Lomkit\Rest\Validation\RuleCompiler` are removed. The check of the `relation` of includes and aggregates is now `Lomkit\Rest\Validation\Search\KnownRelation`. `WriteRules::under()`, `PivotRelation::pivotRules()` and `HasPivotFields::pivotRules()` are removed too, see [Pivot fields](#pivot-fields).
- The `rules()` of a request hold Laravel rules only. Use Laravel's `max` rule in place of `MaxItems`, such as `'tags' => ['array', 'max:20']`.
- `Lomkit\Rest\Rules\Concerns\ValidatesFields` and `Lomkit\Rest\Rules\Operate\OperateFields` are removed. `Lomkit\Rest\Rules\Input\InputFields` is removed. The parsers validate the fields of actions and of instructions. Their error keys do not change. A `validation.custom.<name>.<rule>` translation line no longer applies to an input field: key it by the full key, `validation.custom.fields.<name>.<rule>` for an action or `validation.custom.search.instructions.*.fields.<name>.<rule>` for an instruction. The `validation.attributes.<name>` line still names the field, unless the field declares `label()`.
- Laravel expands the wildcard rules of a request's `rules()` and of the resource rules, such as `mutate.*.attributes.name` or `metadata.tags.*`. It replaces `*` in the parameters of its dependent rules there, such as `required_if`, and in those of a rule registered with `Validator::extendDependent()`. `Validator::setImplicitAttributesFormatter()` applies to a key that Laravel expands only when no other name applies to it, see "Labels and messages" below. The package gives a key that it parses its name as written only when the key holds `_`, whitespace or an uppercase letter, so the formatter still applies to the other parsed keys that such a rule meets, such as `mutate.0.attributes.name` or `search.filters.0.field`. A data key that holds `*` under such a rule is validated as written. Before, it gave "The * key is not valid for the X field.".
- The errors of the keys that Laravel expands from a wildcard of the resource rules, such as `mutate.0.attributes.metadata.tags.1`, come after the other errors of the request. Before, they came with the attribute errors of their entry.
- The rules of action fields, instruction fields and scope parameters run in the request's validator. A rule that names another input of the same action, instruction or scope compares with that input: this covers the field parameters of Laravel's dependent rules (`required_if`, `gte`, `after`, `same`, …), `date_equals` and `in_array`, written as strings or arrays, in `Rule::date()`, `Rule::numeric()`, `Rule::string()` and `Rule::array()` objects, and inside `Rule::when()`.
- Other rule objects and closures on these inputs see the whole request: a `DataAwareRule` receives the whole payload, where each input value sits under `<attribute>.<name>` (`fields.min`), a `ValidatorAwareRule` receives the request's validator, a `Rule::when()` condition receives the whole payload, and the attribute passed to `validate()` or to a closure is the full key, such as `fields.min` or `search.instructions.0.fields.min`.
- `Lomkit\Rest\Rules\OneOf` is `Stringable`: it casts to an `in` rule that lists its names, such as `in:name,price`. A field rule that uses it shows as `in:...` in the details response.
- A rule of a field or of the resource rules can depend on the entry of `mutate` that it validates. `Lomkit\Rest\Mutations\Contextual::rule()` takes a closure that receives a `Lomkit\Rest\Mutations\MutationContext` and returns a rule, a pipe string or a list of rules. The context holds the `operation` of the entry (a `MutationOperation`), its `key` (the parsed key, `null` on `create` and for a key list) and its `depth` (0 at the root, one more per relation level):

  ```php
  use Illuminate\Validation\Rule;
  use Illuminate\Validation\Rules\Unique;
  use Lomkit\Rest\Mutations\Contextual;
  use Lomkit\Rest\Mutations\MutationContext;

  Text::make('title')->rules(
      Contextual::rule(fn (MutationContext $mutation): Unique => Rule::unique(Post::class, 'title')->ignore($mutation->key)),
  ),
  ```

- A rule object that implements `Lomkit\Rest\Mutations\MutationAwareRule` receives the context of each entry in `setMutation(MutationContext $mutation): static`. The package calls it on a clone of the rule for each entry, and uses the rule that it returns.
- `Contextual::rule()` and `MutationAwareRule` apply to the attributes and the pivot of a mutation, in field rules and in the resource rules. A `Contextual` rule that runs anywhere else, such as in the rules of an action field or in a request's `rules()`, throws a `LogicException`: "A contextual rule only applies to the attributes and the pivot of a mutation."
- In the field rules and the resource rules of a mutation, a `Rule::when()` condition receives the attributes of its entry, or the pivot values of its entry for a pivot field. Before, it received the whole payload. The inputs of actions, instructions and scopes keep the whole payload, as said above.
- In `mutate`, the `rules()`, `createRules()` and `updateRules()` of a resource are read once per request, not once per entry. The rule objects they return are shared by the entries, `create` and `update` entries alike. A rule object that keeps state per entry implements `MutationAwareRule`, or is built in `Contextual::rule()`.

Requests:

- `withValidator()` and `after()` on a package request run once, and their validator holds every error of the payload, including those of nested filters, includes, instructions and relations.
- `RestRequest` overrides five methods of `FormRequest` and declares their return types: `validationData(): array`, `validationRules(): array`, `createDefaultValidator(ValidationFactory $factory): Validator` (the `Illuminate\Contracts\Validation\Validator` contract), `shouldValidatePrecognitiveAttribute($attribute, $validateOnly): bool` and `shouldFailOnUnknownFields(): bool`. An override must declare the same type, and should call the parent method.
- `validationRules()` returns the parsed rules, with the rules of the request's `rules()` added, and `validationData()` returns the payload with each input value added under `<attribute>.<name>`, such as `fields.status`.
- `SearchRequest::rules()` returns rules on explicit keys, such as `search.filters.0.field`, instead of a rule tree. `OperateRequest::rules()` returns rules on explicit keys too: the search keys, `resources.0`, `resources.1`, …, `fields.<name>`, and `fields.0.name`, `fields.1.name`, … in place of `fields.*.name`. For an action with the `Search` target, `search` has a rule only when the request sends it. The errors of `fields.0.name`, `fields.1.name`, … now come before the errors of a key that an override adds after `...parent::rules()`. Before, they came after them. So the `message` of the 422 response can start with another error. `MutateRequest::rules()` returns rules on explicit keys too, such as `mutate.0.operation` and `mutate.0.relations.products.1.key`, instead of a rule tree, and a key that an override adds after `...parent::rules()` reports its errors after those of the package keys. On a key that the package validates in `mutate`, such as `mutate.0.attributes.name`, the rules that the override adds run after the package rules of that key, whether the override names the key or writes a wildcard rule such as `mutate.*.attributes.name`. Before, they ran first, except for a wildcard rule written after `...parent::rules()`. So when an added rule and a package rule of one key both fail, the first message of the key, and the `message` of the 422 response, can change. `relations` has a package rule only when the entry sends it: a rule that an override adds on `mutate.*.relations`, such as `required`, also runs on an entry without `relations`.
- An override of `rules()` must call the parent: without it, the search is not read, and on `OperateRequest` and `MutateRequest` the operate or mutate payload is not read and `payload()` throws. A rule that the override adds for a key that the package validates is added to the package rules of that key: `[...parent::rules(), 'search.limit' => ['max:10']]` keeps the package rules of `search.limit` and adds `max:10`. The package rules of a parsed key, such as a search key, `fields.0.name` or `mutate.0.operation`, apply even when the override replaces or leaves out its entry. A wildcard rule that the override adds, such as `resources.*`, `fields.*` or `mutate.*.attributes.name`, runs on each item, whether it is written before or after `...parent::rules()`. It does not run when the list that its first `*` stands for, such as `mutate`, is over its limit. A rule with more than one `*`, such as `mutate.*.relations.products.*.attributes.name`, still runs on the entries of a nested list that is over its limit, such as `mutate.0.relations.products`. For a key without `*`, write `...parent::rules()` first: the parent's entry replaces an entry written before it, and `+` keeps the parent's entry, so the rule of the override is lost there.
- A wildcard rule that the override adds on the entries of an instruction's `fields`, such as `search.instructions.*.fields.*`, also meets the named input values, such as `search.instructions.0.fields.min_views`. To check the entries only, write the rule on `search.instructions.*.fields.*.value` or `.name`, or give the rule to the field that the instruction declares in `fields()`.
- `SearchRequest::payload()` returns the validated search as a `Lomkit\Rest\Search\SearchNode`. Its parts are typed nodes: `FilterGroup`, `FilterCondition`, `RelationFilterGroup` and `MorphFilterGroup` (each a `FilterNode`), a `SortNode` per sort, `AggregateNode`, `IncludeNode`, `MorphIncludeNode`, `ScopeNode` and `InstructionNode`, in `Lomkit\Rest\Search`. A `FilterCondition` holds the `name` of its field as sent and its `path`, a `Lomkit\Rest\Fields\FieldPath` (`relations`, `field`, `resource`, `pivotTable`). Under a search engine, a filter is a `Lomkit\Rest\Text\Engine\EngineFilterCondition`, which holds its `IndexAttribute`. `SortNode` is an interface with `direction()`, `asc` by default and `desc` for `@relevance`: `FieldSort` holds the `Field`, `RelevanceSort` stands for `@relevance`, and `Lomkit\Rest\Text\Engine\EngineSort` holds the attribute of a search engine. An `IncludeNode` holds `relations`, the `Relation` of each segment of its path, and the related `resource`. An `AggregateNode` holds the related `resource`, its `field` (a `Field`, or `null`) and its `key`, a `Lomkit\Rest\Search\AggregateKey` whose `value` is the alias, or the default name. A `RelationFilterGroup` holds its `Relation`, `exists` and the `FilterGroup` of its `nested`. On a `MorphTo`, a `MorphIncludeNode` holds an `IncludeNode` for each type in `branches`, and a `MorphFilterGroup` holds a `FilterGroup` for each type in `types`. `payload()` throws a `LogicException` before the request passed validation: "The search was read before the request passed validation."
- `OperateRequest::payload()` returns the validated operation as a `Lomkit\Rest\Actions\OperationNode`. The node has `action`, `fields`, a `Lomkit\Rest\Fields\InputValues`, and `target`. The target is one of these: a `Lomkit\Rest\Search\SearchNode` for the `Search` target, which is empty when `search` is left out; the `Lomkit\Rest\Validation\KeyList` of the `Resources` target; `null` for the `None` target. `keys()` returns the `KeyList`. `payload()` throws a `LogicException` before the request passed validation: "The operation was read before the request passed validation."
- `MutateRequest::payload()` returns the validated mutation as a list of `Lomkit\Rest\Mutations\MutationNode`, one per entry of `mutate`. A node has `operation` (a `Lomkit\Rest\Fields\MutationOperation`), `key`, `attributes`, `pivot`, `withoutDetaching`, `relations`, which holds the nodes of each relation that the entry sends, and `depth`. `context()` returns its `MutationContext`. The `mutating()` and `mutated()` hooks receive these nodes, see [Events](#events). `payload()` throws a `LogicException` before the request passed validation: "The mutation was read before the request passed validation."
- Every package request records its validation pass in `passedValidation()`. An override of `passedValidation()` must call the parent.
- To adjust the validator, use `withValidator()`, or override `createDefaultValidator()` and call the parent. A request that defines `validator()` builds the validator itself: it must use `validationData()` and `validationRules()`. The `label()` and `messages()` of fields do not apply there, and Laravel names its keys, such as `fields.status` for an input field.
- Every key that the package parses in `mutate` is named as written in messages, at every level, as Laravel names wildcard keys, unless the request's `attributes()`, the field's `label()` or a `validation.attributes` translation line names it. Examples: `mutate.0.without_detaching`, `mutate.0.attributes.published_on`, `mutate.0.relations.latestLoan.operation`, `mutate.0.relations.lineItems.0.operation`, a relation that the entry does not send, such as `mutate.0.relations.featuredProducts`, and an explicit key of the resource rules, such as `mutate.0.attributes.metadata.source_url`. A key that Laravel expands from a wildcard rule of the request or of the resource rules, such as `mutate.0.attributes.metadata.tags.1`, is named as written too. The package gives a parsed key its name as written only where Laravel's formatting would change the key: when it holds `_`, whitespace or an uppercase letter. Laravel's formatting leaves the other parsed keys as written. `Validator::setImplicitAttributesFormatter()` applies to a key that Laravel expands only when no other name applies to it. So it does not apply to a parsed key that a wildcard rule meets when the key holds `_`, whitespace or an uppercase letter, such as `mutate.0.attributes.published_on` under `mutate.*.attributes.published_on`, or when its field declares `label()`. It still applies to the other parsed keys, such as `mutate.0.attributes.name` under `mutate.*.attributes.name` or `mutate.0.relations.products.0.operation` under `mutate.*.relations.products.*.operation`.
- The input values added by `validationData()` also appear in `validated()` and `safe()`, under `fields.<name>` for an action. `handle()` receives these values, cast, in its `ActionFields`.
- When the payload has no `fields`, `all()` and `validated()` no longer hold `fields: []`. A rule that a request adds on `fields` itself now meets an absent key. So `min:1` and `filled` no longer fail there, and `present` now fails. Before, the request merged `fields: []` before validation.
- The request's `messages()` and `attributes()` now apply to the fields of actions and instructions, under `fields.<name>` and `search.instructions.<i>.fields.<name>`. Without them, the field's `label()` names such a field, then the `validation.attributes.<name>` translation, or else its name.
- `FormRequest::failOnUnknownFields()` and the `#[FailOnUnknownFields]` attribute do not apply to package requests: `shouldFailOnUnknownFields()` returns `false`.
- With Precognition enabled, a name in `Precognition-Validate-Only` also covers the keys under it: `search` validates `search.limit` and `search.filters.0.field`. It also reports the errors that block its own validation: those of each key above it, such as `search.filters` and `search.filters.0`, and those of the keys that decide the rules of an entry above it, such as `operation` and `key` for `mutate.0.attributes.title`. The other keys beside them stay out. Before, a payload with invalid nested values could return `204`, and so could a name below an invalid key.

Labels and messages:

- Fields take `label(string $label)` and `messages(array $messages)`, read through `getLabel(): ?string` and `getMessages(): array`. The label names the field's key in validation messages. A blank label counts as no label. The messages replace Laravel's text for the rules of that key. They are keyed by rule name, such as `required`, `max` or `enum`. A later `label()` replaces the label, and `messages()` merges with the messages already declared.
- They apply to the attributes of `mutate` at every level, to the pivot fields of a many-to-many entry, to the fields of actions and instructions, and to the parameters of scopes. Error keys do not change. On `create`, this field gives "The email address field is required." and "This email address is already registered." under `mutate.0.attributes.email`:

  ```php
  Text::make('email')
      ->label(__('email address'))
      ->creationRules('required', 'unique:users,email')
      ->messages(['unique' => __('This :attribute is already registered.')]),
  ```

- The package does not translate a label or a message: pass a translated string, as above. The declarations are read while the request is handled, so `__()` follows the locale of the request.
- A key is named in messages by, in this order:
  - the request's `attributes()`;
  - the field's `label()`;
  - a `validation.attributes` line of the full key or of a pattern;
  - for a field of an action or an instruction, the `validation.attributes.<name>` line, or else its name in snake case with spaces;
  - for a key that the package parses: the key as written, see "Requests" above.

  Laravel names the other keys, such as a key that only the request's `rules()` add.
- The labels of fields are added under the request's `attributes()` as patterns, such as `mutate.*.attributes.email`, or as full keys where two declarations meet on one pattern. A pattern of the request's `attributes()`, such as `mutate.*.attributes.email` or `search.instructions.*.fields.min_views`, names each key that it matches before the field's `label()`, in both cases.
- A rule's text comes from, in this order:
  - the request's `messages()` for the key and the rule, such as `mutate.0.attributes.email.unique` or `mutate.*.attributes.email.unique`;
  - the field's `messages()`;
  - a request message keyed by the rule alone, such as `unique`, or by the key alone;
  - a `validation.custom` line;
  - Laravel's line.

  For a rule object, such as the rule of an `Enum` field, a `ValidationRule` class or a closure, a request message keyed by the key alone, by the class name or by `<key>.<class name>` comes before the field's message, and no `validation.custom` line applies. The field's message is keyed by the snake class name, such as `enum`.
- Every key that the package parses in `mutate` is named as written at every level when no other name applies, such as `mutate.0.without_detaching` and `mutate.0.relations.latestLoan.operation`. `Validator::setImplicitAttributesFormatter()` still applies to a parsed key that a wildcard rule meets when the key holds no `_`, no whitespace and no uppercase letter and no other name covers it, such as `mutate.0.attributes.name`, see "Requests" above.

Payloads:

- A rule of a scope parameter that names another field of the same scope, such as `gte:min`, compares with the parameter at that field's position, `search.scopes.<i>.parameters.<p>`. Before, it read the key of that name at the root of the payload.
- An input field with a numeric name, such as `Integer::make('2')`, throws `InvalidFieldException` when the fields are built, because its value is validated under `<attribute>.<name>`, next to the entry positions.
- The `fields` of an action or an instruction must be a list of `{name, value}` entries. An object keyed by input name gives a 422: `The fields field must be a list.`
- In a mutate entry, a key that holds `*` or ends with `\`, such as `"mutate": [{"operation": "create", "*": 1}]`, gives a 422 on the entry: `The * key is not valid for the mutate.0 field.`
- In a search, a key that holds `*` or ends with `\` inside an object, such as a filter, gives a 422 on that object: `The * key is not valid for the search.filters.0 field.`
- The lists of a search must be JSON lists: `filters`, each `nested` group, `sorts`, `selects`, `scopes`, `aggregates`, `includes`, `instructions`, `gates`, and the `filters` of includes and aggregates. An object gives a 422 on the list, `The search.filters field must be a list.`, and its entries are not validated. Before, an object was read entry by entry, and a `*` entry key gave `The * key is not valid for the search.filters field.`
- A list entry that is not an object, such as `"includes": ["category"]` or `"mutate": ["create"]`, gives a 422 on that entry: `The search.includes.0 field must be an array.` A to-one relation given a list or `null` in `mutate` also gives a 422. Some of these payloads gave a 500 before.
- Under a to-many relation in `mutate`, the errors are listed entry by entry.
- `sync` and `toggle` are accepted on many-to-many relations only: `BelongsToMany`, `MorphToMany` and `MorphedByMany`. On another relation they give a 422 under the `operation` key of the entry, such as `The selected mutate.0.relations.author.operation is invalid.` Send `attach` there instead. A relation lists the operations it accepts in `mutationOperations()`. A relation that returns `[]` takes no entry: `mutate` refuses it as a whole, such as `The mutate.0.relations.replies field is prohibited.`, as on `HasOneThrough` and `HasManyThrough`.

Search payload:

- A key that the package does not know inside an object of a search gives a 422 on that key, named as written: "The search.filters.0.operater field is prohibited." This covers includes, filters (nested filters and the filters of includes and aggregates included), sorts, selects, scopes, aggregates, instructions, the entries of the `fields` of an instruction, and `text`. Before, the key was ignored, $1 A key that the package does not know at the first level is ignored, so that a later release can add keys: a key of the request body, of `search` (`{"search": {"filtres": [...]}}`) or of a `response` block.
- An include no longer accepts `page`, which no include query applied: "The search.includes.0.page field is prohibited." Before, it was validated and then ignored. An include `types` gives the same 422.
- A rule that a request adds in `rules()` for a key that the package does not know inside an object of `search`, such as `'search.filters.*.flag' => ['boolean']`, no longer makes that key valid: the key keeps the 422 above. A rule on such a key at the root of `search`, such as `'search.flag' => ['boolean']`, validates it. A rule added for a key that the package validates is added to the package rules of that key, as before. Such a rule now also runs when the key is absent: `'search.filters' => ['required']` or `'search.sorts.*.direction' => ['required']` gives a 422 when the search leaves that key out. Before, a rule on an optional key of the search, such as these two, was skipped whenever `search` was sent without that key.
- The search still runs from the `search` payload that the request receives, read as before.

Operate payload:

- Inside an entry of the `fields` of an action, a key that the package does not know gives a 422 on that key, named as written: "The fields.0.default field is prohibited." A key that holds `*` or ends with `\` gives a 422 on the entry: "The * key is not valid for the fields.0 field." Before, the key was ignored. The other keys of the entry are still validated.
- A rule that a request adds in `rules()` for a key that the package does not know inside an entry of `fields`, such as `'fields.*.default' => ['boolean']`, no longer makes that key valid: the key keeps the 422 above.
- In a subclass of `OperateRequest`, a rule on `fields.*` also meets the named input values, such as `fields.notify`, as a rule on `search.instructions.*.fields.*` does. To check the entries only, write the rule on `fields.*.value` or `fields.*.name`, or give the rule to the field that the action declares in `fields()`.
- An action with the `Resources` or `None` target now reads the `text()` declaration of its resource during validation, as any other action does. A `text()` declaration that throws `Lomkit\Rest\Exceptions\InvalidTextSearchException` now also fails these actions.

Mutate payload:

- Inside a mutate entry, a key that the package does not know gives a 422 on that key, named as written: "The mutate.0.atributes field is prohibited." Before, the key was ignored. The keys of an entry are `operation`, `attributes`, `key`, `relations` and `without_detaching`, plus `pivot` in an entry of a `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation, and `type` in an entry of a `MorphTo` relation. `pivot` and `type` get the same 422 in the other entries. The other keys of the entry are still validated.
- A `MorphTo` entry sends `type`, the morph type of its target, as `@type` in a search: `{"operation": "attach", "type": "shelf", "key": 2}`. It is required when the relation has several targets; with one target it can be left out, and must be that type when sent. The key, the attributes, the nested relations, the `create` check and the attach or detach policy method (`attachShelf`) are those of that type. An unknown type gives `The selected mutate.0.relations.labelable.type is invalid.`, and a key that the table of that type does not hold `The selected mutate.0.relations.labelable.key is invalid.`. Before, `type` was accepted and the entry was written to the declared resource.
- `Relation::entryRule()` returns the `Lomkit\Rest\Validation\Mutate\EntryRule` of the entries of a relation: the keys that they take besides the keys of every entry, and the resource that each entry writes. A `MorphTo` returns a `MorphToEntryRule`, which reads `type`; the other relations return a `RelatedEntryRule`.
- An entry or a to-one relation given as a list gets this 422 on each of its items, then the errors of the keys it lacks: "The mutate.0.relations.category.0 field is prohibited." and "The mutate.0.relations.category.operation field is required.".
- A rule that a request adds in `rules()` for a key that the package does not know inside a mutate entry, such as `'mutate.*.flag' => ['boolean']`, does not make that key valid: the key keeps the 422 above.
- A name in `relations` that the resource does not declare gives "The suppliers key is not valid for the mutate.0.relations field." on `relations`. The message names its field as other messages do, such as `mutate.0.relations.latestLoan.relations` under a to-one relation.
- `mutate`, each to-many relation and each `key` list must be JSON lists. An object gives a 422 on the list, "The mutate field must be a list.", and its entries are not checked: a denied creation in it gets this 422, where it got a 403 before. Before, an object was read entry by entry, and `{"*": ...}` gave "The * key is not valid for the mutate field.".
- A `key` is typed like the `ID` field of its resource: "The mutate.0.key field must be an integer." (or a string, a UUID or a ULID, by key type; a resource without an `ID` field uses the model's key type). A `null` key gets the type message too. Before, a key of the wrong type gave "The selected mutate.0.key is invalid.", or a 500 on PostgreSQL.
- A key list is accepted only in an entry of a to-many relation. At the root and in a to-one relation, a list gets the type message. Before, it was validated, and then the request failed. Each item of a key list gets its type message under `key.0`, `key.1`, ….
- The keys are checked with one query per resource class and request, per 1,000 keys, through the `perimeterQuery()` of their resource and the global scopes of the model, at the root and under relations. This query loads the rows (`select *`), and the mutation writes these rows: each row that the payload names by key is read once, during validation. A key that this query does not return, a soft-deleted key included, gives "The selected mutate.0.key is invalid.". A key list with a missing key gives one error on its `key`, such as "The selected mutate.0.relations.products.0.key is invalid.". Two forms of one UUID or ULID key that differ only by case are checked apart, each in a query of its own, and each passes only when the database matches it as sent. A `Precognition-Validate-Only` request runs a key query only for the `key` it names and for the `key` of an entry above a name, such as `mutate.0.key` for `mutate.0.attributes.title` when the operation takes a key.
- `MutateRequest` sets `$request->resource` in `rules()` and has `keysQuery(Resource $resource): Illuminate\Database\Eloquent\Builder`. The `perimeterQuery()` of each resource class whose keys the payload holds runs once per request, during validation, before `mutatingAll()`, also when a key is sent in two cases. It is not called when the mutation is written, and a mutation that names no key of a resource, such as one that only creates rows, does not call it. `MutateRequest::rows()` returns the `Lomkit\Rest\Mutations\RowSet` of the rows that validation loaded, once the request passed validation.
- On `create`, `key` is not read: it gets only "The mutate.0.key field is prohibited when mutate.0.operation is create.", and no key query runs for it. Before, a key list there also got the `values` limit error and counted toward `totals.entries`.
- A mutation is written from the entries of `payload()`. The `mutating()` and `mutated()` hooks of the resource receive the `MutationNode` of each entry, see [Events](#events). A `MorphTo` entry holds `type`: the type that it sent, or the one target's type. A change to the request input after validation, such as in `mutatingAll()`, does not change what is written.

Limits:

- Each list of a request accepts a limited number of entries, filters, includes and relation operations nest up to a set depth, and four totals bound one request. The values are in the new `limits` block of `config/rest.php`, in four groups, `sizes`, `depths`, `totals` and `lengths`. See [Configuration](#configuration) for the block, its defaults and the values it accepts.
- Each key of `sizes` applies to these lists, at every level of a search, including the search of an include and of an action:
  - `filters`: `search.filters`, each `nested` group, and the `filters` of includes and aggregates;
  - `sorts`, `selects`, `scopes`, `aggregates`, `includes` and `instructions`: the list of that name;
  - `fields`: the `fields` of an action and of each instruction;
  - `values`: the values of an `in`, `not in`, `between` or `not between` filter, and the `key` list of an entry of a to-many relation in `mutate`;
  - `mutate`: the entries of `mutate`;
  - `relation_entries`: the entries of each to-many relation in `mutate`;
  - `resources`: the keys of `destroy`, `restore` and `forceDestroy`. An action with the `Resources` target uses its `$maxResources` property instead.
- `sizes.groups` bounds a response instead of a request list: the most parts of a partition metric and splits of a trend, 100 by default and at least 1, see [Metrics](#metrics).
- `depths` sets how deep filters, includes and relation operations nest: `filters`, `includes` and `mutations`. `includes` also bounds the relations of a dotted filter field.
- `totals` sets four totals:
  - `filters`: the filters of one search, at every depth and in its includes and aggregates;
  - `entries`: the entries of every list in `sizes` and of every `gates` list in one request, except `resources`.
  - `relations`: the relation filters of one search, 20 by default and at least 1: each filter on a dotted field path and each relation group, at every depth and in its includes and aggregates. Each one runs a subquery. The filter list of the search, include or aggregate that goes over it gets a 422: "The search.filters field goes over the limit of 20 relation filters in one search." Raise `totals.relations` if your clients send more.
  - `patterns`: the `like`, `not like`, `ilike` and `not ilike` filters of one search, 10 by default and at least 1, at every depth and in its includes and aggregates. The filter list of the search, include or aggregate that goes over it gets a 422: "The search.filters field goes over the limit of 10 pattern filters in one search." A list over both `relations` and `patterns` gets the `relations` message. Raise `totals.patterns` if your clients send more.
- `lengths.patterns` sets the most characters of the value of a `like`, `not like`, `ilike` or `not ilike` filter, 255 by default, wherever a search takes filters. A longer value gets a 422 on the value: "The search.filters.0.value field must not be greater than 255 characters." Raise `lengths.patterns` if your clients send longer patterns.
- `lengths.values` sets the most characters of a string filter value, and of each string of a list, 1000 by default and at least 1, wherever a search takes filters: "The search.filters.0.value field must not be greater than 1000 characters." A pattern takes the smaller of `lengths.patterns` and `lengths.values`. Before, a value of `=`, `in` or another operator had no length limit. Raise `lengths.values` if your clients send longer values.
- `sizes.rows` bounds the rows of one search page, included rows counted, from the limits that the request asks for, before any query: the page limit (`search.limit`, or the `$defaultLimit` of the resource), and for each to-many include its `limit` (or the `$includeLimit` of its resource) for each parent row, nested includes multiplying. A to-one include counts one row for each parent; a `MorphTo` include counts the type with the most rows. The `response` of a mutation counts one record for each entry of `mutate`. A search over it gets a 422 on the first key, in the order of the payload, that takes it over: the `limit` of an include, or its `relation` when the include takes the default, or `search.limit`, `search` or `response`. "The search.includes.0.includes.1.relation field takes the response over the limit of 10000 rows: it can render up to 10550 rows." The search engine pages count the same way. The search of an action, a metric and `Rest::search()->lazy()` do not count rows. Raise `sizes.rows`, or ask for smaller limits, if your clients render more rows at once.
- The `parameters` of a scope keep their limit: one value per field of the scope.
- A list over its limit gets a 422 on its own key, such as `search.filters`: "The search.filters field must not have more than 100 items." This message comes first on the key, and the package does not validate the entries of the list. A wildcard rule of the request with more than one `*` can still meet them, see "Requests" above.
- Includes nest up to `depths.includes` levels, 3 by default. A fourth level gives a 422: "The search.includes.0.includes.0.includes.0.includes field is prohibited." Each relation of a dotted include counts toward `depths.includes`: `team.tickets.tags` takes three levels. An include that goes deeper gives a 422 on its relation, "The search.includes.0.relation field goes deeper than the limit of 3 include levels.", and `includes` below a dotted include is prohibited sooner. Before, a dotted include counted as one level. Relations in `mutate` nest up to `depths.mutations` levels, 3 by default: "The mutate.0.relations.products.0.relations.category.relations.products.0.relations field is prohibited." An empty list passes at that depth.
- A dotted filter field goes through at most `depths.includes` relations, 3 by default, wherever a search takes filters; a `pivot` segment does not count. `team.tickets.team.tickets.title` gives a 422 on its field: "The search.filters.0.field field goes through more relations than the limit of 3." Before, a path had no limit. Raise `depths.includes` if your clients filter through longer paths.
- `totals.filters` and `totals.entries` give a 422 on the list that goes over them: "The search.includes.0.filters field goes over the limit of 500 filters in one search." for `totals.filters`, and "The search.selects field goes over the limit of 1000 list entries in one request." for `totals.entries`. A later list that does not fit is refused without a second message.
- Filters nest up to `depths.filters` levels, 1 by default, which replaces `search.max_nesting_depth`, see [Configuration](#configuration). Each `nested` key counts as one level, so 1 allows a single group of filters. The `nested` of a relation group counts the same way. With 1, it holds filters and relation paths, and a group or a relation group inside it gives a 422 on its own `nested` key. A relation group without `nested`, or with an empty list, fits at every depth. A text search run by a search engine never nests filters. Each `nested` list takes the `sizes.filters` limit and counts in `totals.filters`. Nothing below a group refused at that depth is validated: the request only gets the error on its `nested` key.
- On a search engine, `search.sorts` accepts the smaller of `sizes.sorts` and the number of sorts the engine runs, with the same message.
- `search.aggregates.*.filters` must be an array: "The search.aggregates.0.filters field must be an array." Before, it was not validated.
- What a refused list holds is not checked: the `viewAny` check of a relation it names and the `create` check of a mutation entry in it do not run. This covers a list over its limit or over a total, a search list, a `mutate` list or a to-many relation given as an object, `includes` at `depths.includes`, `relations` at `depths.mutations`, a `nested` group at `depths.filters` and the body of an include that goes deeper than `depths.includes`. Such a request gets the 422 of the refused key, where it got a 403 before. The relation of an include that goes too deep is still checked on each of its levels, so a denied relation there still gives a 403; a relation named only in its body is not checked. The relation of a relation group whose `nested` is refused is still checked. A relation named only in that `nested` is not. The checks of the other parts of the payload still run first, and one that fails there still gives a 403.
- With Precognition, a list over its limit reports on its own key, also to a `Precognition-Validate-Only` name below it, such as `search.filters.0.field`.
- The package now renders some errors itself, so a custom message keyed by their rule no longer applies, and `$validator->failed()` reports `Lomkit\Rest\Validation\Rejected` or `Lomkit\Rest\Validation\ExistingKey` instead of Laravel's rule:
  - `max` on each list that takes a `rest.limits.sizes` value, `search.sorts` next to an engine text included, and on the `resources` of an action: `Rejected` instead of `Max`;
  - `list` on `resources`: `Rejected` instead of `List`;
  - `distinct` on the keys of `resources`: `Rejected` instead of `Distinct`;
  - `exists` on the keys of `resources` and of `mutate`: `ExistingKey` instead of `Exists`;
  - the not-writable errors of `attributes` and `pivot` in `mutate`, and a name in `relations` that the resource does not declare: `Rejected` instead of the package rules `WritableAttributes` and `ArrayWithKey`;
  - `list` on the lists of a search and on `mutate`, its to-many relations and its key lists, `prohibited` on a key that the package does not know in a search object, in an entry of the `fields` of an action or in a mutate entry, the `*` key error on such an entry, and the include depth error of a dotted include: `Rejected`. These errors are new.
- Laravel's `list` rule still checks the `fields` of actions and instructions, the values of a filter and the `parameters` of a scope, and Laravel's `max` rule still limits the `parameters` of a scope. Custom messages keyed by these rules still apply there. A filter value or the `fields` of an action or of an instruction given as an object only gets the `list` message: its items are no longer checked. The other rules of a search key do not change, so custom messages keyed by them still apply.
- Laravel's lines `validation.max.array`, `validation.list`, `validation.distinct`, `validation.exists`, `validation.prohibited` and the type lines still apply. The package's own texts, such as the totals, the include depth, the include aliases, the not-writable text of `mutate` and the relation texts, are lines of `rest::validation`, see [Framework integration](#framework-integration). These texts name their field with `:attribute`: "The slug key of the mutate.0.attributes field is not writable on create." and "The search.includes.0.relation field is not a valid or allowed relation for this resource.".
- These limits are not the page sizes of a resource, which `limits()` returns.

Resource keys:

- `destroy`, `restore`, `forceDestroy` and the actions with the `Resources` target read `resources` the same way. `resources` is required and must be a list of keys typed like the resource's `ID` field.
- The keys are checked with one query per 1,000 keys, after authorization, and only when `resources` is validated: a `Precognition-Validate-Only` request that leaves `resources` out runs no key query.
- The query applies the `perimeterQuery()` of the resource and the global scopes of the model, with the trashed rows on `restore` and `forceDestroy`.
- The `ID` field sets the type of the keys, whatever the `$keyType` of the model. Integer keys are written into the query as integers, and other keys are bound as sent. UUID and ULID keys that differ only by case are the same key. A key of the `string` type is found only when the query returns it exactly as sent. An `ID` whose key type does not match the column, such as `keyType('string')` on an integer column, finds no key.
- A key that the query does not return gives a 422, "The selected resources.0 is invalid.":
  - on `destroy`, a key that `perimeterQuery()` or a global scope leaves out, a trashed key included. Before, it passed validation and was skipped;
  - on `restore` and `forceDestroy`, a key that does not exist or that `perimeterQuery()` leaves out. Before, a key that the query of the endpoint left out was skipped;
  - on an action with the `Resources` target, a key that `perimeterQuery()` leaves out. Before, it was skipped and `impacted` was lower.
- A repeated key gives "The resources.0 field has a duplicate value." on every copy, on `restore`, `forceDestroy` and the actions with the `Resources` target too. `destroy` already gave it. On every endpoint, two UUID or ULID keys that differ only by case are repeated.
- On `destroy`, a repeated value that is not a valid key gets its type message only. Before, it also got "has a duplicate value.".
- An object in place of a list gives "The resources field must be a list.", on every endpoint that takes keys.
- `destroy`, `restore` and `forceDestroy` accept at most `rest.limits.sizes.resources` keys: "The resources field must not have more than 1000 items." An action with the `Resources` target over its `$maxResources` gets only the error on `resources`. Before, every key was also checked.
- On an action with the `Resources` target, a key of the wrong type gives "The resources.0 field must be an integer." (or a string, a UUID or a ULID, by key type). Before, it gave "The selected resources.0 is invalid.", and a 500 on PostgreSQL.
- A custom message for `exists` or `distinct` on `resources.*` no longer applies, see "Limits" above.
- `OperateRequest::rules()`, and the `rules()` of `DestroyRequest`, `RestoreRequest` and `ForceDestroyRequest`, return rules on `resources.0`, `resources.1`, … instead of `resources.*`.
- On `destroy`, `restore` and `forceDestroy`, `perimeterQuery()` runs once, during validation, before the endpoint writes: the key query loads the models that the endpoint then deletes or restores, and its events receive them. Before, the query of the endpoint ran a second time to load the models. `$request->resource` is set in `rules()`.
- The deletion endpoints check their keys and load their models with one query per 1,000 keys, `select *` with the keys of `resources`. Before, they ran a second query to load the models.
- An action with the `Resources` target loads its models through the search query of the resource, limited to the parsed keys in the same way. Before, the `$keyType` of the model typed the keys of that load: with UUID keys on a model that keeps the default `int` key type, an action could act on other rows on MySQL, and failed on PostgreSQL. A queued or batched action loads its models again in the worker by key, typed by the `ID` field of the resource in the same way.
- `OperateRequest::operateRules()` and `targetKeys()` are removed. `$request->payload()->keys()` returns the parsed keys of an action with the `Resources` target, a `KeyList`, see "Requests" above. `payload()` throws a `LogicException` before the request passed validation, and `keys()` throws "The request has no resource keys." on an action with another target. An action with the `Resources` target reads them. `OperateRequest` no longer uses the `ParsesSearch` and `ParsesResourceKeys` traits, and keeps `keysQuery()`. Every package request records its validation pass in `passedValidation()`, so an override of `passedValidation()` must call the parent.
- `DestroyRequest`, `RestoreRequest` and `ForceDestroyRequest` have `payload(): KeyList` (`Lomkit\Rest\Validation\KeyList`) and `keysQuery(Resource $resource): Illuminate\Database\Eloquent\Builder`. The `keys` of a `KeyList` hold the parsed keys, and its `constrain()` method limits an Eloquent query to them. Its `rows()` method returns the models that the key query loaded, in the order of `resources`, on `destroy`, `restore` and `forceDestroy`. An action with the `Resources` target checks its keys without loading the models: there, `rows()` throws a `LogicException`. `payload()` throws a `LogicException` before the request passed validation. The request records its validation pass in `passedValidation()`, as every package request does, so an override of `passedValidation()` must call the parent.
- The `ValidatesResourceKeys` trait and the `destroyRules()`, `restoreRules()` and `forceDestroyRules()` methods are removed. Override `rules()` and call the parent instead. A `resources.*` rule added there runs on each key, next to the rules of the package, and does not replace them. It does not run when `resources` is over its limit or is not a list.
- The `key` of a mutation entry is typed by the `ID` field of its resource and checked in the same way, through the `perimeterQuery()` of its resource, see "Mutate payload" above. A repeated key is accepted there, and two forms of one UUID or ULID key that differ only by case are checked apart.

### Authorization

Each request now has one authorizer, which the resources of the request share: `$request->context()->authorizer()`, a `Lomkit\Rest\Authorization\Authorizer`.

Within a request:

- Each distinct check runs once. A check is an ability on a resource for a model, or for a model class, plus the related model of an attach or detach check. The policy runs on the first check, and the later checks of the request reuse its decision.
- `GateEvaluated` listeners and `Gate::after()` callbacks see one evaluation per distinct check per request, not one per call. A decision read from the cache between requests dispatches no `GateEvaluated` event either.
- After each write the package performs (mutate creates and updates, relation writes, destroy, restore and force destroy), the decisions on the written model are dropped, so a later check in the same request sees the new state. A row that a mutation names without writing it, such as the target of an `attach` or a `detach`, or an `update` that changes nothing, keeps its decisions; a row whose entry sends `relations` drops them once its relations are written. Before, every row that a mutation named dropped its decisions, and its policies ran again. If a hook of yours writes a model and a later check in the request depends on it, call `$request->context()->authorizer()->forget($model)` after the write.
- Policies run with `Gate::forUser($request->user())`, or with the authenticated user when the request has none. `Gate::before()` and `Gate::after()` callbacks receive that user.
- The authorizer belongs to one user. When the user or the default guard changes, for example in a test or a long-running process that reuses a resource, the next check starts a new authorizer for the current user, and the decisions of the previous user are not reused.

Checks before validation:

- Each request checks the abilities of its endpoint, then the resources its payload reaches, before it validates the payload and before any query. A denied check answers with the status of the policy's response, `403` by default, even when the payload is invalid: the `403` now comes before the `422`. This also applies to Precognition requests, with or without `Precognition-Validate-Only`, which answered `204` or `422` before.
- The `authorize()` method of a request still runs first. When it passes, the endpoint abilities and the reached resources must pass too.
- The endpoint abilities are `viewAny` for `details`, `search`, `mutate`, `destroy`, `restore` and `forceDestroy`, before the checks of each row and each creation: a user who cannot list a resource gets a `403` on its writes. To let such users write, return `[]` from `abilities()` for these endpoints, see below. `operate` is described under "Actions" below.
- To change them for one resource, override `abilities(Endpoint $endpoint): array` on the resource (`Lomkit\Rest\Http\Routing\Endpoint`), for example to require `deleteAny` on `Endpoint::Destroy`. The list replaces the default of the endpoint: a resource that returns `['export']` for `Endpoint::Search` no longer checks `viewAny` there, and its search runs without it. To add an ability, keep `viewAny` in the list, as in `['viewAny', 'export']`. `Endpoint::Operate` is the exception: its list adds to `viewAny`. A resource that already defines a method named `abilities()` must give it this signature.
- `details` checks `viewAny` before the resource's `describing()` event runs, so the event does not run for a user who cannot list the resource.
- Every resource the payload reaches needs `viewAny` on that resource: each level of an include (`team.replies` needs `viewAny` on the teams and on the replies), each level of an aggregate, each level of a filter on a relation, nested filters included, the relation of a relation group, each relation of a sort on a relation field (`author.last_name` needs `viewAny` on the authors), and a filter on a pivot column (`tags.pivot.position` needs `viewAny` on the tags). The same applies to the `search` of an action, and to the `response` block of a mutation, which also needs `viewAny` on the resource of the endpoint. A filter on a relation did not check the related resource before, and an include was checked only when the query returned rows.
- Each `create` in `mutate`, at the root or under a relation, needs `create` on the created resource. It is checked once per resource class and request, before validation, with the model class as its argument, as `Gate::inspect('create', Model::class)` does. Each created row is also checked with its draft, see "Row checks of `mutate`" below. A `create` policy method whose second parameter has no default fails on this first check: declare it `?Post $draft = null`. A creation under a relation that the package refuses, such as a `HasManyThrough` relation or a relation marked `prohibitedOnCreation()`, is checked before the `422` as well.

Row checks of `mutate`:

- Every row check of a mutation runs in one batch, inside its transaction, before `mutatingAll()` and the first write: no row is written, and no model event, observer, `mutatingAll()` event or `mutating()` hook runs, before a `403`. Before, each row was checked right before its own write, and the rows written before a denial ran their events and hooks.
- Each created row is checked with `create` and its draft: an unsaved model filled with the validated attributes of its entry (through the fields, without their `fillUsing()` callbacks) and with the keys that its owner relations and its parent relation set when these rows exist. A policy declares it as an optional parameter:

  ```php
  public function create(User $user, ?Post $draft = null): bool
  {
      return $draft === null || $draft->team_id === $user->team_id;
  }
  ```

  A `create(User $user)` method keeps working: Laravel passes the draft as an extra argument. The class-level `create` check of the request still runs first, so the policy is called once per resource class, then once per created row.
- Each updated row is checked with `update`, the stored row and a `Lomkit\Rest\Authorization\Changes` object of the values that the write sets: the validated attributes, and the keys that its relations set. `has($key)`, `get($key)` and `keys()` read it. `target($key)` gives the row that a foreign key column points to: the stored row, or the unsaved row of an entry that the request creates, filled with its attributes; `null` for a `detach`. A key that points to a created row is in the changes with a `null` value, like `associate()` sets it before that row is saved:

  ```php
  public function update(User $user, Post $post, ?Changes $changes = null): Response
  {
      $team = $changes?->target('team_id');

      return $team !== null && $team->getKey() !== $user->team_id
          ? Response::deny('Posts cannot move to another team.')
          : Response::allow();
  }
  ```

  When several entries write the same row, each later entry is checked against the row with the changes of the entries before it.
- A row that an entry names without writing it, the target of an `attach`, a `detach`, a `sync` or a `toggle` without attributes, is checked with `view`. A row moved by an entry under a `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` or `MorphMany` relation is checked with `update` and its new keys. Before, it was checked with `view`.
- The link of a relation is checked with the ability that the relation declares, on the policy of the parent row, with the parent and the related row:

  ```php
  BelongsToMany::make('tags', TagResource::class)
      ->abilities(attach: 'attachTag', detach: 'detachTag'),
  ```

  `attach` covers `create`, `update` and `attach` entries and the rows that `sync` and `toggle` attach; `detach` covers `detach` entries and the rows that `sync` and `toggle` detach. Without a declared ability, the link is checked with `update` on the parent row, with its changes; for a parent that the request creates, its `create` check covers it. `Gate::before()` applies to both. A declared ability that no policy method answers is denied. Before, the package called `attach{Model}` or `detach{Model}` of the parent policy, named after the related model, and allowed the link when the method was missing.
- A link that involves a row the request creates is checked once that row is saved, right before the link is written: the check of a declared ability may then run after earlier writes of the request, which a denial rolls back. When the created row's own insert writes the link, the check receives the row filled and not yet saved.
- `sync` and `toggle` compare the keys they send with the attached rows that the client can write, read through the `perimeterQuery()` of the related resource, before any write: `toggle` and a `sync` with `"without_detaching": true` read the rows of their keys, and a `sync` reads the attached rows of the parent row. A `sync` detaches at most `rest.limits.totals.entries` rows: one that would detach more answers a `422` on the `key` of the entry, such as `The mutate.0.relations.tags.0.key field leaves out more than 1000 attached rows, the most that a sync detaches.`, and writes nothing. Each row that they attach or detach is checked. A row outside this query, or one that a global scope such as `SoftDeletes` leaves out, stays attached. Before, `sync` detached every attached row the keys left out, and the checks ran after the pivot write.
- The policies see the rows as they were before the request: a policy that reads the database runs before the writes of the request.
- A denied check throws `AuthorizationDenied` with every denial of the batch, each with the path of its entry, the ability and the key of its row; a denied link names the key of the related row. The first denial in the order of the request gives the message and the status.

Actions:

- An unknown action answers `404` to a user allowed `viewAny` on the resource, and `403` to the others. So does an action that has no route, see [Routing](#routing).
- A known action checks, before validation and in this order: `viewAny` on the resource, the abilities that the resource's `abilities()` returns for `Endpoint::Operate` (none by default), then the abilities that the action's `abilities()` returns. These abilities add to `viewAny` and never replace it.
- `Action::abilities(): array` returns `['viewAny']` by default, for every action, whatever its target. An action that returns `['export']` checks `viewAny`, then `export`; listing `viewAny` as well, as in `['viewAny', 'export']`, checks the same abilities. An action that already defines a method named `abilities()` must give it this signature.
- An action whose `abilities()` returns `[]` runs without any of these checks: neither `viewAny` nor the resource's abilities for `Endpoint::Operate`, and the search of its models does not check `viewAny` on the resource either. Use it for an action that any user may run, guests included. The resources that its `search` reaches through includes, aggregates and filters on relations still need `viewAny`.
- `Action::entryAbilities()` returns the abilities that the route of the action checks: `[]` when `abilities()` returns `[]`, otherwise `viewAny`, the resource's abilities for `Endpoint::Operate`, then `abilities()`, each once. `Metric::entryAbilities()` does the same with `Endpoint::Metric`. Both are final: override `abilities()`. The details answer `authorized` from them.
- After these checks, an action that returns an ability from `authorizeEach()` checks it on each row, see [Actions](#actions).

Denials:

- A check made before validation (an endpoint ability or a reached resource), a row check of `destroy`, `restore` or `forceDestroy`, or a row check of an action, that is denied throws `Lomkit\Rest\Exceptions\AuthorizationDenied`, which extends Laravel's `Illuminate\Auth\Access\AuthorizationException`. It holds every denial of these checks, at most 50, as `Lomkit\Rest\Authorization\Denial` objects in `$exception->denials`, each with the path in the payload (`search.includes.0`, `mutate.1.relations.team`, `resources.1`, `search` for a row of an action's search, or an empty string for the endpoint), the ability, the resource class, the key of the model when the check is on a model, and the message.
- Its message, code and status are those of the first denial, in the order of the request's rules, or, for the rows of `destroy`, `restore` and `forceDestroy`, in the order of `resources`, and for the rows of an action, in the order the action reads them. The response body stays `{"message": ...}`, and a policy that returns `Response::denyAsNotFound()` still answers `404`.
- The row checks of `mutate` throw `AuthorizationDenied` too, with every denial of the request (see "Row checks of `mutate`"). Before, they threw Laravel's `AuthorizationException` with the first denial.
- `destroy`, `restore` and `forceDestroy` check `delete`, `restore` or `forceDelete` on every row before they write any row. A denied row gives a 403 that holds every denied row, at most 50, each under `resources.<index>` with the key of its row, and no hook of a row (`destroying()`, `restoring()`, `forceDestroying()` or the hook after the write), no write and no model event runs; `destroyingAll()`, `restoringAll()` and `forceDestroyingAll()` run after the checks, so a denied row runs no event. Before, the first denied row stopped the checks. The rows are checked, written and returned in the order of `resources`. Before, they came in the order that the database returned them, which differs between databases.
- To add the denials to the JSON body, register the renderer in `bootstrap/app.php`. It adds a `denials` list of `{path, ability, key, message}`, where `key` only appears for a model, to every `AuthorizationDenied` except a `404`, and leaves the other responses unchanged:

  ```php
  ->withExceptions(function (Exceptions $exceptions): void {
      $exceptions->render(new \Lomkit\Rest\Exceptions\DenialsRenderer);
  })
  ```
- `Authorizer::authorizeAll()` and `Authorizer::authorizeEach()` throw `AuthorizationDenied` with every denial. `authorizeEach()` checks each model through the `authorizedTo()` of the resource. Before, both threw Laravel's `AuthorizationException` with the first denial.

Checks the request did not plan:

- The queries still check `viewAny` on each resource they search, and `create` on each resource they create. A check that the request already made before validation is reused; another one is evaluated when the query runs, or, for the `viewAny` of each level of a search, when the search is planned.
- The resource of the endpoint is the exception: its endpoint abilities stand in for `viewAny`. When they leave `viewAny` out (by default for `mutate`, `destroy`, `restore` and `forceDestroy`, through an override of the resource's `abilities()`, or for an action whose `abilities()` returns `[]`), the queries do not check it on that resource, and strict mode does not report it. The other resources the queries search are checked, or reported, as above.
- With `authorizations.strict` set to `true` (`false` by default, see [Configuration](#configuration)), a check that the request did not make before validation throws `Lomkit\Rest\Exceptions\UnplannedCheckException` instead. Turn it on in your test suite to find a resource that the request reaches without checking it first.
- `Lomkit\Rest\Search\Plan\SearchPlanner` evaluates `viewAny` on each level it plans, when `paged()`, `all()` or `plan()` builds the plan, even an include level whose parents have no row. In strict mode, plan it first: `$resource->context()->authorizer()->plan([Check::onClass($resource, 'viewAny')])` (`Lomkit\Rest\Authorization\Check`).

Cache:

- A resource lists in `authorizationCache()` the abilities whose decisions are kept between requests, with the number of seconds to keep each one:

  ```php
  public function authorizationCache(): array
  {
      return ['viewAny' => 300, 'view' => 60];
  }
  ```

  The other abilities run the policy in each request. A resource that declares nothing keeps no decision. Before, when the cache was on, every ability but `create` of every resource was kept for `authorizations.cache.default` minutes.
- `cacheAuthorizationFor()` and `authorizations.cache.default` are removed. Move the duration to `authorizationCache()`, per ability, in seconds. A seconds value that is not an integer of 1 or more throws `Lomkit\Rest\Exceptions\InvalidResourceException` when a check first reads the declaration: "The resource [App\Rest\Resources\PostResource] caches the ability [view] in authorizationCache() without a valid duration. Give an integer number of seconds of 1 or more, for example ['view' => 300]."
- The resource of the check declares the ability: the resource of the endpoint or of the reached relation for `viewAny` and `create`, the resource of the row for its gates and its row checks, and the parent resource for the `attach` and `detach` abilities of a relation.
- A declared ability is read from the cache wherever it is checked: the gates of a response, the checks made before validation, the row checks of `mutate`, `destroy`, `restore` and `forceDestroy`, and the row checks of actions. A cached `delete` on a row lets `destroy` delete that row without calling the policy while the row keeps its `updated_at`.
- `create` can be declared: the check on the model class is kept, including the `authorized_to_create` gate. The check on each record that `mutate` creates is not kept, nor are the `update` checks of `mutate`, which carry the changes of their entry.
- Denials are kept like the other decisions, with their message and status.
- The decisions go to the store that `authorizations.cache.store` names, or to the default store. A store that is not defined throws "Cache store [name] is not defined." on the first check of a declared ability. When no resource declares an ability, the package calls no cache store.
- A decision is stored as an array of scalars (`allowed`, `message`, `code` and `status`), not as a `Response` object, so it reads back with any store, including the `file` and `database` stores with `cache.serializable_classes` set to `false`.
- The cache key holds the guard, the user class and key, the resource class, the ability, the class, key and `updated_at` of each model, the values of `authorizationCacheContext()`, and the stamps that `Rest::forgetAuthorizationsFor()` and `Rest::forgetAuthorizations()` renew. Entries written under the previous keys are not read anymore and expire on their own.
- A decision on a row is kept under the row's `updated_at`, so a change made through Eloquent is checked again in the next request. It is not kept when the model has no `updated_at` (`$timestamps = false`, a `null` value): the decisions on the model class, such as `viewAny` and `create`, are still kept. Add timestamps to a model to keep the decisions on its rows.
- It is not kept either when the row's `updated_at` is not before the second in which the request started: `timestamps()` keeps whole seconds, so two writes in one second leave the same `updated_at`. Such a row is checked again in the next request. In a test with a frozen clock, a row written at the frozen now never keeps a decision: give it an `updated_at` before that now (`'updated_at' => now()->subSecond()`), or travel in time after writing it (`$this->travel(1)->seconds()`) before the requests that should keep and reuse the decision. The servers that run your application and Eloquent must share the clock. A change made without Eloquent that leaves `updated_at` alone (`DB::table()->update()`, a trigger, a raw query) shows once the entry expires or the user is forgotten.
- A search selects the `updated_at` column of a level when the level asks a row gate that its resource keeps, so that the decision can be kept. The column is not rendered.
- A check on a row that the request wrote is neither read from nor written to the cache, so a write that rolls back leaves no decision behind.
- The kept decisions of a group of checks are read from the cache store in one call, and the decisions that the group evaluates are written in one call per number of seconds once the group is done. The gates of a response, at every level of its includes, are one group; the checks made before validation are two (the endpoint, then the resources it reaches); the row checks of `mutate`, `destroy`, `restore` and `forceDestroy` are one; the row checks of an action are one per chunk. `$request->context()->authorizer()->batch($checks, fn () => ...)` groups checks of your own the same way: it reads the kept decisions of `$checks`, a list of `Lomkit\Rest\Authorization\Check`, runs the closure, and writes what the closure evaluated when it returns or throws. An override of `authorizedTo()` still runs for each check.
- `authorizationCacheContext()` adds values of your own to the key of every decision that the resource keeps, for example the team of the user:

  ```php
  public function authorizationCacheContext(): array
  {
      return ['team' => $this->request()->user()?->current_team_id];
  }
  ```

  A value must be an integer, a string, a boolean or `null`. Another value throws `Lomkit\Rest\Exceptions\InvalidResourceException`: "The resource [App\Rest\Resources\PostResource] returns a value for the key [team] from authorizationCacheContext() that is not an integer, a string, a boolean or null. Give a scalar value, for example ['team' => 1]." A value that the context leaves out, such as a header, is not part of the key.
- With several tenants whose users share identifiers, such as a database per tenant or users shared between tenants, the key holds the user class and key but not the tenant: a decision kept for user #7 in one tenant is read for user #7 in another. Add the tenant to `authorizationCacheContext()` of the base resource of your application:

  ```php
  public function authorizationCacheContext(): array
  {
      return ['tenant' => tenant()?->getTenantKey()];
  }
  ```

  Or name in `authorizations.cache.store` a store that is already per tenant, such as a `database` store on the tenant connection or a Redis store with a prefix per tenant. The cache tags that the `CacheTenancyBootstrapper` of stancl/tenancy 3 adds do not reach this store: the package calls `store()` on the cache manager. The context also keys the metric results, `cacheScope('global')` included, see [Metrics](#metrics). `Rest::forgetAuthorizationsFor($user)` drops the decisions of the user in every tenant that shares the store.
- A model whose key is cast to an enum is keyed by the value of the enum. Checks on a model that is not saved yet, or whose key is not a string, an integer or an enum, are neither cached nor shared with another check of the request.
- `Rest::forgetAuthorizationsFor($user)` drops the kept decisions and the kept metric results of a user, on every guard and in every request that follows. Call it where your application changes what a policy or a `Gate::before()` callback reads about the user, such as a role or a team: the answers of `Gate::before()` and `Gate::after()` are kept like the policy's. It works on every cache store and writes even when `authorizations.cache.enabled` is `false`.
- `Rest::forgetAuthorizations()` drops the kept decisions and metric results of every user and of guests, for example after a deploy that changes a policy. Guests share one kept decision per guard.
- Otherwise a kept decision stays for the seconds of its ability: a change to a policy or to a `Gate::before()` callback shows once the entry expires.
- `Resource::getAuthorizationCacheKey()` is removed: the package builds the key.
- `isAuthorizationCacheEnabled()` and the `Lomkit\Rest\Concerns\Resource\DisableAuthorizationsCache` trait are removed. To turn the cache off for one resource, declare no ability in its `authorizationCache()`, or remove the override. When `authorizations.cache.enabled` is `false`, no resource uses the cache.
- A metric that declares `cacheFor()` keeps its result in the same store, under a key that holds the user (or, with `cacheScope('global')`, the SQL and bindings of `perimeterQuery()` instead), the resource, the metric and its settings, the `range`, `timezone` and `search` of the request, the values of `authorizationCacheContext()` and the same stamps, see [Metrics](#metrics).

Resource methods:

- The authorization methods declare native types. An override must declare compatible types:
  - `authorizeTo(string $ability, Model|string $model, array $arguments = []): void` and `authorizedTo(string $ability, Model|string $model, array $arguments = []): Response`, where `$arguments` holds the models and the `Changes` passed to the policy after the model;
  - `authorizeToAttach()`, `authorizedToAttach()`, `authorizeToDetach()`, `authorizedToDetach()`, `authorizeToPerformActionOnRelationship()` and `authorizedToPerformActionOnRelationship()` are removed: declare the ability of a link on its relation with `abilities(attach:, detach:)`.
- `authorizeTo()` calls `authorizedTo()`, so an override of `authorizedTo()` applies to the endpoints as well as to the gates. The checks made before validation, on the endpoint and on each reached resource, also go through the `authorizedTo()` of their resource. So do the row checks of `mutate`, `destroy`, `restore` and `forceDestroy`, which no longer call `authorizeTo()`: an override of `authorizeTo()` does not apply to them.
- `authorizedTo()` returns a new `Illuminate\Auth\Access\Response` built from the decision, with or without the cache. It keeps the result, the message and the status of the policy's response, and its code when the code is an integer or a string. It does not keep a code of another type, such as an enum or an object, or an instance of your own `Response` subclass.

Run `php artisan rest:check` in CI. Without arguments it checks every controller that a route uses, and it exits with 1 when a route has no authentication middleware, a model has no policy, a resource that the routes reach (through their relations too) does not override `perimeterQuery()`, so every row is visible to users who pass `viewAny`, or an action on the `Search` or `Resources` target returns null from `authorizeEach()`. Override `perimeterQuery()`, or mark a resource whose rows are meant for all these users, such as countries, with `#[Lomkit\Rest\Attributes\WithoutPerimeter]`. An action that only reads returns `'view'` from `authorizeEach()`.

### Responses

The package renders the rows of a response from the plan of the search: the `selects`, `gates`, `aggregates` and `includes` of `$request->payload()`, at every level.

- A custom `Response` class keeps `map(Model $model, array $responseModel): array` only. It receives each row of the page or of the list, and each record of a mutation, as the package rendered it, and returns the row to send. `modelToResponse()`, `buildGatesForModel()` and `requestArrayForRelation()` are removed.
- `Lomkit\Rest\Http\Response::resource()` is replaced by `plan(QueryPlan $plan)`, which takes the `Lomkit\Rest\Search\Plan\QueryPlan` of the rows. `responsable()` takes an `Illuminate\Contracts\Pagination\LengthAwarePaginator`, a `Collection` of models or one model. `plan()` and `responsable()` return the response.
- `rows(array $models): array` renders models with the plan of the response and `map()`, and keeps their keys. The records of a mutation use it, see [Writes](#writes). A `Response` subclass that already defines a method named `rows()` must give it this signature.
- `meta(array $meta): static` sets the keys that the response adds to its `meta`, after the `create` gate: a search page passes what `searchMeta()` returns, see [Search](#search). A `Response` subclass that already defines a method named `meta()` must give it this signature.
- `toResponse()` returns an `Illuminate\Http\JsonResponse`. A page holds `current_page`, `data`, `from`, `last_page`, `per_page`, `to`, `total` and `meta`, and a list or one model holds `data` and `meta`. The pages of a resource that sets `$maxTotal` add `total_capped` after `total`, see [Search](#search).
- `body()` returns the array that `toResponse()` encodes, see [Searching outside HTTP](#searching-outside-http). Change the rows with `map()`: a subclass that overrides `toResponse()` changes the endpoint response only. A `Response` subclass that already defines a method named `body()` must rename it.
- `meta` is always an object: `{}` when it holds nothing. The `pivot` of a row is an object too: `{}` when its relation returns no pivot field. Before, both were `[]` when empty.
- A row returns each field value in the type that the OpenAPI document gives it: a `Number` or `Integer` field turns a numeric string, such as the value of a `decimal:2` cast, into a number (`"25000.50"` becomes `25000.5`), and a `Json` field returns an empty array as `{}`. Other values, a non-numeric string or a list, are returned as they are. This covers the rows of a search, their includes and pivots, the records of a mutation and the values of `resolveUsing()`, and `map()` receives the converted values. Read these values as numbers and objects in your clients.
- A paginator that `paginate()` returns renders as a page when it implements `Illuminate\Contracts\Pagination\LengthAwarePaginator`, whatever its class. Before, only an `Illuminate\Pagination\LengthAwarePaginator` did.
- `Lomkit\Rest\Pagination\LengthAwarePaginator` declares native types: `__construct(array $items, int $total, int $perPage, int $currentPage, array $options = [], array $meta = [], ?bool $totalCapped = null)`. Its items are the rendered rows, and `toArray()` adds `total_capped` when `$totalCapped` is not `null`. The default `paginate()` of a resource that sets `$maxTotal` returns a `Lomkit\Rest\Pagination\CappedPaginator`, whose `totalCapped` fills it.
- The classes of `Lomkit\Rest\Http\Serialization` render the rows: `RowSerializer` renders the rows of one level of the plan with `RowFields`, `GateTable`, `RelationRenderer` and `PivotRenderer`, and `PageEnvelope` or `PlainEnvelope` wraps them. Each gate is still read through the `authorizedTo()` of the resource, except a write gate on a row that its endpoint does not reach, see "Gates" below.
- `RowFields` converts only the columns that a row returns: the casts, the accessors and the date format of the other attributes of the model no longer run when a row is rendered, and the appended attributes (`$appends`) never do, see [Selects, sorts and aggregates](#selects-sorts-and-aggregates).
- A row returns the relations that its search includes, and no other relation. A relation that the model loads by itself, through `$with`, a `with()` in a relation method, `perimeterQuery()`, a scope, an instruction or a hook, is still loaded, so the policies, the hooks and `map()` can read it, but the response no longer returns it: add it to `includes` to return it. The rows of `destroy`, `restore` and `forceDestroy` return no relation. A loaded relation that the resource does not declare no longer gives a 500. The `pivot` of a row reached through a `BelongsToMany`, `MorphToMany` or `MorphedByMany` include is still returned. Before, each loaded relation was returned with the selectable fields of its resource.

MorphTo includes:

- A `MorphTo` relation declares a list of targets: `MorphTo::make('labelable', [BookResource::class, ShelfResource::class])`. Each target is keyed by its morph type, the `getMorphClass()` of its model: the morph-map alias, or the class name without a map. A morph map is recommended; adding one to an existing app needs the stored types migrated (`UPDATE labels SET labelable_type = 'book' WHERE labelable_type = 'App\\Models\\Book'`), because a stored class name no longer matches. A declaration with one resource is the one-target case. `Relation::resource()` throws a `LogicException` on a relation with several targets: use `targets()` and `resourceOf()` of `Lomkit\Rest\Contracts\PolymorphicRelation`, which `MorphTo` implements. The model keeps one `morphTo()` method; relations declared per target through a `morphTo('<name>', ...)` with their own name keep working as one-target relations.
- Each row that a `MorphTo` include returns starts with its type, under the `@type` key: the type that the parent row stores, which is the morph-map alias of the model, or its class name without an alias. `morph.type_key` in `config/rest.php` renames the key. Each `MorphTo` include carries it, aliased or nested, and no other row does. A target resource that declares a field named like the key throws `Lomkit\Rest\Exceptions\InvalidResourceException` when a request resolves that target. For example, a label with the book it is attached to:

  ```json
  {"id": 1, "text": "classic", "labelable": {"@type": "book", "id": 1, "title": "Dune"}}
  ```

- The parent rows are grouped by the exact type that they store. A row whose type is not a target of the relation, or not a listed type, returns `null` for the include, and its type runs no query: the type of another model, a type that differs only by case, a class name stored before a morph map, or any other string. A row without a type or without a key returns `null` too. Before, the type of another model returned that model with the fields of the declared resource, a type that differs only by case returned the model, and a type that is not a class gave a 500.
- The targets of one type load with one query, which applies the search of the include: its filters, scopes, instructions, aggregates and includes, aliased ones included, and the `perimeterQuery()` of its resource. Before, a filter or an aggregate of a `MorphTo` include gave a 500, and an aliased include inside an aliased `MorphTo` include was left out.
- An include of a `MorphTo` with several targets sets its search for each type under `types`: `{"relation": "labelable", "types": {"book": {"selects": [{"field": "title"}]}, "shelf": {}}}`. A type block takes `selects`, `filters`, `scopes`, `includes`, `aggregates`, `instructions` and `gates`. Only the listed types load: a row of another type returns `null`, and the user needs `viewAny` on the listed types only. Without `types`, every target loads with its default fields, and the user needs `viewAny` on each of them, else a 403 before any query. The flat keys give a 422 there: `The search.includes.0.selects field is prohibited: this relation has several types. Set it for each type, under types.` With one target, the flat keys work as before, and `types` with its one type is accepted, but not both. A dotted include through a relation with several targets (`labelable.loan`) gives a 422; include `loan` in the type block instead. A dotted include that ends on it (`labels.labelable`) takes `types`.
- The query of the targets has no order and no limit. `sorts` and `limit` on a `MorphTo` include give a 422, see [Search](#search).
- A `MorphTo` include loads after the query of its rows, as an aliased include does, so it comes after the includes without an alias in the row.
- `Lomkit\Rest\Search\Plan\SearchPlanner` plans a `MorphTo` include, aliased or not, as a `Lomkit\Rest\Search\Plan\MorphToIncludeClause`, which holds a `QueryPlan` per type. `MorphToSerializer` renders its rows; it implements `Lomkit\Rest\Http\Serialization\RowRenderer`, as `RowSerializer` does. `Lomkit\Rest\Relations\MorphTo::columns()` returns the type and key columns of the relation, which the details read too.

Gates:

- Each answer of `gates` is an object that holds `allowed` and `message`: the message of the policy's response, or `null`. The `create` answer in `meta` has the same form. For example, a row with the `view` and `update` gates, when the policy denies the update with `Response::deny('Closed tickets are read-only.')`:

  ```json
  {"id": 2, "gates": {"authorized_to_view": {"allowed": true, "message": null}, "authorized_to_update": {"allowed": false, "message": "Closed tickets are read-only."}}}
  ```

  Before, each answer was `true` or `false` unless `gates.message.enabled` was `true`, and that format triggered a deprecation. `gates.message.enabled` and `Lomkit\Rest\Config\RestConfig::$gateMessages` are removed, see [Configuration](#configuration).
- A row whose `gates` hold no answer returns `{}`: with `"gates": []`, or with `create` alone, whose answer goes to `meta`. Before, it returned `[]`. A search without `gates` returns no `gates` key, and `meta` is `{}` without the `create` gate.
- `update`, `delete`, `restore` and `forceDelete` answer for the rows that their endpoint reaches. A row that `mutate`, `destroy`, `restore` or `forceDestroy` would refuse with a 422 answers `{"allowed": false, "message": null}`, and its policy is not called:
  - a row of a search engine page that `perimeterQuery()` leaves out. The page comes from the index, see [Search engines](#search-engines), so the package checks its rows against `perimeterQuery()`, with one query per page, or two when the page holds trashed rows and `gates` lists `restore` or `forceDelete`;
  - a trashed row, for `update` and `delete`, unless `perimeterQuery()` takes trashed rows in: `mutate` and `destroy` do not reach trashed rows. A search with `trashed` and one of these gates runs one more query.

  The other rows of a search, of its includes and the records of a mutation are read through `perimeterQuery()` and need no query. `view`, `create` and the gates that a resource declares answer the policy alone. Before, every gate answered the policy alone.
- The gates run `perimeterQuery()` with the request of the response: the search request, or the `mutate` request for the records of a mutation. When `perimeterQuery()` leaves a row out on one endpoint only, by checking `$this->request()->endpoint()`, a search still answers that endpoint's gate from the policy: put a condition that a gate must follow in the policy.
- `map()` receives the answers of a row as an object (`stdClass`) whose properties are the names of the answers: read `$responseModel['gates']->authorized_to_view['allowed']`. Before, it received an array.
- `gates` takes the abilities `view`, `create`, `update`, `delete`, `restore` and `forceDelete`, and the gates that the resource of its level declares (below), each once. `restore` and `forceDelete` are gates only when the model of the resource uses `Illuminate\Database\Eloquent\SoftDeletes`: remove them from the `gates` of a search on another resource, where they give the 422 of an unknown gate. `viewAny`, another name or a value that is not a string gives a 422 under its entry, `The selected search.gates.0 is invalid.`, and an ability listed twice gives `The search.gates.0 field has a duplicate value.` on each copy. Before, `viewAny` was accepted and never answered, a repeated ability was answered once, and another name gave the 422 on the whole list, `The selected search.gates is invalid.`
- `create` is accepted at the root of a search only, since its answer goes to `meta`. In an include, at any depth, it gives a 422 under its entry: `The search.includes.0.gates.0 field is prohibited.` Before, it was accepted and left out of the response.
- `gates` in an include whose resource turns its gates off, `isGatingEnabled()` returning `false`, gives a 422 under the key, in a `MorphTo` type block too: `The search.includes.0.gates field is prohibited: the included resource turns its gates off.` Before, it was accepted and returned no answers. Remove `gates` from such includes. At the root of a search, `gates` stays accepted and returns no answers.
- The search of an action checks `gates` the same way, and the action still returns no answer.
- A `gates` list has no size limit of its own: it holds each ability once at most, and its entries still count in `limits.totals.entries`. `limits.sizes.gates` and `Lomkit\Rest\Validation\ListSizes::$gates` are removed.
- `Lomkit\Rest\Search\SearchNode::$gates` and `Lomkit\Rest\Search\Plan\QueryPlan::$gates` hold `Lomkit\Rest\Search\GateAbility` objects instead of strings. A `GateAbility` holds an `ability`: a case of the `Lomkit\Rest\Authorization\Ability` enum, or the name of a declared gate (`new GateAbility('create')` holds `Ability::Create`). It gives the ability that the policy answers (`name()`), the default name of its answer (`key()`, such as `authorized_to_force_delete`) and whether its answer goes to `meta` (`isClassLevel()`). `Lomkit\Rest\Validation\Search\GatesParser` reads `gates` and accepts the gates of the `Lomkit\Rest\Search\GateVocabulary` that `$resource->definition()->gates()` returns.
- A resource declares more gates in `gates(): array`, which returns the names of policy methods:

  ```php
  public function gates(): array
  {
      return ['download'];
  }
  ```

  A search of that resource then accepts `download` in `gates`, at the root and in each include of that resource, and each row answers it under `authorized_to_download`, the name in snake case, from the `download()` method of the policy, which receives the user and the model. `gates.names` renames it like the other answers. A declared gate is answered on each row, never in `meta`. A policy without the method denies it, with a `null` message, as Laravel does: the package does not read the policies. Each answer goes through `authorizedTo()`, so the policy runs once per row and gate in a request.
- A declared name is the camelCase name of a policy method, listed once, other than `viewAny` and the six abilities above. Another value throws `Lomkit\Rest\Exceptions\InvalidResourceException` when the gates of the resource are first read: by the details, or by a search that lists `gates`. A resource that already defines a method named `gates()` must give it this signature.

### Selects, sorts and aggregates

A search reads each field through its declaration: `writeOnly()`, `selectable(false)`, `virtual()` and `resolveUsing()` decide what a row can return, and `sortable()` and `sortUsing()` decide how the field is sorted.

Loaded columns:

- A search loads only the columns that its rows need, at every level: the columns of the returned fields, the key of the model, the columns that a returned field lists in `requires()`, the columns that the resource lists in `alwaysSelect()`, and the keys that its includes need, on the parent row and on the related rows. Before, each query loaded every column (`select *`). The page of a text search run by a search engine and the records of a mutation (see [Writes](#writes)) load their columns the same way. The rows of an action, the rows of `destroy`, `restore` and `forceDestroy`, and the rows that a mutation looks up still load every column. The page of a search engine also loads the column that `getScoutKeyName()` names, which orders it: a `getScoutKey()` that reads another column needs that column in `alwaysSelect()`.
- A policy of the `gates`, a `resolveUsing()`, `map()` or `searched()` that reads a column that the search did not load throws `Lomkit\Rest\Exceptions\MissingColumnException`, which names the resource, the column and the model, and the search answers `500`. Before, it read `null`, so a gate could answer `allowed: true` on a row that the write endpoints refuse. The package turns on Eloquent's check of missing attributes around these calls only, at every level of the search and for the records of a mutation. A callback set with `Model::handleMissingAttributeViolationUsing()` runs instead of the exception, and the value that it returns is read. An observer, or an accessor read outside these calls, still gets `null`, or a `Illuminate\Database\Eloquent\MissingAttributeException` when the application calls `Model::preventAccessingMissingAttributes()`. List the column in `alwaysSelect()`, or in the `requires()` of the field whose value needs it, or set `search.select_columns` to `false` in `config/rest.php` to load every column again. For example, for a policy that reads the `status` of a ticket:

  ```php
  public function alwaysSelect(): array
  {
      return ['status'];
  }
  ```

- `alwaysSelect(): array` returns the columns of the table of the resource that its searches always load, without returning them. It returns `[]` by default. A resource that already defines a method named `alwaysSelect()` must give it this signature.
- A field that is not a column of the table, such as an accessor or an appended attribute, must be declared `virtual()`, with `resolveUsing()` to return its value: a field that is not virtual is loaded as a column, and the query fails when the table has no such column.
- The appended attributes of a model (`$appends`) are not evaluated on the rows of a response: an appended value is returned only through a field whose `resolveUsing()` reads it. Before, each appended attribute was evaluated on every row, and a field named like one returned its value.
- A relation that the model loads by itself, through `$with` or a `with()` in a scope, a global scope, an instruction or `perimeterQuery()`, still loads: the search adds the keys that it needs on the parent row. A scope or an instruction that calls `select()` keeps its columns, and the search adds its own. A `<table>.*` in that `select()`, alone or next to a subquery such as the count of `$withCount`, is replaced by the columns of the search: list in `alwaysSelect()` the other columns that the application reads. A global scope applies when the query runs, after the search has chosen its columns: a `select()` in a global scope replaces them. A scope that joins another table and reads its columns selects them itself.
- The columns are qualified with the table of the model, as in `"posts"."title"`. The fields of a row come in the order of `selects`, or in the order of `fields()` without `selects`. Before, they came in the order of the columns of the table, as they still do when `search.select_columns` is `false`.
- `Lomkit\Rest\Search\Plan\QueryPlan` holds the columns of its level in `$columns`, a `Lomkit\Rest\Search\Plan\Columns\ColumnSet`, or `null` when the level loads every column. `SearchPlanner` builds them with `ColumnSelection` and with `RelationKeys`, which reads the keys of each kind of Eloquent relation, and its constructor takes a `ColumnSelection` after the `RowSource`. `RowSource` and `KeySet` gain `columns(): array`, the columns that the row source reads on each row: a custom row source or key set adds it. `RestConfig` gains `$selectColumns`.

Selects and rows:

- `selects` accepts the selectable fields only. A field declared `writeOnly()` or `selectable(false)`, and a `virtual()` field without `resolveUsing()`, give a 422 under `search.selects.<i>.field`, as an undeclared field does. The `selects` of an include are checked against the fields of the related resource.
- Add `filterable()` and `sortable()` to each field declared `selectable(false)` that clients still filter, sort or aggregate with `min`, `max`, `avg` or `sum`: without them, such a field gives a 422 in `filters`, `sorts` and these aggregates. `count` and `exists` are unchanged.
- Without `selects`, a row holds the selectable fields of its resource only, at every level of the includes. A `writeOnly()` field is never returned, by any endpoint: declare `writeOnly()` on a field that clients may write but not read. A `virtual()` field is returned only when it declares `resolveUsing()`.
- `destroy`, `restore` and `forceDestroy` refuse `search`: an empty array is accepted, and any other `search` gives a 422 under `search`, "The search field is prohibited." for a value that is not empty and "The search field must be an array." for `null` or a blank string. No row is deleted or restored then. Their response holds the selectable fields of each row, without gates or aggregates.
- `resolveUsing(Closure $callback)` gives a field its value in a row. The callback receives the model of the row, and the response sends the value as the callback returns it: a `Json` field does not decode it. A `virtual()` field with `resolveUsing()` is selectable: `selects` accepts it, a row without `selects` returns it, at every include level, and its details say `"select": true`. A field that is not virtual can declare `resolveUsing()` too: the callback then gives its value instead of the column. In a row, the values of the callbacks come after the columns and the aggregates. The callback runs once for each returned row, so a query in it runs once per row. A `virtual()` field is still sorted and filtered only through `sortUsing()` and `filterUsing()`. `requires()` lists the columns that the callback reads: they load when the field is returned, see "Loaded columns" above.

```php
use Illuminate\Database\Eloquent\Model;

Text::make('display_name')
    ->virtual()
    ->requires(['first_name', 'last_name'])
    ->resolveUsing(fn (Model $author): string => $author->first_name.' '.$author->last_name),
```

Sorts:

- `sorts` accepts the sortable fields of the resource, a field of a to-one relation and the key of an aggregate, see below. A `Json` field, a field declared `sortable(false)` or `writeOnly()`, and a `virtual()` field without `sortUsing()` give a 422 under `search.sorts.<i>.field`. A field declared `selectable(false)` gives the same 422 unless it is declared `sortable()`, with or without `sortUsing()`. A text search that runs on a search engine sorts on the `sortable()` attributes of its `ScoutEngine`, see [Search engines](#search-engines).
- A field with `sortUsing()` is sorted by its callback instead of its column. The callback receives the Eloquent query of the resource, on an include as well, and the direction, `asc` or `desc`. A `virtual()` or `writeOnly()` field with `sortUsing()` is sortable.

  ```php
  use Illuminate\Contracts\Database\Eloquent\Builder;

  Text::make('full_name')
      ->virtual()
      ->sortUsing(fn (Builder $query, string $direction) => $query
          ->orderBy('last_name', $direction)
          ->orderBy('first_name', $direction)),
  ```

- The other fields are ordered by their column, qualified with the table of the model: `posts.views`.
- `direction` accepts the values of `Lomkit\Rest\Fields\SortDirection`, `asc` and `desc`. A sort without a direction is ascending.
- A sort can name a field of a to-one relation of the resource, `<relation>.<field>`: a `BelongsTo`, `HasOne`, `HasOneThrough`, `HasOneOfMany`, `MorphOne` or `MorphOneOfMany` relation. The field must be one that `max` accepts in an aggregate: sortable by its own column, neither `virtual()` nor `writeOnly()`, and not a `Boolean`. A `MorphTo` relation, a relation with several rows, a deeper path such as `author.posts.title` and any other field give a 422 under `search.sorts.<i>.field`, `The selected search.sorts.0.field is invalid.` The fields of a related resource are read only for a sort that names its relation. For example, the posts by the last name of their author:

  ```json
  {"search": {"sorts": [{"field": "author.last_name"}]}}
  ```

- The query orders by a subquery that reads the greatest value of the field among the related rows, so a `HasOne` relation with several rows sorts on the greatest one. The subquery applies the `perimeterQuery()` of the related resource and the global scopes of its model: a missing related row, a soft-deleted one, or one outside that `perimeterQuery()`, sorts as a null value. The database places null values as it does for a column: first in ascending order and last in descending order on SQLite and MySQL, last in ascending order and first in descending order on PostgreSQL.
- A sort can name the key of an aggregate of the same search, its `alias` or `<relation>_<type>_<field>`. The query orders by the subquery of the aggregate, which runs a second time for the order. A `min`, `max`, `avg` or `sum` without a row is a null value, as above. The key of an aggregate that the same level does not request, such as an aggregate of an include, gives the same 422. Only an aggregate over a relation to many sorts, with no field or on a field that is not a key: the key of the related model, an `ID` field, or a column that relates rows, such as the foreign key of the relation or of a relation of the related resource. The key of another aggregate, its `alias` included, gives the same 422, such as `author_count` on a `BelongsTo` relation, `posts_max_id` or `posts_sum_author_id`; the aggregate itself is still accepted in `aggregates`. Before, these keys sorted. For example, the authors with the most posts first:

  ```json
  {"search": {"aggregates": [{"relation": "posts", "type": "count"}], "sorts": [{"field": "posts_count", "direction": "desc"}]}}
  ```

- These sorts work at every level that accepts sorts, and within the `limit` of an include. Each one adds a subquery to the order of the query: index the columns that relate the rows. A text search that runs on a search engine still sorts on the `sortable()` attributes of its `ScoutEngine` only: a relation path or an aggregate key gives the same 422 there.
- A sort whose field names a relation needs `viewAny` on each relation of its path, checked before validation as for a filter: a denied check answers 403 under `search.sorts.<i>`, even for a sort that validation would then refuse. `aggregates` are read before `sorts` and `selects`, so the errors of `aggregates` come first in a 422.
- `Builder::sort()` and `applySorts()` are removed. Each sort of the search is a `SortClause` built from its `FieldSort`, which calls `Field::sort()`, a `RelationSortClause` built from its `RelationSort`, an `AggregateSortClause` that orders through the `AggregateClause` of its `AggregateSort` (`AggregateClause::order()`), or the relevance order (`RelevanceClause`) for `@relevance`. `Lomkit\Rest\Search\Plan\RowSource::clauses()` takes the `AggregateClause`s of the level as a third argument.
- `defaultOrderBy()` still orders by the columns it names. The default `Resource::defaultOrderBy()` returns the key of the model in descending order, `[static::newModel()->getKeyName() => 'desc']`, instead of `['id' => 'desc']`: a search without `sorts` on a model whose key is not `id`, such as `code`, now works instead of failing on an unknown `id` column. Each column goes through the model's `qualifyColumn()`: a column that names its table, such as `posts.views`, works. Before, the table was prefixed again.

Aggregates:

- `type` accepts the values of `Lomkit\Rest\Fields\AggregateFunction`: `count`, `min`, `max`, `avg`, `sum` and `exists`. When `type` is missing or unknown, only `type` gets an error.
- `min` and `max` accept a field of the related resource that is sortable by its own column (`Field::isSortableByColumn()`): sortable by default or declared `sortable()`, and neither `virtual()` nor `writeOnly()`. A field declared `selectable(false)` counts only when it is declared `sortable()`. `sortUsing()` does not count, because the aggregate reads the column. A `Json` field that is not declared `sortable()`, a field declared `sortable(false)`, `virtual()` or `writeOnly()`, and an undeclared field give a 422 under `search.aggregates.<i>.field`, with or without `sortUsing()`.
- `min` and `max` refuse a `Boolean` field, and an app type that extends `Boolean`, with the same 422, on every database.
- `min` and `max` accept an `ID` field with UUID keys (a model using `HasUuids`, or `keyType('uuid')`) on every database, and return the same string on each of them. On PostgreSQL the aggregate reads the key as text, which keeps the order of the UUIDs.
- `avg` and `sum` also need a `Number` field: `Number`, `Integer`, or an app type that extends `Number`. Like `min` and `max`, they need a field sortable by its own column, so a field declared `selectable(false)` needs `sortable()` there too. Another field, such as a `Text`, `Date`, `Boolean` or `ID` field, or an app type that extends `Field` directly, gives a 422. To average or sum the values of an app type, make it extend `Number`.
- `count` and `exists` still refuse a `field` with a value. `Builder::aggregate()` is removed: `AggregateClause::of(AggregateNode $node, Clause $constraint, int $position)` applies the aggregate at `$position` in its search. An `AggregateNode` lists in `$through` the relations of its path before the last one. `AggregateClause` applies a node without them through `Lomkit\Rest\Query\RelationAggregate` and a node with them through `Lomkit\Rest\Query\NestedAggregate`, the two implementations of `Lomkit\Rest\Query\AggregateQuery`. The query selects each value under a name of its own, and the response returns it under the `AggregateKey` of the node: the `alias`, or `<relation>_<type>_<field>` with the name of the field in lower case. Before, the value of a field whose name has capital letters was missing from the response, and `count` or `exists` sent with `"field": []` gave a 500.
- The models of the rows no longer hold the value of an aggregate under its key, in a search as in the search of an action: they keep their own columns. Read the value in the row that `map()` receives, under its key. The `$visible` and `$hidden` of the model still apply to that key, but the casts and accessors that the model declares under it no longer apply to the value: change the value in `map()`. An alias of up to 255 characters is returned on every database. Before, PostgreSQL dropped the value of an alias of more than 63 characters.
- `alias` must look like an identifier, `^[A-Za-z_][A-Za-z0-9_]*$`, of at most 255 characters. Another string gives a 422 under `search.aggregates.<i>.alias`, such as `The search.aggregates.0.alias field format is invalid.` Before, an alias with a dot or a space gave a 500.
- Each key of a row names one value. The key of an aggregate, its `alias` or `<relation>_<type>_<field>`, must differ from the name of each field of the resource, `writeOnly()` and `virtual()` fields included, from the name of each relation, from the key of each include of the same search, from the key of each other aggregate of the same search, and from the gates key. Otherwise the aggregate gets a 422 under `search.aggregates.<i>.alias`: `The search.aggregates.0.alias conflicts with a field of this resource.`, `... conflicts with a relation of this resource.`, `... is already used by an include.`, `... is already used by another aggregate.` or `... is reserved.` An aggregate without `alias` gets `The search.aggregates.0.alias field is required, because the key posts_count is already used.` The include it clashes with gets a 422 too, under `search.includes.<i>.alias`.
- `relation` names a relation of the resource or a path of relations, such as `tickets.tags`. The aggregate reads the rows at the end of the path, and counts each of them once, however many rows of the levels before it lead to it. The `perimeterQuery()` of the resource of each level and the global scopes of its model apply: a row that a level leaves out leads to nothing. A `HasOne`, `MorphOne` or `HasOneThrough` level leads to every row that it relates, as in a filter on a relation; its of-many form leads to its one row. The intermediate table of a `HasOneThrough` or `HasManyThrough` relation is not a level. `filters` apply to the rows at the end of the path, with the fields of their resource. A path has at most `rest.limits.depths.includes` relations, counted from the level of the aggregate: a longer path gives a 422 under `search.aggregates.<i>.relation`, `The search.aggregates.0.relation field goes deeper than the limit of 3 include levels.` The user needs `viewAny` on the resource of each relation of the path, checked before validation. The key joins the relations of the path: `<relation>_<relation>_<type>_<field>`, such as `tickets_tags_count`, and a sort can name it. Before, a path gave a 500. For example, the tags of the tickets of each team:

  ```json
  {"search": {"aggregates": [{"relation": "tickets.tags", "type": "count"}]}}
  ```

- An aggregate whose `relation` is a `MorphTo` relation, or a path that ends on one, gives a 422 under `search.aggregates.<i>.relation`: `The search.aggregates.0.relation field cannot be a MorphTo relation.` Before, it gave a 500. With several targets, the user needs `viewAny` on each of them before the 422. A path that goes through a `MorphTo` relation gives `The search.aggregates.0.relation field cannot go through a MorphTo relation.`, or, through a relation with several targets, `The search.aggregates.0.relation field is not a valid or allowed relation for this resource.` Aggregate a relation of the target inside the include instead:

  ```json
  {"search": {"includes": [{"relation": "labelable", "types": {"book": {"aggregates": [{"relation": "labels", "type": "count"}]}}}]}}
  ```

Include aliases:

- An include `alias` is still checked against the name of every field of the resource, `writeOnly()` and `virtual()` fields included. Its messages start with the key instead of `The alias`, for example `The search.includes.0.alias conflicts with a field of this resource.`
- An include `alias` is also checked against the keys of the aggregates of the same search, and against the key of each include without alias, the name of its relation in snake case (`featured_products` for `featuredProducts`): `The search.includes.0.alias is already used by an aggregate.` and `The search.includes.1.alias is already used by another include.` An include without alias whose key is the name of a field of the resource, `writeOnly()` and `virtual()` fields included, a reserved key or the key of an aggregate gets `The search.includes.0.alias field is required, because the key posts is already used.` Before, such an include replaced the field in the row.
- Inside a `MorphTo` include, the type key, `morph.type_key`, is reserved as the gates key is: an include or aggregate `alias` of that name gets `The search.includes.0.aggregates.0.alias is reserved.` `Relation::reservedKeys(): array` returns the keys that a relation adds to each row it loads: the type key for a `MorphTo`, the pivot key for a `BelongsToMany`, `MorphToMany` or `MorphedByMany`, none for the other relations.
- Inside a `BelongsToMany`, `MorphToMany` or `MorphedByMany` include, the pivot key of the relation, `pivot` or the name given to `as()` in snake case, is reserved the same way. Before, an aggregate of that name was replaced by the pivot, and an include of that name gave a 500. A field of the related resource named like it is still replaced by the pivot.
- The classes of `Lomkit\Rest\Rules\Search`, `SearchIncludeAlias` included, and `Lomkit\Rest\Rules\Concerns\ReachesRelations` are removed. A search can no longer be built from rule nodes, and `Search::nested()` is gone. The search payload is read by the package's search parser, see [Validation engine](#validation-engine).

Scramble:

- The search body documents under `sorts` the sortable fields, the fields of the to-one relations (`author.last_name`) and the default key of each aggregate that sorts (`comments_count`), the selectable fields under `selects`, the values of `SortDirection`, and under `aggregates` the functions of `AggregateFunction` with the fields that each one takes.

### Filters

A filter reads its field through the field's declaration: the field decides whether it can be filtered, which operators it accepts and how its value is validated.

```php
use Illuminate\Contracts\Database\Eloquent\Builder;

Integer::make('views'),                            // =, !=, >, >=, <, <=, between, not between, in, not in
Text::make('summary')->nullable(),                 // the Text operators, plus is null and is not null
Text::make('title')->filterable(['=', 'like']),    // = and like only
Text::make('slug')->filterable(false),             // refused in filters
Text::make('full_name')
    ->virtual()
    ->filterable(['=', 'like'])
    ->filterUsing(fn (Builder $query, string $operator, mixed $value) => $query
        ->where('first_name', $operator, $value)
        ->orWhere('last_name', $operator, $value)),
```

Fields:

- `filters` accepts the filterable fields only. A `Json` field, a field declared `filterable(false)`, and a `virtual()` or `writeOnly()` field without `filterUsing()` give a 422 under `search.filters.<i>.field`, as an undeclared field does. A field declared `selectable(false)` gives the same 422 unless it is declared `filterable()`, with or without `filterUsing()`. The message changes for both: `The selected search.filters.0.field is invalid.` instead of `The 'field' field is not valid.`
- A dotted path is checked on the resource at its end: `author.first_name` needs a filterable `first_name` field on the resource of the `author` relation. A `pivot` segment is accepted only after a `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation and right before the last segment, which must be a filterable pivot field of that relation: `tags.pivot.weight`. The filters of includes and aggregates are checked on the related resource the same way.
- A field with `filterUsing()` is filtered by its callback instead of its column, also at the end of a relation path: `author.full_name` runs the callback of `full_name` on the query of the authors. The callback receives the Eloquent query, the operator as a string and the value as sent. It can also be an object that implements `Lomkit\Rest\Contracts\Filter`. A `virtual()` or `writeOnly()` field with `filterUsing()` is filterable. The conditions of the callback stay in their own group, so an `orWhere()` in it does not leave the filter.
- The other fields are compared on their column, qualified with the table of the model, or with the pivot table of the relation for a pivot field, morph pivot tables and the table of a pivot class included.

Operators:

- The operators depend on the type of the field:

  | Field | Operators |
  | --- | --- |
  | `ID`, `Enum` | `=`, `!=`, `in`, `not in` |
  | `Text` | `=`, `!=`, `like`, `not like`, `ilike`, `not ilike`, `in`, `not in` |
  | `Number`, `Integer` | `=`, `!=`, `>`, `>=`, `<`, `<=`, `between`, `not between`, `in`, `not in` |
  | `Boolean` | `=`, `!=` |
  | `Date`, `DateTime` | `=`, `!=`, `>`, `>=`, `<`, `<=`, `between`, `not between` |
  | `Json` | none |

- `is null` and `is not null` exist only on `nullable()` fields, which add them to the operators of their type.
- `ilike`, `not ilike`, `between`, `not between`, `is null` and `is not null` are new. The operators are the cases of `Lomkit\Rest\Fields\Filtering\FilterOperator`.
- `filterable([...])` narrows the operators of a field to the listed ones. Each one must be an operator of the field: `Boolean::make('featured')->filterable(['>'])` throws `Lomkit\Rest\Exceptions\InvalidFieldException` when the operators of the field are read.
- An operator that the field does not accept gives a 422 under `search.filters.<i>.operator`: `The selected search.filters.0.operator is invalid.` Before, every field accepted `=`, `!=`, `>`, `>=`, `<`, `<=`, `like`, `not like`, `in` and `not in`.
- A filter without `operator` still compares with `=`. On a field that does not accept `=`, such as `filterable(['like'])`, `operator` is required.

Values:

- The value is validated for the operator and the type of the field, under `search.filters.<i>.value`, or `search.filters.<i>.value.<n>` for an entry of a list:
  - `=`, `!=`, `>`, `>=`, `<` and `<=` need a value of the field's type: a string for `Text`, an integer for `Integer`, a number for `Number`, a boolean for `Boolean`, a date for `Date` and `DateTime`, a value of the enum for `Enum`, and a key of the model's key type for `ID`.
  - `like`, `not like`, `ilike` and `not ilike` need a string of at most `limits.lengths.patterns` characters, see [Validation engine](#validation-engine).
  - `in` and `not in` need a list of at least one value, and `between` and `not between` a list of exactly two values, each of the field's type.
  - A string value, or a string in a list, has at most `limits.lengths.values` characters, see [Validation engine](#validation-engine).
  - `is null` and `is not null` refuse a value.
- `=` and `!=` with `null` give a 422 under `search.filters.<i>.value`. Before, `=` with `null` matched the rows without a value, and `!=` with `null` the rows with one. Use `is null` or `is not null` on a nullable field instead: `{"field": "summary", "operator": "is null"}`.
- A `Date` value is compared as the start of its day, and a `Date` or `DateTime` value is written in the date format of the model before the comparison. A `DateTime` value with an offset is first converted to `config('app.timezone')`.

Relations:

- A filter on a relation path (`author.first_name`, `author.tags.name`) matches the rows that have a related row matching the filter, as before, and applies the `perimeterQuery()` of the resource of each relation of the path, each in its own group: `author.tags.name` matches a post only through an author and a tag that the `perimeterQuery()` of their resources keep. Before, only the resource at the end of the path applied it, so a filter could match through a related row that `perimeterQuery()` hid. Each `perimeterQuery()` runs in its own group: an `orWhere()` in it no longer makes the filter match related rows outside the filter.
- `type` and `nested` work the same on relation paths and on fields: a filter with the `or` type is combined with the previous one by `or`, and the filters of a `nested` group stay inside that group.
- A filter through a `MorphTo` relation, such as `labelable.title`, reads the field on the resource that the relation declares, and only matches the rows whose morph type is the model of that resource and that its `perimeterQuery()` keeps. Rows of another type never match, and a stored type that is not a model class no longer gives an error. The relation can be anywhere in the path, as in `labels.labelable.title` or `labelable.loan.borrower`, and the `perimeterQuery()` of the resource it declares applies there too, in its own group. With several targets, a dotted filter through the relation gives a 422 (`The selected search.filters.0.field is invalid.`): use a relation group with `types`.
- An include or an aggregate whose `relation` ends with a `pivot` segment, such as `tags.pivot`, gives a 422 under its `relation` key. Before, it passed validation and failed when the query ran. `$resource->definition()->relation('tags.pivot')` returns `null`.

Relation groups:

- A filter that holds `relation` is a relation group. `{"relation": "posts", "exists": false, "nested": [{"field": "status", "value": "draft"}]}` keeps the records that have no post in draft. Its keys are `relation`, `exists`, `type` and `nested`, and `types` on a `MorphTo`.
- With `exists` `true`, the default, the group keeps the records that have at least one related record that matches every filter of `nested`. With `exists` `false`, it keeps the records that have no such related record. Without `nested`, or with an empty list, any related record counts.
- A group applies all its filters to the same related record. `{"relation": "posts", "nested": [{"field": "status", "value": "published"}, {"field": "featured", "value": true}]}` keeps the records that have one post that is both published and featured. Two dotted filters, `posts.status` and `posts.featured`, can match two different posts. A dotted filter keeps its meaning: `{"field": "posts.status", "operator": "!=", "value": "draft"}` keeps the records that have a post that is not a draft.
- The filters of `nested` take the fields of the related resource, with their operators and values, `type`, groups, relation paths and relation groups. The `perimeterQuery()` of the related resource applies to the related records, in its own group. `type` combines the group with the previous filter, as for any filter.
- `relation` names one relation of the resource. Another name, or a dotted path such as `posts.comments`, gives "The selected search.filters.0.relation is invalid.". A `null` `relation` gives "The search.filters.0.relation field is required.", and a value that is not a string also gives "The search.filters.0.relation field must be a string.". To filter on a relation of the related resource, use a relation path in `nested`, such as `{"relation": "posts", "nested": [{"field": "comments.body", "value": "Thanks"}]}`. A relation group in `nested` holds filters when `rest.limits.depths.filters` is 2 or more.
- `exists` is `true` or `false`. Another value, `1`, `0` and `null` included, gives "The search.filters.0.exists field must be true or false.".
- `field`, `operator`, `value` or another key next to `relation` gives a 422 on that key: "The search.filters.0.field field is prohibited.". `exists` on a filter without `relation` gives the same 422.
- On a `MorphTo`, the group takes `types`, one list of filters for each type: `{"relation": "labelable", "types": {"book": [{"field": "title", "value": "Dune"}], "shelf": []}}` keeps the rows whose target is a book titled Dune or any shelf. An empty list means any target of that type. Without `types`, any target of a declared type counts. Each type applies its fields and its `perimeterQuery()`, and needs `viewAny`. With several targets, `nested` gives a 422; with one target, `nested` works as before, but not together with `types`. With `exists` `false`, the group keeps the rows of other types, of a type that is not a target and without a type.
- On a `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation, `nested` takes the fields of the related resource. A pivot field there, such as `pivot.position`, gives a 422. Filter it with a path from the resource that declares the relation, such as `tags.pivot.position`.
- The filters of includes and aggregates and the search of an action accept relation groups. A text search run by a search engine does not, see [Search engines](#search-engines).

Text search:

- With `Contains` and `FullText`, `search.filters` follow the rules above next to the text. A text search that runs on a search engine accepts the filters of its `ScoutEngine` declaration, see [Search engines](#search-engines). The filters of includes and aggregates always follow the rules above.

Database differences:

- `like` and `not like` follow the database: they are case-sensitive on PostgreSQL, follow the collation of the column on MySQL (case-insensitive on the default `_ci` collations), and ignore the case of ASCII letters only on SQLite.
- `ilike` and `not ilike` ignore case. PostgreSQL runs `ilike`, and MySQL and SQLite run `like`: on MySQL, `ilike` stays case-sensitive on a column with a binary or case-sensitive collation, and on SQLite it ignores the case of ASCII letters only.

Query builder and custom relations:

- `Builder::filter()` and `applyFilters()` are removed. `FilterGroupClause::of()` applies the filters of a search as one group of clauses (a `FieldConditionClause`, a `RelationConditionClause`, a `RelationGroupClause` or a `MorphGroupClause` per filter), which call `Field::filter()`. A relation group uses `has()` on the Eloquent relation of that name, with `<` when `exists` is `false`. On a `MorphTo`, a `MorphGroupClause` uses one `hasMorph()` on the models of the listed types, inside `whereNot()` when `exists` is `false`, and the rows without a type are kept.
- `Relation::filter()` and the `Lomkit\Rest\Contracts\RelationResource` interface are removed. Remove `implements RelationResource` from your custom relations: an override of `filter()` is no longer called, and a filter through the relation uses `has()` on the Eloquent relation of the same name.
- `Resource::isNestedField()`, the `Lomkit\Rest\Rules\Resource\ResourceFieldOrNested` rule and the `relation_without_pivot()` helper are removed, with no public replacement: filters, includes and aggregates validate their dotted paths themselves.
- The package no longer autoloads a file of global functions.

Scramble:

- The `filters` of the search body document one condition per filterable field, with the operators of that field and the value that each operator takes, see [OpenAPI documentation](#openapi-documentation).

### Writes

A mutation writes each attribute through its field: the field decides whether the operation can write it, which rules validate it and how the model is filled.

```php
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

ID::make('id'),                                    // refused on create and update
ID::make('uuid')->creatable(),                     // a key that clients send on create
Text::make('title')
    ->rules('max:255')
    ->creationRules('required'),
Number::make('rating')->nullable(),                // a number or null
DateTime::make('created_at')->readonly(),          // refused on create and update
Text::make('slug')->updatable(false),              // written on create only
Text::make('api_token')->writeOnly(),              // written, never returned
Text::make('full_name')
    ->virtual()
    ->fillUsing(function (Model $author, mixed $value): void {
        $author->forceFill([
            'first_name' => Str::before((string) $value, ' '),
            'last_name' => Str::after((string) $value, ' '),
        ]);
    }),
```

Attributes:

- `attributes` accepts only the fields that the operation can write: the creatable fields on `create`, and the updatable fields on `update`, `sync` and `toggle`. A field is creatable and updatable by default. `ID` fields and fields declared `readonly()` are refused: declare `->creatable()` on a key that clients send, such as a UUID. `creatable(false)` and `updatable(false)` refuse a field on one operation. A `writeOnly()` field is accepted.
- A `virtual()` field is refused unless it declares `fillUsing()`. The callback receives the model and the value and fills the model. It runs after the other fields of the entry are filled.
- An attribute that the operation cannot write gives a 422 under the `attributes` key of the entry, as an undeclared attribute did. The message changes for both: `The created_at key of the mutate.0.attributes field is not writable on create.` On `sync` and `toggle`, it ends with `on update.` Precognition responses change the same way.
- The model is filled with the writable fields of the operation only, field by field, after the `mutating()` hook. An entry that writes no attribute, the target of an `attach`, a `detach`, a `sync` or a `toggle` without attributes, is not saved: only its link is written (the pivot row, or the foreign key of a child, saved with its model events). It runs no `mutating()` or `mutated()` hook unless its own `relations` change, as in `{"operation": "attach", "key": 7, "relations": {"tags": [{"operation": "attach", "key": [3]}]}}`, where the hooks of its resource run for row 7. Before, the row was saved, its `saving` and `saved` events fired and the hooks of its resource ran.

Rules:

- The rules of each writable field validate its attribute: the base rule of its type, `nullable`, `rules()`, and `creationRules()` on `create` or `updateRules()` on `update`, `sync` and `toggle`. The base rule now applies to mutations: `null` is refused unless the field is `nullable()`, and an array is refused except on a `Json` field. For example, a `Text` field needs a string, an `Integer` field an integer, an `Enum` field a value of its enum, and a `Date` or `DateTime` field a date.
- The resource rules still apply, for rules that compare attributes and for nested keys such as `metadata.source`. Each key gets one list: the field rules, then `createRules()` or `updateRules()`, then `rules()`. Pipe strings are split before the merge, so `'string|min:3'` in `rules()` and `'required'` in `createRules()` give `['required', 'string', 'min:3']`. Before, the resource rules were merged with `array_merge_recursive()`, which left a pipe string unsplit next to another rule of the same key. `rules()`, `createRules()` and `updateRules()` are read once per request, and the entries share the rule objects they return, see "Custom rules" in [Validation engine](#validation-engine).
- A rule that names another attribute, such as `required_if:featured,true` or `after_or_equal:published_on`, compares with that attribute in the same entry, `mutate.0.attributes.featured`, when the resource declares a field of that name. Before, it read the key of that name at the root of the payload. A `Rule::when()` condition receives the attributes of its entry. A rule that depends on the record of the entry, such as `Rule::unique()->ignore()`, is built in `Contextual::rule()`, see "Custom rules" in [Validation engine](#validation-engine).

Rows that a write reaches:

- A resource has one perimeter, `perimeterQuery()`: the rows that exist for the client. Searches and actions read through it, at every level of a relation path, except the rows that a search engine returns for a text search (see [Search engines](#search-engines)), and so do the keys of `mutate`, at the root and under relations, each in the resource of its row, and the keys of `destroy`, `restore` and `forceDestroy`. A key outside it gives a 422, with the message of a key that does not exist. Before, each write endpoint read its keys through its own hook, `mutateQuery()`, `destroyQuery()`, `restoreQuery()` or `forceDeleteQuery()`, and a client could change or delete a row that its searches did not return.
- The write hooks are removed. Move the condition of each override:
  - to the policy when the client may see the row but not change it, such as a locked row or a row of another owner: `update`, `delete`, `restore` or `forceDelete` refuses the row with a 403, see [Authorization](#authorization);
  - to `perimeterQuery()` when the row must not exist for the client on that endpoint: `perimeterQuery()` reads the request of the endpoint with `$this->request()`, so branch on it. The row then gives a 422 on that endpoint only. For example, to let `mutate` reach rows that the other endpoints leave out:

  ```php
  public function perimeterQuery(Builder $query): Builder
  {
      if ($this->request()->endpoint() === Endpoint::Mutate) {
          return $query;
      }

      return $query->where('published', true);
  }
  ```

  A `perimeterQuery()` that reads data of a search request checks `$this->request()->endpoint()` before it reads them.
- A created row is not checked against `perimeterQuery()`: it is written, and its record in `records` is `null` when `perimeterQuery()` leaves it out.

Nested writes:

- The keys that the parent relation sets win over the attributes of the same name. On `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` and `MorphMany`, the entry gets the key of the parent, and on the morph relations its morph type, also when the entry sends its own `BelongsTo` or `MorphTo` relation to another parent. On `BelongsTo` and `MorphTo`, the foreign key and the morph type that the relation sets win over the attributes of the entry. They are read after the `mutating()` hook, so a key that the hook sets on such a relation, for example with `associate()`, is the one written. Before, an attribute such as `category_id` replaced them.
- The rows that a mutation names are read once, by the key check, during validation. Before, each entry read its row again when it was written, outside the key check:
  - the hooks and the policies see a row as validation read it. Each entry that names the row writes the same model instance, in the order of the entries, so it sees what the entries before it saved, and `wasChanged()` answers for its own write. A relation already loaded on that instance stays loaded;
  - an entry nested under the relations of an entry that names the same row writes that same instance: the outer entry then compares its attributes with what the nested entry saved;
  - a `perimeterQuery()` that takes in rows that the global scopes of the model leave out, such as with `withTrashed()`, also applies to the write: the row is written. Before, its key was accepted and the write answered 404;
  - a row that another request deletes between the validation and the write is not written, and the mutation answers 200. Before, it answered 404;
  - a `with()` in `perimeterQuery()` loads its relations once for the rows of the key check.

  `sync` and `toggle` read the attached rows of each parent row before any write, see "Row checks of `mutate`" in [Authorization](#authorization).
- An `update` or a `detach` under a `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` or `MorphMany` relation reaches only a row of the parent: a row whose foreign key, and morph type on the morph relations, names the parent. Another row gives "The selected mutate.0.relations.posts.0.key is invalid.", as a key that does not exist, and so does any row under a created parent. `attach` still takes a row of another parent and moves it. Before, `update` moved a row of another parent to the parent, and `detach` cleared the foreign key of a row of another parent.
- `attach` and `create` under a `HasOne` or `MorphOne` relation give a 422 when the parent already has a related row: "The mutate.0.relations.loan field is prohibited: this relation already holds a record. Detach it first." Every row that the foreign key links to the parent counts, also one that the `perimeterQuery()` of the related resource leaves out. Detach the current row in an entry written before, for example:

  ```json
  {"mutate": [
    {"operation": "update", "key": 2, "relations": {"loan": {"operation": "detach", "key": 5}}},
    {"operation": "update", "key": 2, "relations": {"loan": {"operation": "attach", "key": 7}}}
  ]}
  ```

  `HasOneOfMany` and `MorphOneOfMany` relations take another row as before. Before, the parent ended with two related rows.
- A `detach` under a `BelongsTo` or `MorphTo` relation names the current owner of the row, and on a `MorphTo` its `type`: another row gives "The selected mutate.0.relations.author.key is invalid.", and so does a `detach` under a created row. Before, any row cleared the association.
- These checks run during validation, before any policy, any event, any hook and any write, on the rows that the key check reads. They follow the entries in the order in which they are written: an entry sees what the entries before it attach, detach and create. A foreign key that an entry writes as an attribute is not followed. The current row of a `HasOne` or `MorphOne` relation is read with one query per relation and request; the other checks read no row. When an entry of the request cannot be read, for example with an unknown `operation` or a value of the wrong type, these checks give no error.
- A `detach` under a `MorphMany` relation clears the morph type of the row, as under `MorphOne` and `MorphOneOfMany`. Before, it cleared the foreign key only.
- To delete child rows in the same request as their parent, declare `->deletable()` on the `HasOne`, `HasOneOfMany`, `HasMany`, `MorphOne`, `MorphOneOfMany` or `MorphMany` relation and send `{"operation": "delete", "key": [102, 103]}` in its entries. Each key must be a child of the parent inside the `perimeterQuery()` of the related resource, and is checked with the `delete` policy of that resource and with the `detach` link check. The rows go through `performDelete()` (soft deleted on a `SoftDeletes` model) and the hooks of the `destroy` endpoint do not run. Each deleted key counts toward `limits.sizes.relation_entries`.
- `MorphOne`, `MorphOneOfMany` and `MorphMany` write the morph type with `getMorphClass()`: with a morph map, they write the alias instead of the class name, as `MorphTo` does.
- When a resource keeps the morph type column of a `MorphTo` writable, the column accepts the morph types of its targets only: `The selected mutate.0.attributes.labelable_type is invalid.`. Declare the morph columns `readonly()`.

Response:

- The mutate endpoint answers `operations` instead of `created` and `updated`: one entry for each entry of `mutate`, at the same index, and one for each entry of its `relations`. For example, a book created with a new shelf and two attached shelves, then a book updated:

  ```json
  {"operations": [
    {"operation": "create", "key": 3, "relations": {"shelves": [{"operation": "create", "key": 9}, {"operation": "attach", "key": [1, 2]}]}},
    {"operation": "update", "key": 2}
  ]}
  ```

  Before, the response was `{"created": [3], "updated": [2]}`: the keys of the root entries, grouped by operation, without their relations.
- `operation` is the operation of the entry. `key` is the key of the row that a `create` wrote. On another operation, it is the `key` that the entry sent, typed like the `ID` field of its resource, so `"2"` answers `2` on an integer key. An entry with a list of keys answers once, with the list.
- An entry that sends `relations` answers `relations`, under the names that it sent, in the same order: an object for a to-one relation, a list for a to-many relation, with one entry for each entry that the relation sent. An entry that sends no relation answers no `relations` key.
- An entry of a `MorphTo` relation also answers `type`, the morph type of its row: the morph-map alias of the model, or its class name without an alias, as `@type` in a search: `{"operation": "attach", "type": "book", "key": 2}`.
- `sync` and `toggle` answer the keys that they sent. The rows that they detach or attach besides these keys are not listed.
- An entry under an entry with a list of keys is written once for each of these keys, and answers once: a `create` there answers the list of the keys that it created, in the order of the keys above.
- A `BelongsTo` or `MorphTo` entry is written before the row that holds it, and answers under that row, as sent.
- Without `response` (below), the response holds `operations` only. When the mutation fails, for example on a denied row, the transaction is rolled back and the response is the error alone.
- `Lomkit\Rest\Http\MutateResponse` runs the mutation in one transaction, on the connection of the model of the endpoint's resource (before, on the default connection; rows of models on another connection are written outside it), and renders `operations`, and `records` when the request sends `response`. `mutatingAll()` and `mutatedAll()` run inside the transaction, see [Events](#events).
- `destroy`, `restore` and `forceDestroy` write their rows in one database transaction, on the connection of the model of the resource. For each row, in the order of `resources`, the hook before the write (`destroying()`, `restoring()` or `forceDestroying()`), `performDelete()`, `performRestore()` or `performForceDelete()`, and the hook after the write run inside it. `destroyingAll()` runs inside it before the first row and `destroyedAll()` after the last row; the same holds for `restoringAll()`, `restoredAll()`, `forceDestroyingAll()` and `forceDestroyedAll()`, and a throw in one of them rolls the rows back. A failure on any row, in a hook, in a `perform` method or in the database, rolls back the rows written before it, and the request answers with the error. An observer or a listener that runs after commit runs only when the transaction commits. Before, each row was written on its own, and the rows written before a failure stayed written. A `perform` method that writes on another connection writes outside the transaction.
- `Lomkit\Rest\Http\RowBatch::write()` takes three closures: `write(Closure $before, Closure $write, Closure $after)`. The first receives the rows before the first row is written, the last after the last row, both inside the transaction.
- `transactions.attempts` in `config/rest.php` (`1` by default, `REST_TRANSACTION_ATTEMPTS`) runs a transaction of the package again when the database reports a deadlock or a lock timeout: the transaction of a mutation, of `destroy`, `restore` and `forceDestroy`, and of each chunk or whole run of an action, in the request or in the worker. Each attempt rolls the previous one back, gives the rows read before the transaction their attributes as read, and runs everything inside the transaction again, at once: the row checks, the hooks, the events and `handle()`. Send mails, HTTP calls and jobs after the commit, with `afterCommit()`, `ShouldDispatchAfterCommit` or a listener of the Laravel events of the package (see [Events](#events)), so that they run once. Laravel runs only the outermost transaction again: inside a transaction of your application, a deadlock throws `Illuminate\Database\DeadlockException` at once.
- The package collects the entries of the response in a `Lomkit\Rest\Mutations\OperationLog` that each mutation creates: `RestContext::operations()` and `OperationLog::start()` are removed, and `OperationLog::begin()` and `OperationEntry::of()` take a `Lomkit\Rest\Mutations\MutationNode`.

Response block:

- A mutation returns the rows that it wrote when it sends `response` next to `mutate`, with `selects`, `aggregates`, `includes` and `gates`, as in a search. For example:

  ```json
  {"mutate": [
    {"operation": "update", "key": 2, "attributes": {"title": "Dune Messiah"}},
    {"operation": "create", "attributes": {"title": "Ivanhoe"}}
  ], "response": {"selects": [{"field": "title"}], "includes": [{"relation": "labels", "selects": [{"field": "text"}]}], "gates": ["update"]}}
  ```

  The response then holds `records` after `operations`: one record for each entry of `mutate`, at the same index, rendered as a search renders its rows:

  ```json
  {"operations": [{"operation": "update", "key": 2}, {"operation": "create", "key": 3}], "records": [
    {"title": "Dune Messiah", "gates": {"authorized_to_update": {"allowed": true, "message": null}}, "labels": [{"text": "Classic"}], "@more": []},
    {"title": "Ivanhoe", "gates": {"authorized_to_update": {"allowed": true, "message": null}}, "labels": [], "@more": []}
  ]}
  ```

- The records are read after the transaction, through the search of the resource: its `perimeterQuery()` applies, and a row that it leaves out, or that is no longer in the table, gives `null`. Two entries on the same row give the same record. The entries under `relations` give no record: request their rows through `includes`.
- `selects`, `aggregates`, `includes` and `gates` follow the rules of a search, at every level, and an include keeps its `limit` for each record. Another key of a search gives a 422 under that key, for example `The response.filters field is prohibited.`, and so does `create` in `gates`, which has no row to answer on: `The response.gates.0 field is prohibited.`. A key that the package does not know is ignored. A `response` that is not an object gives `The response field must be an array.`. Before, `response` was ignored.
- The records are read from the database: the text search of the resource does not apply to them.
- `response` needs `viewAny` on the resource, and on each resource that its `includes` and `aggregates` reach. These checks run with the other checks of the request, before validation and before any write: a denied one answers `403` and nothing is written.
- The package drops its decisions on each row that it writes, so the gates of a record answer for the row as the mutation left it.
- The records go through the `map()` of the resource's `Response`, as the rows of a search. They are read and rendered after the commit, after `mutatedAll()`: one query for the rows of every entry, plus one query for each include.
- `MutateRequest::responseBlock()` returns the block as a `Lomkit\Rest\Search\SearchNode` once the request passed validation, or `null` without `response`. `Lomkit\Rest\Http\MutateResponse::$records` holds the rendered records, or `null`.

Versioned rows:

- A resource can refuse an update of a row that another request changed since the client read it. Return `true` from `versioned()` (`false` by default) and declare the `updated_at` field:

  ```php
  #[\Override]
  public function fields(): array
  {
      return [
          ID::make('id'),
          Text::make('title'),
          DateTime::make('updated_at')->readonly(),
      ];
  }

  #[\Override]
  public function versioned(): bool
  {
      return true;
  }
  ```

- An `update` entry of a versioned resource then accepts `version`: the `updated_at` that the client read, as the search returns it. When a row has another `updated_at`, the mutation answers `409` and writes nothing: `{"message": "The record was changed by another request.", "conflicts": [{"path": "mutate.1", "key": 7, "version": "2026-12-01T10:04:12.000000Z"}]}`. `conflicts` lists every entry whose version differs, with the version of the row now, or `null` when the row is gone. An entry without `version` writes as before.
- The check runs in the transaction of the mutation, after the row checks (`403` first) and before `mutatingAll()`: one `SELECT ... FOR UPDATE` per resource reads the rows again, on every attempt of `transactions.attempts`. A `409` runs no hook and dispatches no `ResourceMutated`.
- Entries under `relations` accept `version` when their resource is versioned, with paths such as `mutate.0.relations.lines.1`. With a list of keys, every row of the list has to hold that version.
- `version` on a resource that is not versioned is a `422`, as another unknown key, and so is `version` on an operation other than `update`. `destroy`, `restore` and `forceDestroy` take no version.
- `versioned()` on a model without timestamps, or without an `updated_at` field on the resource, throws `Lomkit\Rest\Exceptions\InvalidResourceException` when the fields of the resource are read.
- Store the timestamps with microseconds, `$table->timestamps(precision: 6)`: with seconds, two saves in the same second give the same version. To save a row twice, read its new version from `records`: `"response": {"selects": [{"field": "updated_at"}]}`.
- `MutationParser::of()` takes a `Lomkit\Rest\Mutations\VersionClaims`, which `MutateRequest::versions()` returns once the request passed validation.

Confirmed writes:

- A resource can ask for a confirmation before `mutate`, `destroy`, `restore` or `forceDestroy` writes, as an action does with `confirmation()`: `mutateConfirmation(Lomkit\Rest\Mutations\PendingMutation $mutation)`, `destroyConfirmation(Collection $models)`, `restoreConfirmation(Collection $models)` and `forceDestroyConfirmation(Collection $models)` return `?Lomkit\Rest\Confirmation\Confirmation`, `null` by default. When one returns `Confirmation::make('Delete 12 tickets?')->data(['rows' => 12])`, the endpoint answers `428` with `{"message", "confirmation": {"token", "expires_at", "data"}}` after validation (`422`), the row checks (`403`) and the version check (`409`), and writes nothing: no `mutatingAll()`, `destroyingAll()`, `restoringAll()` or `forceDestroyingAll()`, no row hook, no event. The same body sent again with `"confirmation": "<token>"` writes. `$mutation->entries` holds the `MutationNode` entries and `$mutation->row($resource, $key)` the stored row of an entry. Details give `"confirmations": {"mutate": false, "destroy": true, "restore": false, "forceDestroy": false}` with `with=confirmations` (`restore` and `forceDestroy` when the model uses `SoftDeletes`), and Scramble documents the `confirmation` key and the `428` response of these operations. The four bodies read `confirmation` as a string, also on a resource without the hook: another type is a `422`. A resource that already defines one of these four methods, `confirms()` or `confirmations()` renames it.

Custom relations and query builders:

- `Lomkit\Rest\Fields\MutationOperation` lists the operations: `create`, `update`, `attach`, `detach`, `sync`, `toggle` and `delete`. `Relation::mutationOperations()` returns a list of its cases instead of strings, for example `[MutationOperation::Create, MutationOperation::Attach]`.
- A mutation is written by the package, not by a query builder: `mutate()`, `applyMutation()`, `mutations()`, `mutateModel()` and `mutationAbility()` are removed with `Lomkit\Rest\Query\Builder`, and so is the `Lomkit\Rest\Query\Traits\PerformMutation` trait. To change what a write does, use the `mutating()` and `mutated()` hooks of the resource. The pivot rows of a many-to-many relation are written before `mutated()` runs: to write them another way, declare a pivot persister on the relation with `persistedBy()`, see [3.2 additions](#32-additions). The writes keep their order; their policy checks run before them.
- Relations do not write. `beforeMutating()`, `afterMutating()` and `ownedAttributes()` are removed from `Relation`, from every relation class and from the `Lomkit\Rest\Contracts\OwnerRelation` contract, and the `Lomkit\Rest\Relations\Traits\Mutates` and `Lomkit\Rest\Concerns\Relations\PerformsRelationOperations` traits are removed, with the `create()`, `update()`, `attach()`, `detach()`, `toggle()` and `sync()` methods of `BelongsToMany`, `MorphToMany` and `MorphedByMany`. The package writes a relation by the class of its Eloquent relation: a `BelongsTo` or `MorphTo` sets the keys of the row before it is saved; a `HasOne`, `HasMany`, `MorphOne` or `MorphMany` (one of many included) sets the key and morph type of the parent on its rows; a `BelongsToMany` or `MorphToMany` writes the pivot table. A relation whose Eloquent relation is of another class, a through relation included, is not written. An override of the removed methods in a custom relation is no longer called: move its work to the `mutating()` and `mutated()` hooks of the resource, or, for the pivot rows of a `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation, to a pivot persister declared with `persistedBy()`. `mutationOperations()` stays on `Relation`.
- The relation classes follow the Eloquent relations they declare: `MorphTo` extends `BelongsTo`, `MorphToMany` extends `BelongsToMany`, `MorphedByMany` extends `MorphToMany`, `HasOneOfMany` extends `HasOne` and `MorphOneOfMany` extends `MorphOne`. `HasOne`, `HasMany`, `MorphOne` and `MorphMany` extend the new abstract `Lomkit\Rest\Relations\HasOneOrMany`, and `HasOneThrough` and `HasManyThrough` extend the new abstract `Lomkit\Rest\Relations\HasOneOrManyThrough`, which refuses their entries in `mutate`. Declarations do not change, and a class that extends one of these relations keeps its behaviour. `BelongsTo` implements `Lomkit\Rest\Contracts\OwnerRelation`, and `BelongsToMany` implements `Lomkit\Rest\Contracts\PivotRelation` with the pivot fields, several entries and every `MutationOperation`; their subclasses inherit them. A check `instanceof BelongsTo` now also holds for a `MorphTo`, `instanceof BelongsToMany` for a `MorphToMany` or `MorphedByMany`, `instanceof HasOne` for a `HasOneOfMany` and `instanceof MorphOne` for a `MorphOneOfMany`: test the subclass first, or compare the class. The package still writes a relation by the class of its Eloquent relation, as above. `Lomkit\Rest\Relations\MorphRelation` is removed: a class that extends it extends the class of its Eloquent relation (`MorphOne`, `MorphMany`, `MorphTo`, `MorphToMany` or `MorphedByMany`) or `Relation`, and a check `instanceof MorphRelation` uses `Lomkit\Rest\Contracts\PolymorphicRelation` for a `MorphTo`, or the Eloquent relation (`getMorphType()`, `getMorphClass()`) for the morph columns.
- `Relation::abilities(?string $attach = null, ?string $detach = null)` declares the abilities of the links of a relation. `linkAbility(bool $detach)` reads them, and `parentResource()` returns the resource that declares the relation, whose policy checks the link.
- `Lomkit\Rest\Mutations\MutationNode` gains `$path`, the payload path of its entry, and `RowSet` gains `peek()`, which returns a row that validation loaded without handing it to a write. `MutationParser::of()` takes a `Lomkit\Rest\Mutations\LinkReplay` as its last argument; an override of `MutateRequest::rules()` that builds the parser passes it. A relation is checked by the class of its Eloquent relation, as it is written.
- `Relation::fromResource(Resource $fromResource)` declares `static` as its return type; an override declares it too.

Scramble:

- The `mutate` body documents each entry by operation, with the fields that the operation writes and their type, and each relation by its operations, see [OpenAPI documentation](#openapi-documentation).
- The `update` entries of a versioned resource document `version`, typed like its `updated_at` field. A `mutate` operation that writes a versioned resource, at its root or under its relations, documents the `409` response, the shared `RestConflict` component.

### Pivot fields

`BelongsToMany`, `MorphToMany` and `MorphedByMany` declare their pivot columns with typed fields. Each pivot field decides which operations write its column, validates the value, and decides whether the value is returned.

```php
use Lomkit\Rest\Fields\DateTime;
use Lomkit\Rest\Fields\Integer;
use Lomkit\Rest\Fields\Text;
use Lomkit\Rest\Relations\BelongsToMany;

BelongsToMany::make('tags', TagResource::class)->pivotFields([
    Integer::make('weight')
        ->nullable()
        ->rules('min:0'),
    Text::make('added_by')->updatable(false),     // written on create and attach only
    Text::make('note')->writeOnly(),              // written, never returned
    DateTime::make('created_at')->readonly(),     // returned, never written
]),
```

Declaration:

- `withPivotFields()` and `withPivotRules()` are removed. Declare `pivotFields([...])` with `Field` objects instead of column names, and move each rule of `withPivotRules()` to the field of its key: `->withPivotFields(['number'])->withPivotRules(['number' => 'numeric'])` becomes `->pivotFields([Number::make('number')])`. A string, or a name declared twice, throws `Lomkit\Rest\Exceptions\InvalidFieldException`.
- A pivot field is a column of the pivot table, and a pivot value is written to its column as sent, encoded first by a `Json` pivot field as described under [Typed fields](#typed-fields). A pivot field declared `virtual()`, or with `fillUsing()` or `resolveUsing()`, throws `Lomkit\Rest\Exceptions\InvalidFieldException` when `pivotFields()` is called.
- `getPivotFields()` returns a `Lomkit\Rest\Fields\FieldSet` instead of an array of names. Call `->names()` to get the old list. `getPivotRules()` and the `$pivotFields` and `$pivotRules` properties are removed.
- The pivot fields are bound to the pivot class of the Eloquent relation: the class given to `using()`, or Laravel's `Pivot`. An `Enum` pivot field reads its enum class from the casts of that class.
- A custom relation that carries pivot fields implements `Lomkit\Rest\Contracts\PivotRelation`, which declares `getPivotFields(): FieldSet` only. The `Lomkit\Rest\Concerns\Relations\HasPivotFields` trait implements it. The package checks this interface instead of the trait.
- `BelongsToMany`, `MorphToMany` and `MorphedByMany` no longer override `rules()`, and `Relation::rules()` no longer returns the pivot rules: the mutate parser validates the `pivot` of each entry of a `PivotRelation`. `Relation::rules()` returns `[]` by default, and the rules it returns apply to the key of the relation in an entry, such as `mutate.0.relations.tags`.

Writes:

- `pivot` accepts only the pivot fields that the operation of its entry can write. `create` and `attach` add a pivot row, so they accept the creatable pivot fields. `update`, `sync` and `toggle` accept the updatable pivot fields. `detach` still refuses `pivot`. `Lomkit\Rest\Fields\MutationOperation::pivotWriteOperation()` maps the operations. A pivot field declared `readonly()` is refused on every operation, and a `writeOnly()` pivot field is accepted.
- A pivot key that the operation cannot write gives a 422 under the `pivot` key of the entry, as an undeclared pivot key does, with a new message for both: `The created_at key of the mutate.0.relations.tags.0.pivot field is not writable on create.` On `update`, `sync` and `toggle`, it ends with `on update.` A `pivot` that is not an object gives `The mutate.0.relations.tags.0.pivot field must be an array.`
- The rules of each writable pivot field validate its value under `mutate.0.relations.tags.0.pivot.weight`: the base rule of its type, `nullable`, `rules()`, and `creationRules()` on `create` and `attach` or `updateRules()` on `update`, `sync` and `toggle`. `null` is refused unless the field is `nullable()`. The rules run when `pivot` is missing too, so a pivot field with `creationRules('required')` is required on `attach`. Each entry is validated with its own operation.
- A rule that names another pivot field, such as `required_with:note`, compares with that key in the pivot of the same entry, and a `Rule::when()` condition receives the pivot values of its entry.
- The relation writes the writable pivot fields of the operation only, also when it is called without validation.
- `update`, `sync` and `toggle` validate the pivot with the updatable fields and `updateRules()`, also when they add a pivot row: validation runs before the database is read, so it cannot know whether the row exists. A `creationRules('required')` pivot field is not required then. Use `attach` to add a row with the creation rules.

Reads:

- The `pivot` of an included row holds the selectable pivot fields only. A pivot field declared `writeOnly()` or `selectable(false)` is not returned.
- Filters on `pivot` keys, such as `tags.pivot.weight`, accept the filterable pivot fields only, with the operators and values of their type, as described under Filters. A pivot field declared `writeOnly()`, `filterable(false)`, or `selectable(false)` without `filterable()`, gives a 422 under `search.filters.<i>.field`.

Scramble:

- The relations are read from the relation objects that `relations()` returns. A field declared in `pivotFields()` is no longer documented as a relation. A custom relation is documented with the operations of its `mutationOperations()`, as a list when it has many entries, and with its pivot when it implements `PivotRelation`. A relation whose `mutationOperations()` returns `[]` is left out.
- The `pivot` of a relation entry lists the pivot fields that the operation of the entry writes, with their type and rules: the creatable ones on `create` and `attach`, the updatable ones on `update`, `sync` and `toggle`.

### Details

The details endpoint, `GET /{resource}`, describes the resource with typed entries. It answers a base: `fields`, each with `name`, `label`, `type` and `nullable` (plus `values` for an `Enum`), `limits` and `meta`. Ask for the rest with the `with` query parameter, a comma-separated list of sections and parts: `GET /api/artworks?with=fields.capabilities,actions.authorized`. A part adds its section. A value outside the table below is a `422` on `with`.

| Key of the details | `with` value that brings it back |
| --- | --- |
| `select`, `sort`, `create`, `update` of a field | `fields.capabilities` |
| `filter` of a field | `fields.filter` |
| `rules` of a field | `fields.rules` |
| `meta` of a field | `fields.meta` |
| `relations` (`resource`, `relation`, `name`, and `types` and `morph` of a `MorphTo`) | `relations` |
| `constraints` of a relation | `relations.constraints` |
| `operations` of a relation | `relations.operations` |
| `pivot_fields` of a relation | `relations.pivot_fields` |
| `actions` (`name`, `uriKey`, `target`, `destructive`, `confirm`, `confirmation`) | `actions` |
| `fields` of an action | `actions.fields` |
| `authorized` of an action | `actions.authorized` |
| `meta` of an action | `actions.meta` |
| `metrics` (`name`, `uriKey`, `type`, `ranges`) | `metrics` |
| `authorized` of a metric | `metrics.authorized` |
| `meta` of a metric | `metrics.meta` |
| `instructions` (`name`, `uriKey`, `text`) | `instructions` |
| `fields` of an instruction | `instructions.fields` |
| `meta` of an instruction | `instructions.meta` |
| `scopes` (`name`) | `scopes` |
| `fields` of a scope | `scopes.fields` |
| `meta` of a scope | `scopes.meta` |
| `rules` | `rules` |
| `text` | `text` |
| `gates` | `gates` |
| `authorizations` | `authorizations` |

The whole response that this section describes comes back with every value: `?with=fields.capabilities,fields.filter,fields.rules,fields.meta,relations.constraints,relations.operations,relations.pivot_fields,actions.fields,actions.authorized,actions.meta,metrics.authorized,metrics.meta,instructions.fields,instructions.meta,scopes.fields,scopes.meta,rules,text,gates,confirmations,authorizations`. Ask each screen for what it shows instead: what is not asked for is not computed, and without `authorizations`, `actions.authorized` and `metrics.authorized` details calls no policy but `viewAny`. An excerpt with every value:

```json
{"data": {
  "fields": [
    {"name": "title", "label": "Title", "type": "text", "nullable": false, "select": true, "sort": true, "filter": {"operators": ["=", "!=", "like", "not like", "ilike", "not ilike", "in", "not in"]}, "create": true, "update": true, "rules": {"all": ["string", "max:120"], "create": ["required"], "update": ["filled"]}, "meta": {}},
    {"name": "medium", "label": null, "type": "enum", "nullable": false, "select": true, "sort": true, "filter": {"operators": ["=", "!=", "in", "not in"]}, "create": true, "update": true, "rules": {"all": ["enum"], "create": [], "update": []}, "meta": {}, "values": ["oil", "ink", "watercolor"]}],
  "relations": [
    {"resource": "App\\Rest\\Resources\\ExhibitionResource", "relation": "exhibitions",
     "constraints": {"required_on_creation": false, "prohibited_on_creation": false, "required_on_update": false, "prohibited_on_update": false}, "operations": ["create", "update", "attach", "detach", "sync", "toggle"], "name": "BelongsToMany",
     "pivot_fields": [
       {"name": "wall", "label": null, "type": "text", "nullable": false, "select": true, "sort": false, "filter": {"operators": ["=", "!=", "like", "not like", "ilike", "not ilike", "in", "not in"]}, "create": true, "update": false, "rules": {"all": ["string"], "create": [], "update": []}, "meta": {}}]},
    {"resource": "App\\Rest\\Resources\\CollectorResource", "relation": "owner",
     "constraints": {"required_on_creation": false, "prohibited_on_creation": false, "required_on_update": false, "prohibited_on_update": false}, "operations": ["create", "update", "attach", "detach"], "name": "MorphTo",
     "types": {"App\\Models\\Collector": "App\\Rest\\Resources\\CollectorResource"},
     "morph": {"type_column": "owner_type", "key_column": "owner_id"}}],
  "rules": {"all": {}, "create": {"price": ["required", "min:0"]}, "update": {}},
  "text": {"fields": ["title"], "modes": ["words", "phrase"], "relevance": false, "trashed": false, "max_length": 255, "engine": null},
  "confirmations": {"mutate": false, "destroy": false},
  "authorizations": {"viewAny": {"allowed": true, "message": null}, "create": {"allowed": false, "message": "Only curators add artworks."}},
  "meta": {"label": "Artworks"}
}}
```

Fields:

- `fields` is a list of entries instead of a list of names. Read the names with `fields[].name`. The entries keep the declared order.
- `label` follows `name`. It is the field's `label()`, or `null` without one. Pivot field entries and the input entries of actions, instructions and scopes have it too, and Scramble documents it.
- `select` is `true` when `search.selects` accepts the field and the response returns it.
- `sort` is `true` when `search.sorts` accepts the field.
- `filter.operators` lists the operators that `search.filters` accept on the field. It is `[]` when the field is not filterable.
- `create` and `update` are `true` when the field is writable on that operation.
- `rules` holds strings. `all` is the type rule, `nullable` and `rules()`. `create` and `update` are `creationRules()` and `updateRules()`.
- `Enum` entries add `values`, the backing values of the enum, and `offered`, the values that writes accept, when `offered()` leaves cases out.

Rules:

- Rules are described as strings everywhere in the details. Pipe strings are split, `Stringable` rules are cast to string, other rule objects are named by their snake class name (`enum`, `password`), and closures and anonymous rule objects are left out.
- The top-level `rules` holds `rules()`, `createRules()` and `updateRules()` under `all`, `create` and `update`. Each one maps an attribute to its list of rules. Before, it held the raw values, and a rule object gave `{}`.

Inputs:

- `scopes` is a list of `{name, fields, meta}` instead of a list of names.
- The `fields` of actions, instructions and scopes are input entries `{name, label, type, nullable, default, rules, meta}`, with `meta` as an object. `Enum` entries add `values`, and `offered` when `offered()` leaves cases out.

Relations:

- `resource` is the class name of the related resource.
- `operations` is a new key in each relation entry. It lists the operations that the entries of the relation accept in `mutate`, as `Relation::acceptedOperations()` returns them: `create`, `update`, `attach` and `detach`, plus `sync` and `toggle` on many-to-many relations, and `delete` last on a `deletable()` relation. It is `[]` on `HasOneThrough` and `HasManyThrough`. Read the accepted operations from `operations`, not from `name`: `delete` depends on `deletable()`.
- `BelongsToMany`, `MorphToMany`, `MorphedByMany` and the relations that implement `PivotRelation` add `pivot_fields`, one entry per pivot field. The list is `[]` without `pivotFields()`. Other relations have no `pivot_fields` key.
- In a pivot field entry, `create` means written by `create` and `attach`, and `update` means written by `update`, `sync` and `toggle`. `select` means returned in the `pivot` of an included row. `filter.operators` lists the operators of the `<relation>.pivot.<field>` filters. `sort` is always `false`.
- When the model method of the relation does not return a many-to-many relation, the pivot field entries have `select` set to `false` and `filter.operators` set to `[]`.
- `MorphTo` entries add `types` and `morph`. `types` lists every target. A `MorphTo` with several targets has no `resource` key. `types` maps each morph type to its resource class. The morph type is the morph-map alias of the model, or its class without an alias. Read the targets of a `MorphTo` from `types`. `morph` holds the `type_column` and the `key_column` of the relation.
- Detect `pivot_fields`, `types` and `morph` by their presence, not by `name`. `name` is the short class name of the relation or its `$name`, so a subclass changes it.
- `actions`, `instructions` and `relations` are lists, also when a resource returns keyed arrays.

Text search:

- `text` is a new key. It is `null` when `text()` returns `null`. Otherwise it describes the text search of the resource:
  - `fields`: the searchable fields. It is `[]` on `ScoutEngine`, because the index decides what the text matches.
  - `modes`: the accepted values of `search.text.mode`.
  - `relevance`: whether the `@relevance` sort is accepted with a text.
  - `trashed`: whether `search.trashed` can be sent with a text.
  - `max_length`: the longest accepted text.
  - `engine`: `null` on `Contains` and `FullText`.
- On `ScoutEngine`, `engine` describes the search with a filled text. `filters` lists the `filterable()` attributes with their `name`, `type` and `operators`, and `values` for an `Enum`. The server-only attributes (`indexAttributes()` since 3.6, or the deprecated second argument of `perimeter()`) are not listed. `sorts` lists the `sortable()` attributes. `max_sorts`, `max_page_size` and `window` are the limits of the engine, `null` when it has none. `max_sorts` is `0` when only `@relevance` is accepted.
- With a filled text on `ScoutEngine`, `text.engine` replaces the `sort` and `filter` of the field entries. The rest of the grammar is described under [Search engines](#search-engines).

Gates:

- `gates` is a new key. It lists the abilities that `search.gates` accepts on the resource: `view`, `create`, `update`, `delete`, `restore` and `forceDelete` (these two when the model uses `SoftDeletes`), then the gates that `gates()` declares, see [Responses](#responses). It is `[]` when `isGatingEnabled()` returns `false`.

Authorizations:

- `authorizations` is a new key. It answers, for the user of the request, each class-level ability that the routes of the resource check: `viewAny`, `create`, the abilities that `abilities()` returns for each endpoint (`restore` and `forceDestroy` when the model uses `SoftDeletes`), then those of the actions and the metrics. Each ability is a key, listed once, and its answer holds `allowed` and `message`, as a gate does.
- Each action entry and each metric entry ends with `authorized`: `true` when the user passes every ability that its route checks before it reads the request, `true` when its `abilities()` returns `[]`. A refused action or metric stays in the list with `"authorized": false`, and its route answers `403`. Validation and the row checks of `authorizeEach()` still apply.
- Row abilities are not in the details: list them in the `gates` of a search.
- A resource whose `isAuthorizingEnabled()` returns `false` answers `"allowed": true` to every ability.
- The answers go through the decisions of the request: an ability that `authorizationCache()` declares is read from the cache and written to it, as on the other endpoints.

Meta:

- `meta` is a new key, after `authorizations`. It holds what the new `detailsMeta(): array` method of the resource returns, and is `{}` when the resource does not override it. The method runs on each details request, for the user of the request: read it with `$this->request()->user()`.
- `described()` receives the details as the request asked for them, with `meta`. It cannot change them.

Behaviour:

- Empty maps are `{}`: the `meta` of every entry, input entries, actions, instructions and scopes included, and the maps of `rules`. Lists stay `[]`.
- Details builds the entries that the request asks for, so it now throws where it listed names, when it reads the declaration:
  - `Lomkit\Rest\Exceptions\InvalidTextSearchException` for a text search declaration error, as on the first search (`text`);
  - `Lomkit\Rest\Exceptions\InvalidResourceException` for a `MorphTo` whose model method does not return a `MorphTo` relation of the same name, whose targets are not a list of resources, declare a model twice or a morph type with `*` or a trailing backslash, (`relations`), or for an invalid name in `gates()` (`gates`);
  - `Lomkit\Rest\Exceptions\InvalidFieldException` for an `Enum` field or pivot field with no enum class and no enum cast;
  - `BadMethodCallException` for a many-to-many relation or a `MorphTo` whose model method is missing (`relations`).
- Details checks `viewAny` first. Then, after `describing()`, it asks the policy for each ability of `authorizations` when the request asks for it, or for the abilities of the actions or the metrics with `actions.authorized` or `metrics.authorized`; a `create` policy method whose second parameter has no default fails there, as on `mutate`. It lists what the declarations of the resource return for the current request, which can depend on `$this->request()->user()`.
- `Action`, `Metric`, `Instruction`, `Scope` and `Relation` no longer implement `JsonSerializable`: their entry comes from `toDetails(Lomkit\Rest\Http\Details\DetailsSelection $selection): array`. A class that overrides `jsonSerialize()` to change its entry overrides `toDetails()` instead, and reads the requested parts with `$selection->has('actions.meta')`. `Resource::jsonSerialize()` returns the base.
- Clients ignore the keys they do not know. Later releases can add keys.

Scramble:

- Scramble documents the `with` query parameter of the details, with the accepted values in its description, and the details response of each resource in its own schema, `{Resource}Details`, where the base keys are required and the sections and parts optional. It lists the names of the resource as enums: the `name` of the fields, the `relation` of the relations, the `name` of the scopes, the `uriKey` of the instructions, actions and metrics, and the gates. It holds the field entries, the relations with `operations`, `pivot_fields`, `types` and `morph`, the rules, `text`, `gates`, `authorizations`, `meta`, the input entries of actions, instructions and scopes, and `authorized` on actions and metrics. `meta` accepts no key, unless the resource overrides `detailsMeta()`: it then accepts any key. It also documents the `type` of a `MorphTo` mutate entry and the `types` of an include.

### OpenAPI documentation

The package registers its documentation in the `boot()` method of its service provider, through `Scramble::configure()`, whatever the order in which the providers register. It adds an operation transformer, `Lomkit\Rest\Scramble\RestOperations`, and a document transformer, `Lomkit\Rest\Scramble\RestDocument`, to the default API of Scramble. An API that the application registers with `Scramble::registerApi()` after the package boots starts from the default API and gets them too. For an API registered before, add them:

```php
Scramble::registerApi('v2', ['api_path' => 'api/v2'])
    ->withOperationTransformers(\Lomkit\Rest\Scramble\RestOperations::class)
    ->withDocumentTransformers(\Lomkit\Rest\Scramble\RestDocument::class);
```

The document:

- is the same for every reader, for `scramble:export` and for the document cache of Scramble. The package reads the declarations of each resource as a guest: a request on the path of the operation, without a user. A declaration that adds a field, an action or a metric for some users only is documented as a guest sees it;
- has one operation for each route of an action and of a metric, with the name of the declaration as its summary. The routes `{resource}/actions/{action}` and `{resource}/metrics/{metric}`, which only answer an unknown name, are left out;
- has the summaries `Get {Resource} details`, `Search {Resource}`, `Mutate {Resource}`, `Delete {Resource}`, `Restore {Resource}`, `Force delete {Resource}` and `Batch progress of {Resource} actions`, where `{Resource}` is the resource class name without its `Resource` suffix, also used as the tag;
- holds the responses that the package writes for its operations. Scramble no longer infers the responses of the package routes; it still infers those of the other routes of the application.

Records and read responses:

- `components.schemas` holds the record of each resource that a documented operation reaches, named like the tag (`Post`). It lists the selectable fields with their type, the gates of a row under the gates key, and each relation under its key in the response: the record of its resource or `null` for a to-one relation, a list of records for a to-many relation, with the `pivot` and its selectable pivot fields for a many-to-many relation. A morph type column of a `MorphTo` relation lists the morph types of the relation as an enum, as in the create and update fields. A `MorphTo` relation is `oneOf` the `{Resource}WithType` record of each target, which adds the type key (`@type`) with the morph type, with a `discriminator` on that key. The record requires no key, since the `selects` of a search decide which keys a row holds, and the aggregates and include aliases of a search add keys that it does not name.
- `RestGateAnswer` is the answer to one gate: `allowed` and `message`.
- The details answer `{Resource}Details`, see [Details](#details).
- A search answers `{Resource}Paginated`: `current_page`, `data`, `from`, `last_page`, `per_page`, `to`, `total` and `meta`, whose gates key holds the `create` answer. `meta` accepts no other key, unless the resource overrides `searchMeta()`: it then accepts any key. When an instruction of the resource overrides `searchMeta()`, `meta` also lists `instructions`, an object of objects. `destroy`, `restore` and `forceDestroy` answer `{Resource}Rows`: `data` and `meta`.
- The record of a resource with a to-many relation lists `@more` (`rest.search.more_key`): the keys of its to-many relations as an enum, or include aliases. The page of a resource with `$maxTotal` requires `total_capped` after `total`; with `ScoutEngine` the key is optional, since a text search on the index leaves it out.
- The body of `destroy`, `restore` and `forceDestroy` requires `resources`: from 1 to `limits.sizes.resources` distinct keys, typed by the `ID` field of the resource. Its request example holds one key: the first value of `examples()` on the `ID` field, else `1` for an integer key, `a` for a string key, `00000000-0000-0000-0000-000000000000` for a UUID key and `00000000000000000000000000` for a ULID key.
- A resource that has the name of another documented resource, such as a second `TagResource` in another namespace, names its records with its namespace: `App.Rest.Admin.Tag`, `App.Rest.Admin.TagPaginated`.
- A `Date` field is documented with `format: date`, and the `date` cast of Laravel renders a date and a time (`2026-07-01T00:00:00.000000Z`). Cast the attribute with `date:Y-m-d` so that the response holds the date alone, as the document says. A `DateTime` field is documented with `format: date-time`, which the `datetime` cast renders. A `Json` field is documented as an object: a value that is a list does not match it.

Search requests:

- The `filters` of a search are `{Resource}Filter`: `oneOf` a condition on a field (`{Resource}FieldFilter`), a condition on related rows (`{Resource}RelationFilter`) and a group of filters (`{Resource}FilterGroup`, with `nested` and `type`). The description of the group gives the nesting depth of `limits.depths.filters`.
- `{Resource}FieldFilter` has one schema per filterable field, `{Resource}Filter{Field}`, with a `discriminator` on `field` (`{Resource}Filter{Relation}_{Field}` for a dotted path). It lists the operators of the field, grouped by the value that they take: the type of the field for `=`, `!=`, `>`, `>=`, `<` and `<=`, with a `maxLength` of `limits.lengths.values` on a string; a string of at most `limits.lengths.patterns` characters for `like`, `not like`, `ilike` and `not ilike`, or `limits.lengths.values` when it is smaller; a list of 1 to `limits.sizes.values` values for `in` and `not in`; two values for `between` and `not between`; no `value` for `is null` and `is not null`. Without `operator`, the condition is `=`. The filterable fields of each related resource are listed one level deep, such as `author.last_name`, with the operators and the value of their own filter, and the filterable pivot fields as `{relation}.pivot.{field}`, such as `tags.pivot.weight`. Deeper dotted paths are accepted and are not listed; a `MorphTo` relation of several types takes none.
- `{Resource}RelationFilter` has one schema per relation, `{Resource}RelationFilter{Relation}`, with a `discriminator` on `relation`: `exists`, `type`, and `nested`, the filters of the related resource. A `MorphTo` relation adds `types`, the filters of each morph type, and has no `nested` when it has several types.
- The body of a search is `{Resource}Search`: `text` and `trashed` where the resource supports them, `filters`, `gates`, `scopes`, `sorts`, `selects`, `aggregates`, `includes`, `instructions`, `limit` (the page sizes of the resource) and `page` (from 1). A list holds at most its `limits.sizes` entries, and a key that the resource cannot use is left out. `{Resource}Search` lists its keys without refusing others, and documents `text` and `trashed` as `false` where the resource does not support them, as the endpoint answers 422 when the request sends them. Every object inside it lists its keys and refuses the others (`"additionalProperties": false`).
- `{Resource}Sort` lists the sortable fields, the fields of the to-one relations (`author.last_name`) and the default key of each aggregate that the same search can declare and that sorts (`comments_count`, `comments_max_rating`): an aggregate over a relation to many, with no field or on a field that is not a key, see [Selects, sorts and aggregates](#selects-sorts-and-aggregates). Such a key sorts only when the search declares that aggregate. The key of such an aggregate with an `alias` is accepted too and is not listed. `{Resource}Select` lists the selectable fields. `gates` lists the abilities of the resource; an include does not list `create`. A resource whose `isGatingEnabled()` returns `false` has no `gates` in its search: the endpoint still accepts the key there, and the rows hold no answer.
- `{Resource}Include` has one schema per relation, `{Resource}Include{Relation}`, with a `discriminator` on `relation`: `relation`, `alias`, and the search of the related resource. An include of a `BelongsTo` relation has no `limit` and no `sorts`, and a `MorphTo` include has `types`, the search of each morph type. The description gives the nesting depth of `limits.depths.includes`. Dotted relation paths are accepted and are not listed: use the `includes` of an include.
- `{Resource}Aggregate` has one schema per relation but `MorphTo`, `{Resource}Aggregate{Relation}`: `count` and `exists` take no `field`, `min` and `max` take the fields that they can order, `avg` and `sum` the `Number` and `Integer` fields.
- `{Resource}Scope` and `{Resource}Instruction` have one schema per scope and per instruction, with a `discriminator` on `name`. A scope lists its `parameters` in order, with their type; the parameters without a default are required. An instruction lists its `fields` as `{"name", "value"}` entries, typed by each field. Each parameter and each field gives its rules in its description, such as `Rules: nullable, integer`, and its default under `default`, such as `"default": true`.
- Each search operation has a request example that filters on one field: the first filterable field that declares `examples()`, else the first filterable field, with its first example or a value of its type that honours its rules (see the mutate example below). The example leaves out `operator`, as `=` is the default.

Mutations:

- The body of `mutate` requires `mutate`: from 1 to `limits.sizes.mutate` entries of `{Resource}Mutation`, `oneOf` `{Resource}MutationCreate` and `{Resource}MutationUpdate` with a `discriminator` on `operation`. An update requires `key`, typed by the `ID` field, and a create has no `key`. The body accepts other keys at its first level, which the endpoint ignores; each object inside `mutate` and `response` lists its keys and refuses the others (`"additionalProperties": false`), as the endpoint does.
- `attributes` is `{Resource}Create` on a create and `{Resource}Update` on an update: the fields that the operation writes, with their type, their `examples()`, and in the description the rules that validate them, such as `Rules: string, max:80, required`. No field is marked as required: the document does not read the rules. A `Json` value takes at most 64 levels, given by `max_depth:64` in its rules, as JSON Schema has no keyword for a depth. A writable morph type column of a `MorphTo` relation lists the morph types of the relation.
- `relations` is `{Resource}Relations`: one key for each relation but `HasOneThrough` and `HasManyThrough`, one entry for a relation to one and a list of at most `limits.sizes.relation_entries` entries for a relation to many. On a resource with a relation declared `requiredOnCreation()` or `prohibitedOnCreation()`, a create takes `{Resource}CreateRelations`, which requires the first and leaves out the second, and the same goes for an update with `{Resource}UpdateRelations`. An entry whose operation has a required relation requires `relations`. The description gives the nesting depth of `limits.depths.mutations`.
- The entry of each relation is `{Resource}RelationMutation{Relation}`: the operations of its `mutationOperations()`, grouped by the keys that they take. `create` takes `attributes`, `update`, `sync` and `toggle` take `key` and `attributes`, `attach` and `detach` take `key`. A `deletable()` relation adds `delete`, which takes `key` only. A many-to-many relation adds `pivot`, with the pivot fields that the operation writes, but on `detach`, and `without_detaching` on `sync`. Under a relation to many, `key` is one key or a list of at most `limits.sizes.values` keys. A `MorphTo` relation with several types has one entry per type, `{Resource}RelationMutation{Relation}{Target}`, with a `discriminator` on `type`. With one type, `type` is optional.
- Each mutate operation has a request example that creates one row with every field that `create` writes: the first value of its `examples()`, else the first morph type of a morph type column, else a value of its type (`1`, `a`, `true`, `2026-01-01`, `{}`, the first value of an enum) that honours the simple rules of the field: the length of `min`, `max`, `size` and `between` on a string, the bounds of `min`, `max`, `size`, `between`, `gt`, `gte`, `lt` and `lte` on a number, the first value of `in`, and a value of `email`, `url`, `uuid`, `ulid`, `ip`, `date`, `numeric`, `digits`, `accepted` and `declined`, such as `aaaaaaaa` for `min:8`. Other rules are not read: declare `examples()` on a field whose rules the example does not pass. The example adds each relation declared `requiredOnCreation()`, with an `attach` of the key example of its resource, and the first morph type on a `MorphTo` relation with several types.
- `response` is `{Resource}MutationResponse`: the `selects`, `aggregates`, `includes` and `gates` of a search of the resource, without `create` in `gates`.
- The mutation answers `{Resource}MutateResult`: `operations`, one `RestMutateOperation` for each entry (`operation`, `type` on an entry of a `MorphTo` relation, `key`, and `relations` when the entry sends relations), then `records` when the request sends `response`, one `{Resource}` record or `null` for each entry.

Actions:

- Each action has one operation, with the name of the action as its summary. Its body depends on the target of the action: on the `Search` target, `search` is `{Resource}ActionSearch`, the search of the rows (`text`, `trashed`, `filters`, `gates`, `scopes`, `sorts`, `selects`, `aggregates`, `includes`, `instructions` and `limit`); on the `Resources` target, `resources` is required, from 1 to `$maxResources` distinct keys typed by the `ID` field, without a maximum when `$maxResources` is `null`; the `None` target takes neither. A key that the target refuses is documented as `false`, as the endpoint answers 422 when the request sends it. The body accepts other keys, which the endpoint ignores. Its description gives the rows that the action runs on and the cap of a `Search` target.
- `fields` lists the values of the fields of the action as `{"name", "value"}` entries, at most `limits.sizes.fields`, each typed by its field, with the rules that validate it in the description, such as `Rules: nullable, date`, and its default under `default`, such as `"default": true`. An action without fields documents `fields` as `false`.
- Each action operation has a request example: the search example of the resource on the `Search` target, one key on the `Resources` target, as for `destroy`, and one entry for each field without a default, in the order of `fields()`, with the first value of its `examples()`, else a value of its type that honours its rules, as in the mutate example. A field with a default is left out, since a request example never sends a default. An action without rows and without fields to send has the example `{}`.
- The operation of a `destructive()` action carries `"x-lomkit-destructive": true`, and the operation of an action with `confirm()` carries its text under `x-lomkit-confirm`. Its description says both, and that the action can answer 428 when it declares `confirmation()`.
- An action answers `RestActionResponse`: `data`, with `impacted`, the number of rows that the action ran on, and `result`, `null` or a `RestActionResult`. An action that implements `BatchableAction` answers `RestBatchableActionResponse`, which adds `batch`, the id of its batch, before `result`.
- `RestActionResult` is `oneOf` one schema for each type of `ActionResponse`, with a `discriminator` on `type`: `RestActionResultMessage` and `RestActionResultDanger` (`message`), `RestActionResultDownload` (`url` and `name`), `RestActionResultRedirect` (`url`), `RestActionResultCreated` (`keys`, each an integer or a string) and `RestActionResultData` (`data`). Each type documents the optional `data` object that `withData()` adds; the `data` type requires it.
- The batch progress operation lists the batchable actions of the resource in its `action` path parameter and answers `RestBatchProgress`: `data`, with `id`, `total_jobs`, `pending_jobs`, `failed_jobs`, `progress` (from 0 to 100), `finished` and `cancelled`.

Metrics:

- Each metric has one operation, with the name of the metric as its summary. Its body takes `search`, `{Resource}MetricSearch` (`text`, `trashed`, `filters`, `scopes` and `instructions`), `range`, an enum of the ranges of the metric whose description and `default` give the first one, and `timezone`, a string. A metric without ranges documents `range` as `false`, as the endpoint answers 422 when the request sends it. The body accepts other keys, which the endpoint ignores.
- Each metric operation has the request example `{}`: `range` and `timezone` have defaults, which a request example never sends.
- A metric answers `data`: `allOf` an object with its `type` and the schema of its result. The built-in types share their schema: `RestValueResult` (`value`, `previous`), `RestTrendResult` (`series`, and `splits` and `other` for a split trend), `RestPartitionResult` (`parts`, `other`, and `previous` on each part and on `other` when the partition compares two periods), `RestTableResult` (`columns`, with `percentile` on a percentile column, and `rows`, whose `values` hold one number for each column) and `RestProgressResult` (`value`, `target`). A metric whose `schema()` gives another schema has it in its operation, and a metric without `schema()` documents its `type` alone. See [Metrics](#metrics). `parts` and `splits` take `maxItems` from `limits.sizes.groups`; a partition or a trend with its own `limit()` has its schema, with that `maxItems`, in its operation.

Error responses:

- `components.responses` holds the shared responses: `RestUnauthenticated` (`401`, `{"message"}`), `RestForbidden` (`403`, `{"message"}`, plus the `denials` list when the application registers `DenialsRenderer`, see [Authorization](#authorization)), `RestNotFound` (`404`, `{"message"}`), `RestValidationFailed` (`422`, `{"message", "errors"}`) and `RestConfirmationRequired` (`428`, `{"message", "confirmation"}`), listed only on the operations of actions that declare `confirmation()`, see [Actions](#actions), and on the `mutate`, `destroy`, `restore` and `forceDestroy` operations of resources that declare the matching hook, see [Writes](#writes).
- `401` is listed when the route of the operation runs `auth` or `auth:<guard>` and does not exclude it: a metric declared with `->withoutMiddleware('auth')` on a resource behind `auth` has no `401`. Before, Scramble listed `401` on resources without `auth` too.
- `403` and `404` are listed on every operation of the package, `422` on every operation but batch progress: details validates its `with` parameter. Before, `422` was listed on batch progress, and `403` and `404` nowhere.
- An operation whose route does not run `auth` has `"security": []`, so a security scheme that the application declares for the whole document does not apply to it. The package declares no scheme: declare yours with `$openApi->secure(...)` in a document transformer.
- Two different components under one name, for example a response named `RestNotFound` that the application defines, throw `Lomkit\Rest\Exceptions\InvalidDocumentationException` when the document is generated: "The OpenAPI response component [RestNotFound] of [Lomkit\Rest\Scramble\ErrorResponses] is already defined differently by [the application]. Give one of them another name."

### Framework integration

- `Lomkit\Rest\Concerns\PerformsRestOperations` is removed. Its endpoint methods (`details()`, `search()`, `mutate()`, `operate()`, `metric()`, `batch()`, `destroy()`, `restore()`, `forceDestroy()`) are declared on `Lomkit\Rest\Http\Controllers\Controller`. A controller that used the trait extends `Controller` instead.
- `Lomkit\Rest\Http\Controllers\Controller` no longer extends `Illuminate\Routing\Controller`. The inherited `middleware()`, `getMiddleware()`, `callAction()` and `__call()` methods are removed. Replace the `$this->middleware()` calls in your controller constructors with the `Illuminate\Routing\Controllers\HasMiddleware` interface or with the `#[Middleware]` and `#[Authorize]` attributes:
  - Middleware that a base controller declared for all its children, such as the controller that `rest:base-controller` generates, moves to the static `middleware()` method of `HasMiddleware` on that base controller. Every child controller inherits it. A child controller that needs more middleware overrides `middleware()` and adds its entries to `parent::middleware()`.

    ```php
    use Illuminate\Routing\Controllers\HasMiddleware;
    use Illuminate\Routing\Controllers\Middleware;
    use Lomkit\Rest\Http\Controllers\Controller as RestController;

    abstract class Controller extends RestController implements HasMiddleware
    {
        public static function middleware(): array
        {
            return [
                'auth',
                new Middleware('throttle:60,1', only: ['destroy', 'forceDestroy']),
            ];
        }
    }
    ```

  - Middleware can also use the attributes. Laravel reads them on the controller that the route names and on its parent classes, and adds them after the middleware of `HasMiddleware`.

    ```php
    use Illuminate\Routing\Attributes\Controllers\Authorize;
    use Illuminate\Routing\Attributes\Controllers\Middleware;
    use Lomkit\Rest\Http\Controllers\Controller;

    #[Middleware('throttle:60,1')]
    #[Authorize('manage-posts', only: ['destroy', 'forceDestroy'])]
    class PostsController extends Controller
    {
        public static string $resource = PostResource::class;
    }
    ```

- The `lomkit-rest` container alias is removed. Resolve `Lomkit\Rest\Rest` by its class name, or use the `Lomkit\Rest\Facades\Rest` facade. The container and the facade now return the same instance.
- The package defaults merge into your published `config/rest.php` at every level, see [Configuration](#configuration).
- The keys in `resources` are checked on the connection of the model, through the query of the endpoint, see "Resource keys" in [Validation engine](#validation-engine). Before, `destroy` checked them on the default connection.
- Every message that the package writes for a client is a translation line under the `rest` namespace, and the package ships `en` (`fr` too up to 3.5, see [3.6 additions](#36-additions)). Publish the files with `php artisan vendor:publish --tag=rest-lang` to edit them, and translate them in `lang/vendor/rest/<locale>`; the JSON lines that matched the English sentences no longer apply.

### Generators

The classes that the generators write pass Pint with the `laravel` preset and Larastan at level 10:

- They import the classes they use and mark each overriding method with `#[\Override]`. A model or a resource whose short name the file already uses is imported under an alias, for example `use App\Models\Resource as ResourceModel;`. In a resource, the reserved short names are the resource itself, `Resource`, `Rule`, the field classes and the relation classes, so a model named `Rule` or `Text` is imported as `RuleModel` or `TextModel`.
- `rest:action` and `rest:instruction` generate a `fields()` method that returns `[]`. Before, it declared a required `id` field: the instruction refused every request without it, and the action ignored it and ran on every model of the search.
- `rest:action` generates `handle(ActionFields $fields, Collection $models)` and `rest:instruction` `handle(InstructionFields $fields, Builder $query)`, with their `use` lines.
- `rest:base-resource` generates an empty abstract class. Before, it declared the query hooks, which returned `$query` unchanged. Override `perimeterQuery()` in your base resource when its constraints apply to every resource.
- `rest:base-controller` generates an empty abstract class.
- `rest:response` generates a `map()` method with its array types in PHPDoc.

Options:

- `rest:resource`, `rest:controller`, `rest:policy`, `rest:action`, `rest:instruction`, `rest:metric`, `rest:response`, `rest:base-resource` and `rest:base-controller` accept `--force` (`-f`), which replaces an existing class. Without it, an existing class is kept: the command prints `<Type> already exists.` and exits with 0.
- When the command runs interactively, `rest:resource` asks for the model and `rest:controller` for the resource whenever the option is missing, also when the name is given or `-v` is passed. With `--no-interaction` they ask nothing.
- `rest:controller` offers the concrete resources under `app/Rest/Resources`, nested ones included. It reads each file first, and loads only a file that declares a single class, named like the file and its directory, that extends another class and is not abstract: a script or a helper in that directory is never run. `rest:resource --generate` finds the resources of the related models in the same way.

Fields and relations from the model:

- `rest:resource` accepts `--generate` (`-G`): it reads the table of the model through the schema builder and declares a field for each column, in the order of the table, then a relation for each relation method of the model whose related model has a resource. Run it after the migrations: `php artisan rest:resource PostResource --model=Post --generate`.
- When the command runs interactively without `--generate` and the table of the model exists, it asks `Generate the fields and relations from the <table> table?`, and the default answer is yes. When the model or its table does not exist, or the database cannot be reached, it does not ask. With `--no-interaction` and without `--generate`, the resource declares only the key of the model.
- `--generate` stops the command with exit code 1 before any file is written when no model is given or guessed, when the model does not exist, is not an Eloquent model or cannot be instantiated, such as an abstract model, and when its table does not exist.
- An existing resource is kept, as with the other generators: run `--generate --force` to generate it again.
- After the `created successfully` line, the command prints the resource with its counts, for example `PostResource ... 8 fields, 1 relation`, then one `Skipped:` line for each relation that it did not generate and one `Note:` line for each column that needs a review.
- The key field is `ID::make()` with the key name of the model, with or without `--generate`. Before, it was always `ID::make('id')`.

With `--generate`, each column gives one field, through these rules in this order:

1. The key of the model gives `ID`. When the key is neither incrementing nor generated by `HasUuids` or `HasUlids`, the client sends it on create: the field gets `creatable()` and the rules below.
2. A column that the authentication flow writes is left out with a note: `remember_token` (or the `getRememberTokenName()` of an `Authenticatable` model), `two_factor_secret`, `two_factor_recovery_codes` and `two_factor_confirmed_at`. `password` keeps its field. A hidden column (`$hidden` or `#[Hidden]`) that the model does not let fill, when the model declares `$fillable`, `$guarded` or their attributes, is left out with a note too.
3. A cast that a field type matches gives that type: a backed enum gives `Enum`, the JSON casts (`array`, `json`, `object`, `collection`, their encrypted forms, the `As*` array and collection casts, `AsFluent` and `AsVector`) give `Json`, and the `boolean`, `integer`, `decimal`, `float`, `date` and `datetime` casts give `Boolean`, `Integer`, `Number`, `Date` and `DateTime`.
4. Otherwise the column type gives the field type: `Integer`, `Number`, `Boolean` (also `tinyint(1)`), `Date`, `DateTime`, `Json` for the `json` and `jsonb` types, or `Text` for the string, text, `uuid`, `enum` and `time` types. A `json` or `jsonb` column needs no JSON cast: the `Json` field encodes the value when the model writes the column as it is, as described under [Typed fields](#typed-fields). Another type, such as a binary column, gives `Text` with a note. On SQLite, Laravel creates a `json` column as a text column unless the connection sets `use_native_json`, and a `jsonb` column as a text column unless it sets `use_native_jsonb`. Such a text column gives `Text` without a JSON cast.
5. A nullable column gets `nullable()`.
6. The timestamps of the model (`created_at`, `updated_at`, and `deleted_at` with `SoftDeletes`), the auto-increment and generated columns, the columns that `HasUuids` or `HasUlids` fill, and the foreign key of a generated `BelongsTo` relation get `readonly()`, and nothing else.
7. A hidden column gets `writeOnly()`: clients may write it, and it is never returned. The package does not read `$hidden` at runtime: the generated line declares it.
8. A `Text` or `ID` field whose column reports a length gets `rules('max:<length>')`. MySQL and PostgreSQL report it, SQLite does not.
9. A column that is not nullable and has no default gets `creationRules('required')`, and a column with a unique index of its own gets `Rule::unique(<Model>::class, '<column>')` in its creation rules.

A field with more than one call after `make()` is written one call per line.

With `--generate`, the relations of the model are generated through these rules:

- The command reads the public methods of the model whose declared return type is an Eloquent relation, such as `public function author(): BelongsTo`, and calls them on a new instance. It never calls a method without a declared relation return type, a static method or a method with a required parameter. The relations keep the order of the methods in the model.
- A relation is generated when its related model has a resource: a concrete resource under `app/Rest/Resources` whose `$model` is that model, or the resource being generated, for a relation of the model to itself. When several resources have that model, the resource being generated comes first, then the first class name in alphabetical order. `BelongsTo`, `HasOne`, `HasMany`, `BelongsToMany`, `MorphOne`, `MorphMany`, `MorphToMany`, `HasOneThrough` and `HasManyThrough` give the relation class of the same name, for example `BelongsTo::make('author', UserResource::class)`, and `morphedByMany()` gives `MorphedByMany`. A resource in another namespace is imported.
- A relation whose related model has no resource is not generated, and nothing is exposed for it: the command prints `Skipped: author: no resource for App\Models\User. Generate one first with php artisan rest:resource UserResource --model=User --generate, then run this command again with --force.` Its foreign key stays a writable field.
- A `MorphTo` relation is not generated, since its targets are not in the schema: the command prints `Skipped: commentable: MorphTo relations are not generated, declare it in relations() by hand with its targets, for example MorphTo::make('commentable', [PostResource::class, VideoResource::class]).`, with the resources of the models of the morph map (`Relation::morphMap()`) that point back to the relation: a `morphOne()` or `morphMany()` of the model with the same morph name, or a `morphToMany()` with the same morph name whose pivot table is the table of the model. Without such a model, the note ends after `with its targets.` A relation of another class is not generated either: `Skipped: <name>: <Class> relations are not generated, declare it in relations() by hand.`
- A generated `BelongsTo` relation makes its foreign key `readonly()`, so clients set the key through the relation. When the foreign key column is not nullable and has no default, the relation gets `requiredOnCreation()`.
- A `BelongsToMany`, `MorphToMany` or `MorphedByMany` relation whose definition declares `withPivot()` columns or `withTimestamps()` gets `pivotFields([...])`: one field for each of these columns of the pivot table, typed by the rules above from the column and the casts of the pivot model. The pivot timestamps get `readonly()`, and a pivot field gets no `Rule::unique()`. A note names a pivot column as `<relation>.pivot.<column>`. A declared column that the pivot table does not have gets no field and a note that names the pivot table: `Note: tags.pivot.weight: no such column in the post_tag pivot table, left out.`

Model and resource:

- Without `--model`, `rest:resource` guesses the model from the class name, and uses it when the class exists: `PostResource` gives `App\Models\Post`, and `Admin/PostResource` gives `App\Models\Admin\Post`. Without `--resource`, `rest:controller` guesses the resource the same way: `PostsController` gives `App\Rest\Resources\PostResource`. An empty `--model` or `--resource` counts as a missing one.
- When nothing is given or guessed, the `$model` or `$resource` line is left out and the command warns. Before, it wrote `\Model::class` or `\Resource::class`. A resource without `$model` then throws `InvalidResourceException` on its first request. A controller without `$resource` throws `InvalidControllerException` as soon as `Rest::resource()` registers its routes: the route files, every request and every Artisan command, the generators included, stop until you set `$resource` in the class or remove the route. With cached routes, it throws on its first request instead. Both messages name the class, and `rest:controller` warns that `$resource` must be set before the controller is registered.
- A class that does not exist is written as given, and the command warns.
- A fully qualified class that exists is kept as it is, also outside `App\`. Before, it was prefixed with `App\Models\` or `App\Rest\Resources\`.
- A value that is not a valid class name, such as `Post-1` or `Admin//Post`, stops the command with exit code 1 before any file is written.

Base classes:

- `rest:resource` creates `app/Rest/Resources/Resource.php`, and `rest:controller` creates `app/Rest/Controllers/Controller.php`, when the class it generates was written and the base class does not exist yet. The base class is written after that class and has its own `created successfully` line. Before, it was created first and silently, even when the command then failed. The `--force` of `rest:resource` and `rest:controller` never replaces the base class.
- `rest:resource` refuses the name `Resource`, and `rest:controller` the name `Controller`, in any case and in any namespace, with exit code 1: these names belong to the base classes. When the command runs interactively, it refuses the name before it asks for the model or the resource. Run `rest:base-resource` or `rest:base-controller` to create a base class.
- A class in the namespace of its base class no longer imports it.

Policies:

- `rest:policy` is a new generator. `php artisan rest:policy PostPolicy --model=Post` writes `app/Policies/PostPolicy.php`, a policy that allows every ability: `viewAny()`, `view()`, `create()`, `update()` and `delete()` return `true` for a signed-in user. For a model that uses `SoftDeletes`, `restore()` and `forceDelete()` are added and return `true`. Edit the policy before production.
- The user parameter has the type of the model of the user provider of the default guard (`auth.providers.<provider>.model`), or `App\Models\User` when it is not set. In the policy of the user model itself, the second parameter is named `$model`.
- Without `--model`, the model is guessed from the class name: `PostPolicy` gives `App\Models\Post`, `Admin/InvoicePolicy` gives `App\Models\Admin\Invoice`, and `LearningResourcePolicy` gives `App\Models\LearningResource`. When the command runs interactively, it asks for the model. When no model is given or guessed, or the model does not exist, the command stops with exit code 1 before any file is written.
- When Gate already finds another policy for the model, through `Gate::policy()`, `#[UsePolicy]` or the naming convention, the command prints `The model [App\Models\Post] already has the policy [App\Policies\ContentPolicy].`, writes nothing and exits with 0. With `--force`, it writes the policy and warns that Gate still uses the other one: register the new policy with `Gate::policy()` to use it.

Metrics:

- `rest:metric` is a new generator. `php artisan rest:metric OrdersByStatus --type=partition --group-by=status` writes `app/Rest/Metrics/OrdersByStatus.php`. `--type` is `value`, `trend`, `partition`, `progress`, `table` or `custom`, and the class overrides only what its type needs:
  - `value`: `return $this->count($query);`, without ranges.
  - `trend`: `return $this->countByDays($query);`, with the ranges `7 => '7 days'`, `30 => '30 days'` and `90 => '90 days'`. It counts by `created_at`: on a resource that does not declare that field as `Date` or `DateTime`, pass another field to `countByDays()`.
  - `partition`: `return $this->count($query, 'status');`, with the field of `--group-by`.
  - `progress`: `return $this->count($query, target: 100);`.
  - `table`: `return $this->rows($query, 'channel', ['count' => TableColumn::count()]);`, with the field of `--group-by`.
  - `custom`: a class that extends `Metric`, whose `type()` is the class name in kebab case (`OrderBacklog` gives `order-backlog`) and whose `calculate()` returns `new ValueResult($query->count())`. Return your own `MetricResult` instead.
- Declare the class in `metrics()` of a resource, for example `OrdersByStatus::make()`.
- When the command runs interactively, it asks `Which type of metric?` when `--type` is missing, then `Which field should the metric group by?` for a partition or a table when `--group-by` is missing. With `--no-interaction`, a metric without `--type` is a `value` metric.
- A partition or a table without a field, an unknown type and a field name with characters other than letters, digits and underscores stop the command with exit code 1 before any file is written. The other types ignore `--group-by` and warn.

Published stubs:

- The generators read the stubs that `php artisan stub:publish` copies to `stubs/rest.<name>.stub`, and fall back to the package stubs. Before, they ignored them. The stubs published under 2.x declare untyped properties such as `public static $model`, which are a fatal error in 3.0 (see [Native types](#native-types)): delete your `stubs/rest.*.stub` files, or publish them again with `php artisan stub:publish --force` after you have saved the Laravel stubs that you customised.
- The `stubs/rest/*.stub` files that versions before 2.14 used are not read.
- `rest:metric` reads one stub per type: `rest.metric-value.stub`, `rest.metric-trend.stub`, `rest.metric-partition.stub`, `rest.metric-progress.stub`, `rest.metric-table.stub`, and `rest.metric.stub` for `custom`.
- A published stub keeps the placeholders that the generator fills: `{{ namespace }}` and `{{ class }}` in each stub, `{{ namespacedModel }}`, `{{ model }}`, `{{ imports }}`, `{{ fields }}` and `{{ relations }}` in `rest.resource.stub`, `{{ namespacedResource }}` and `{{ resource }}` in `rest.controller.stub`, `{{ namespacedModel }}`, `{{ namespacedUserModel }}`, `{{ model }}`, `{{ modelVariable }}`, `{{ user }}` and `{{ softDeleteMethods }}` in `rest.policy.stub`, `{{ groupBy }}` in `rest.metric-partition.stub` and `rest.metric-table.stub`, and `{{ type }}` in `rest.metric.stub`. Otherwise the command throws `Lomkit\Rest\Exceptions\InvalidStubException`, which names the stub and the missing placeholder.

### Quick start

`rest:quick-start` exposes the models that you choose, behind authentication, and checks the result before it reports success:

```bash
php artisan rest:quick-start
php artisan rest:quick-start --no-interaction --model=Post --model=Tag --install-api
php artisan rest:quick-start --no-interaction --model=Post --guard=api --install-api
```

- The command asks `Which models should the API expose?` and offers the models of `app/Models`, or of `app` when that directory does not exist, with none selected. With `--no-interaction`, or when no terminal can answer, pass each model with `--model`: without it, the command stops with exit code 1 and writes nothing. Before, it always exposed `App\Models\User`.
- Each model must exist and have a table, and two models whose routes the command adds must not get the same resource name, such as `App\Models\Note` and `App\Models\Archive\Note`, which would both be `notes`. Otherwise the command stops with exit code 1 before any file is written, and names the models.
- For each model, it writes the resource with the fields and relations of the table, as `rest:resource --generate` does, the controller, and a policy that allows every ability, as `rest:policy` does, when Gate finds no policy for the model. It creates the base resource and the base controller when they are missing. The relations between the models of one run are generated. A relation to a model that is not exposed is skipped and reported: `Skipped: Post.author: no resource for App\Models\User. Rerun with --model=User to expose users.`
- The policy is written in `app/Policies`. When Gate finds no policy for a model and would not discover the policy that the command writes, for example for a model outside the namespace of the application, the command stops with exit code 1 before any file is written: register a policy for the model with `Gate::policy()`, then run the command again.
- The routes that the command adds use the `sanctum` guard. Pass `--guard` to use another guard:
  - `sanctum` uses Laravel Sanctum.
  - `api` uses Laravel Passport when `config/auth.php` does not define it, or defines it with the `passport` driver.
  - Any other guard that `config/auth.php` defines, `api` with another driver included, is used as it is.
  - Any other name stops the command with exit code 1 before it writes anything: `The [admin] guard is not defined in config/auth.php.`
- When `routes/api.php` does not exist, the command asks before it runs `php artisan install:api`, which installs Laravel Sanctum, or `php artisan install:api --passport` for Laravel Passport. With another guard, it also runs `install:api` to create `routes/api.php`, and says that it installs Laravel Sanctum. When `routes/api.php` exists, the command adds at least one route and the package of the guard is not installed, it asks `Laravel Sanctum is not installed. Run php artisan install:api now to install it?` or `Laravel Passport is not installed. Run php artisan install:api --passport now to install it?` instead. In this case the install command installs the package, keeps `routes/api.php` and prints `API routes file already exists.`: the command says before the call that the file is kept, and goes on when the install command exits with 0. Laravel Sanctum counts as installed when the `sanctum` guard is defined, and Laravel Passport when the `Laravel\Passport\Passport` class exists. `--install-api` runs the install command of the guard without asking in both cases. With `--no-interaction` or without a terminal, for example in CI, and without `--install-api`, or when you decline, the command stops with exit code 1 and writes nothing. The command no longer edits `bootstrap/app.php`: `install:api` registers `routes/api.php`.
- When an install is needed, `--guard` is not passed and a terminal can answer, the command first asks `Which guard should protect the API routes?`, also with `--install-api`. It offers `sanctum (Laravel Sanctum)`, the default, `api (Laravel Passport)`, then the other guards of `config/auth.php`. Then it asks to run the install command only when the chosen guard needs it, and `--install-api` skips that question only. Pass `--guard` to skip the guard question. Without a terminal or with `--no-interaction`, the guard is `sanctum`. When nothing needs to be installed, the command asks nothing.
- Laravel Passport needs an `api` guard with the `passport` driver in `config/auth.php`, which `install:api --passport` does not add. When this guard is still not defined after the install, the command prints `Define the api guard with the passport driver in config/auth.php.`, and the check in a new process reports the missing guard. The command never edits `config/auth.php`.
- It appends one route per model to `routes/api.php`, behind the `auth` middleware of the guard, `auth:sanctum` by default, and adds the `use` imports of the classes it names:

  ```php
  Rest::resource('posts', PostsController::class)
      ->middleware('auth:sanctum');
  ```

  A controller that `routes/api.php` already names, by its full name, an import, a group import, an alias or an imported namespace, is not added again. Each import goes among the existing ones, group imports included, where the `ordered_imports` rule of the Pint `laravel` preset sorts it, and the existing imports stay as they are. A file without imports gets them after `declare(strict_types=1);`. Before, the route had no middleware.
- When the routes of the application are cached, the command stops with exit code 1 before it asks anything or writes a file, because the routes that it adds would not be served: run `php artisan route:clear`, then run the command again.
- Before it writes anything, the command checks that no route of the application already answers the URIs of the new routes under the prefix of the API routes, or uses their names, such as `posts.destroy` from `Route::apiResource('posts', ...)`. Otherwise it lists these routes and stops with exit code 1: rename or remove them, or leave their models out.
- Then it checks the result in a new PHP process: each controller has routes, each route is behind an authentication middleware whose guards exist, and Gate finds a policy for each model. It prints `checks (fresh process) ... 10 routes authenticated, 2 policies found`. When a check fails, the command lists the problems, the skipped relations and the policy reminder, and stops with exit code 1. The files it wrote stay, and the next run keeps them. Before, the command always exited with 0. It does not check `perimeterQuery()` or the row checks of actions: run `php artisan rest:check` for these.
- An existing class is never changed: the command reports it as `kept`. A second run prints `kept` on every line and exits with 0.
- The command never edits the user model. When the user model does not use the `HasApiTokens` trait of the package of the guard, `Laravel\Sanctum\HasApiTokens` or `Laravel\Passport\HasApiTokens`, it prints a warning. It ends with a command that creates a token, with `plainTextToken` for Laravel Sanctum or `accessToken` for Laravel Passport, a `curl` request to the search route that the application registered for the first model, with its API prefix, and, when it wrote policies, a reminder that they allow every ability: edit them before production. With another guard, it prints no warning and no token command: it says `Authenticate with the <guard> guard to call the API.`, for example `Authenticate with the web guard to call the API.` with `--guard=web`, and the `curl` request has no `Authorization` header. When the run adds no route, the warning and the token command follow the guard that the existing routes of the models name in `->middleware('auth:<guard>')`: `--guard` only sets the guard of the routes to add. When the command finds no such guard, for example for routes in a group, it uses `sanctum`.
- The generated classes use the root namespace of the application, such as `MyApp\`. Before, the command replaced `App\` in the generated files, which gave `MyMyApp\`.
