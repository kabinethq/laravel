<?php

namespace Kabinet\Laravel\Ports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Kabinet\Ports\Queries;

/** Queries as Eloquent builders: what the app's closures (scopes, metrics, handlers) get too. */
final class EloquentQueries implements Queries
{
    public function query(string $model): object
    {
        return $model::query();
    }

    public function model(object $query): string
    {
        return $query->getModel()::class;
    }

    public function where(object $query, string $column, string $operator, mixed $value): void
    {
        $query->where($column, $operator, $value);
    }

    public function group(object $query, Closure $conditions): void
    {
        $query->where(fn (Builder $group) => $conditions($group));
    }

    public function contains(object $query, string $column, string $term): void
    {
        self::like($query, $column, self::pattern($term));
    }

    public function search(object $query, string $term, array $columns, Closure $scope): void
    {
        $pattern = self::pattern($term);
        $query->where(function (Builder $any) use ($term, $columns, $scope, $pattern) {
            foreach ($columns as $column) {
                if (str_contains($column, '.')) {
                    [$relation, $title] = explode('.', $column, 2);
                    $any->orWhereHas($relation, fn (Builder $related) => self::like($scope($related), $title, $pattern));
                } else {
                    self::like($any, $column, $pattern, 'or');
                }
            }
            $model = $any->getModel();
            if (self::canBe($model, $term)) {
                $any->orWhere($model->getQualifiedKeyName(), $term);
            }
        });
    }

    public function orderBy(object $query, string $column, bool $descending = false, ?Closure $scope = null): void
    {
        if (str_contains($column, '.')) {
            // `(select title from topics where topics.id = posts.topic_id)`: what `whereHas` builds, so a relation
            // to the model's own table gets its alias too.
            [$name, $title] = explode('.', $column, 2);
            $relation = $query->getModel()->{$name}();
            $related = $relation->getRelated()->newQuery();
            $column = $relation->getRelationExistenceQuery($scope === null ? $related : $scope($related), $query, [$title]);
        }
        $query->orderBy($column, $descending ? 'desc' : 'asc');
    }

    public function orderByKey(object $query): void
    {
        $query->orderBy($query->getModel()->getQualifiedKeyName());
    }

    public function unordered(object $query): object
    {
        return (clone $query)->reorder();
    }

    public function copy(object $query): object
    {
        return clone $query;
    }

    public function lock(object $query): void
    {
        $query->lockForUpdate();
    }

    public function trashed(object $query, string $which): void
    {
        $which === 'only' ? $query->onlyTrashed() : $query->withTrashed();
    }

    /** A key must never reach SQL unchecked: Postgres fails `id = 'abc'` on a bigint or uuid column with an error, not with "no rows". */
    public function find(object $query, mixed $key): ?object
    {
        // A number is not a key, even where the table stores integers: `"3"` is, `3` isn't.
        if (! is_string($key)) {
            return null;
        }
        $model = $query->getModel();
        if ($model->getKeyType() === 'int' && ! self::canBe($model, $key)) {
            return null;
        }
        try {
            // Laravel's own check for UUID/ULID keys (`HasUuids`, `HasUlids`) lives in route binding;
            // naming the key column keeps a custom route key (a slug) out of it.
            $record = $model->resolveRouteBindingQuery($query, $key, $model->getKeyName())->first();
        } catch (ModelNotFoundException) {
            return null;
        } catch (QueryException $failure) {
            // SQLSTATE class 22 (data exception): a key the column can't hold, such as `abc` for a uuid column of a
            // model without `HasUuids` on Postgres.
            // ponytail: inside a transaction Postgres has aborted it by now; a savepoint if that ever needs to go on.
            if (str_starts_with((string) $failure->getCode(), '22')) {
                return null;
            }
            throw $failure;
        }

        // Postgres matches a uuid case-insensitively; only the spelling the record itself answers with names it.
        return $record !== null && (string) $record->getKey() === $key ? $record : null;
    }

    public function keys(object $query): array
    {
        return $query->pluck($query->getModel()->getQualifiedKeyName())->map(fn ($key) => (string) $key)->all();
    }

    public function page(object $query, int $perPage, int $page): array
    {
        $paginator = $query->paginate($perPage, page: $page);

        return [$paginator->items(), $paginator->total()];
    }

    public function take(object $query, int $limit): array
    {
        return $query->limit($limit)->get()->all();
    }

    public function each(object $query): iterable
    {
        return $query->cursor();
    }

    public function aggregate(object $query, string $function, string $column): mixed
    {
        return $query->toBase()->aggregate($function, [$column]);
    }

    public function count(object $query): int
    {
        return $query->count();
    }

    /** `toBase`: the raw column, not the model's cast of it (an enum can't be an array key). */
    public function countBy(object $query, string $column): array
    {
        return $query->toBase()->selectRaw('count(*) as value')->addSelect($column)->groupBy($column)->pluck('value', $column)->all();
    }

    /** A substring pattern where `%`, `_` and `!` in `term` are literal: `!` escapes, as `like` says. */
    private static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Whether `term` is spelled as a key of `model` is on the wire: an integer's own spelling that
     * fits a bigint (no "+7", " 7", "07"), or a lowercase UUID. Anything else names no record.
     */
    private static function canBe(Model $model, string $term): bool
    {
        if ($model->getKeyType() === 'int') {
            return (string) filter_var($term, FILTER_VALIDATE_INT) === $term;
        }

        return in_array(HasUuids::class, class_uses_recursive($model), true) && Str::isUuid($term) && strtolower($term) === $term;
    }

    /**
     * Case-insensitive `like` with its escape named: SQLite has no default one, so every database gets the same.
     * Not Laravel 11's `whereLike`, which can't name it.
     */
    private static function like(Builder $query, string $column, string $pattern, string $boolean = 'and'): Builder
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
        $like = $query->getConnection()->getDriverName() === 'pgsql' ? "{$wrapped}::text ilike ?" : "{$wrapped} like ?";

        return $query->whereRaw($like." escape '!'", [$pattern], $boolean);
    }
}
