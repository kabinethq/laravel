<?php

namespace Kabinet\Laravel\Ports;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Kabinet\Ports\Relations;

/**
 * Relationships as the Eloquent model's relation methods: Eloquent keeps no other metadata, so what a
 * relation is comes from the object its method returns.
 */
final class EloquentRelations implements Relations
{
    public function many(string $model, string $relation): ?array
    {
        $related = self::declares($model, $relation) ? (new $model)->{$relation}() : null;

        return match (true) {
            // Morph-to-many is a BelongsToMany too.
            $related instanceof BelongsToMany => ['model' => $related->getRelated()::class, 'links' => true, 'foreign_key' => null, 'pivot' => true],
            $related instanceof MorphMany => ['model' => $related->getRelated()::class, 'links' => false, 'foreign_key' => null, 'keys' => [$related->getMorphType(), $related->getForeignKeyName()]],
            $related instanceof HasMany => ['model' => $related->getRelated()::class, 'links' => false, 'foreign_key' => $related->getForeignKeyName()],
            default => null,
        };
    }

    /**
     * Whether `relation` is a method the app's model declares, public and without required parameters: only
     * such a method is called to see what it returns. Eloquent's own (`save`, `delete`) never are.
     */
    private static function declares(string $model, string $relation): bool
    {
        if (! method_exists($model, $relation)) {
            return false;
        }
        $method = new \ReflectionMethod($model, $relation);

        return $method->isPublic() && ! $method->isStatic() && $method->getNumberOfRequiredParameters() === 0
            && ! str_starts_with($method->getDeclaringClass()->getName(), 'Illuminate\\');
    }

    public function within(object $query, object $parent, string $relation): object
    {
        $related = $parent->{$relation}();
        $key = $related->getRelated()->getQualifiedKeyName();

        return $query->whereIn($key, $related->getQuery()->select($key));
    }

    public function ownsOne(string $model, string $relation): bool
    {
        $related = self::declares($model, $relation) ? (new $model)->{$relation}() : null;

        return $related instanceof HasOne || $related instanceof MorphOne;
    }

    public function one(object $parent, string $relation): object
    {
        // A new one (none yet, or `withDefault()`'s) is tied to the parent's key as it is now: a record read
        // before its parent was saved had none.
        $related = $parent->getRelationValue($relation);
        if ($related === null || ! $related->exists) {
            $related = $parent->{$relation}()->make($related?->getAttributes() ?? []);
        }
        $parent->setRelation($relation, $related);

        return $related;
    }

    /**
     * The relation's own keys by name, and what `withAttributes()` adds (Laravel 12+). Never the attributes of
     * a `make()`: those hold the related model's defaults too, which would overwrite the values being saved.
     */
    public function joining(object $parent, string $relation): array
    {
        $related = $parent->{$relation}();
        if ($related instanceof BelongsToMany) {
            return [];
        }

        // Not `??`: before `withAttributes()` the builder has no such property, and its `__get` throws.
        $query = $related->getQuery();

        return [
            ...(property_exists($query, 'pendingAttributes') ? $query->pendingAttributes : []),
            $related->getForeignKeyName() => $related->getParentKey(),
            ...($related instanceof MorphMany ? [$related->getMorphType() => $related->getMorphClass()] : []),
        ];
    }

    public function attach(object $parent, string $relation, array $records, array $pivot = []): void
    {
        $related = $parent->{$relation}();
        $keys = array_map(fn (Model $record) => $record->getAttribute($related->getRelatedKeyName()), $records);
        // Only the new links get `pivot`: syncing it would overwrite the values of those already there.
        $linked = $related->newPivotQuery()->whereIn($related->getRelatedPivotKeyName(), $keys)->pluck($related->getRelatedPivotKeyName())->all();
        $new = array_values(array_diff($keys, $linked));
        if ($new !== []) {
            $related->attach($new, $pivot);
        }
    }

    public function updatePivot(object $parent, string $relation, object $record, array $values): void
    {
        $related = $parent->{$relation}();
        $related->updateExistingPivot($record->getAttribute($related->getRelatedKeyName()), $values);
    }

    /** Through the relation's own pivot model (`using`), so its casts apply. */
    public function pivots(object $parent, string $relation, array $records, array $columns): array
    {
        $related = $parent->{$relation}();
        $key = $related->getRelatedKeyName();
        $linked = $related->withPivot($columns)
            ->whereIn($related->getRelated()->qualifyColumn($key), array_map(fn (Model $record) => $record->getAttribute($key), $records))
            ->get()->keyBy($key);

        return array_map(
            fn (Model $record) => $linked->get($record->getAttribute($key))?->getRelation($related->getPivotAccessor())->only($columns),
            $records,
        );
    }

    public function detach(object $parent, string $relation, array $records): void
    {
        $related = $parent->{$relation}();
        $related->detach(array_map(fn (Model $record) => $record->getAttribute($related->getRelatedKeyName()), $records));
    }

    public function query(string $model, string $relation): object
    {
        return (new $model)->{$relation}()->getRelated()->newQuery();
    }

    public function eagerLoad(object $query, string $relation, Closure $scope): void
    {
        $query->with(self::scoped($relation, $scope));
    }

    public function load(object $record, string $relation, Closure $scope): void
    {
        $record->load(self::scoped($relation, $scope));
    }

    public function loaded(object $record, string $relation): object|array|null
    {
        $related = $record->getRelation($relation);

        return $related instanceof \Illuminate\Support\Collection ? $related->all() : $related;
    }

    private static function scoped(string $relation, Closure $scope): array
    {
        return [$relation => fn (Relation $related) => $scope($related->getQuery())];
    }

    public function morphType(string $model): string
    {
        return (new $model)->getMorphClass();
    }
}
