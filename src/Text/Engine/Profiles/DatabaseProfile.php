<?php

namespace Lomkit\Rest\Text\Engine\Profiles;

use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Scout\Attributes\SearchUsingFullText;
use Laravel\Scout\Builder;
use Laravel\Scout\Engines\DatabaseEngine;
use Lomkit\Rest\Exceptions\InvalidTextSearchException;
use Lomkit\Rest\Exceptions\TotalsComputationException;
use Lomkit\Rest\Fields\Field;
use Lomkit\Rest\Query\Totals\SqlTotals;
use Lomkit\Rest\Text\Engine\EnginePage;
use Lomkit\Rest\Text\Engine\Groups\EloquentFilter;
use Lomkit\Rest\Text\Engine\Groups\FilterTree;
use Lomkit\Rest\Text\Engine\RowRestriction;
use Lomkit\Rest\Text\Engine\ScoutModel;
use Lomkit\Rest\Text\Engine\Totals\EngineTotals;
use Lomkit\Rest\Text\TextTarget;
use ReflectionMethod;

final readonly class DatabaseProfile implements AppliesRowRestrictions, ComparesColumns, ComputesTotals, FiltersWithGroups, ListsWithoutText, RanksByKey, ReadsTypedWords
{
    use MeasuresNumbers;
    use PlainLiterals;

    /** The connections whose LIKE reads a backslash as its escape character by default. */
    private const array BACKSLASH_LIKE = ['mysql', 'mariadb', 'pgsql'];

    public function __construct(private DatabaseEngine $engine) {}

    #[\Override]
    public function name(): string
    {
        return $this->engine::class;
    }

    #[\Override]
    public function operators(Field $attribute): array
    {
        return EngineOperators::for($attribute);
    }

    #[\Override]
    public function sortKeys(): int
    {
        return PHP_INT_MAX;
    }

    #[\Override]
    public function ownedOptions(): array
    {
        return [];
    }

    #[\Override]
    public function matchAll(): string
    {
        return '';
    }

    #[\Override]
    public function listSortKeys(): int
    {
        return PHP_INT_MAX;
    }

    /**
     * A full-text column reads the typed words as its own syntax (MySQL boolean mode throws on `@`), and the LIKE escapes would change its matches.
     */
    #[\Override]
    public function ensureTypedWordsUsableBy(TextTarget $target): void
    {
        $model = $target->model;

        if (method_exists($model, 'toSearchableArray') && (new ReflectionMethod($model, 'toSearchableArray'))->getAttributes(SearchUsingFullText::class) !== []) {
            throw InvalidTextSearchException::fullTextTypedWords($target->resource, $model::class);
        }
    }

    /**
     * Scout puts the text in a LIKE pattern as it is: escape its wildcards where the LIKE of the connection reads a backslash as its escape character.
     * SQLite and SQL Server have none by default, and neither has MySQL in the NO_BACKSLASH_ESCAPES mode, so there the wildcards stay.
     */
    #[\Override]
    public function typedWords(string $words, ScoutModel $model): string
    {
        $connection = $model->model()->getConnection();

        if (! in_array($connection->getDriverName(), self::BACKSLASH_LIKE, true) || self::withoutBackslashEscapes($connection->getConfig('modes'))) {
            return $words;
        }

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $words);
    }

    #[\Override]
    public function filterGroups(Builder $builder, FilterTree $tree): void
    {
        $builder->query(fn (EloquentBuilder $query) => EloquentFilter::apply($query, $tree));
    }

    #[\Override]
    public function exactTotal(): bool
    {
        return true;
    }

    #[\Override]
    public function maxPageSize(): ?int
    {
        return null;
    }

    #[\Override]
    public function window(): ?int
    {
        return null;
    }

    #[\Override]
    public function ensureUsableBy(TextTarget $target): void {}

    #[\Override]
    public function page(Builder $builder, ScoutModel $model, int $perPage, int $page): EnginePage
    {
        return $this->read($builder, $model, $perPage, $page, null);
    }

    #[\Override]
    public function restrictedPage(Builder $builder, ScoutModel $model, int $perPage, int $page, RowRestriction $rows): EnginePage
    {
        return $this->read($builder, $model, $perPage, $page, $rows);
    }

    /** @internal */
    #[\Override]
    public function totalsOptions(): array
    {
        return [];
    }

    /** @internal */
    #[\Override]
    public function ensureTotalsUsableBy(TextTarget $target): void {}

    /** @internal */
    #[\Override]
    public function totalsPage(Builder $builder, ScoutModel $model, int $perPage, int $page, ?EngineTotals $totals, ?RowRestriction $rows = null): EnginePage
    {
        $query = null;
        $result = $this->read($builder, $model, $perPage, $page, $rows, static function (EloquentBuilder $read) use (&$query): void {
            $query = $read;
        });

        if ($totals === null) {
            return $result;
        }

        if (! $query instanceof EloquentBuilder) {
            throw TotalsComputationException::uncapturedQuery($totals->resource, $totals->engine);
        }

        return $result->withTotals((new SqlTotals($totals->node))->of($query));
    }

    #[\Override]
    public function reachable(ScoutModel $model): int
    {
        return PHP_INT_MAX;
    }

    /**
     * @param  Builder<Model>  $builder
     * @param  (Closure(EloquentBuilder<Model>): void)|null  $capture
     */
    private function read(Builder $builder, ScoutModel $model, int $perPage, int $page, ?RowRestriction $rows, ?Closure $capture = null): EnginePage
    {
        $groups = $builder->queryCallback;

        $builder->query(function (EloquentBuilder $query) use ($model, $rows, $groups, $capture): EloquentBuilder {
            if ($groups !== null) {
                $groups($query);
            }

            $query->select($model->keyColumn())->setEagerLoads([]);
            $rows?->apply($query);

            if ($capture !== null) {
                $capture($query);
            }

            return $query;
        });

        $paginator = $this->engine->paginate($builder, $perPage, $page);
        $keys = array_map(fn (mixed $row): int|string => $row instanceof Model ? $model->keyOf($row) : $model->key($row), $paginator->items());

        return new EnginePage(array_values($keys), $paginator->total());
    }

    private static function withoutBackslashEscapes(mixed $modes): bool
    {
        if (! is_array($modes)) {
            return false;
        }

        foreach ($modes as $mode) {
            if (is_string($mode) && strtoupper(trim($mode)) === 'NO_BACKSLASH_ESCAPES') {
                return true;
            }
        }

        return false;
    }
}
