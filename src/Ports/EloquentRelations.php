<?php

namespace Kabinet\Laravel\Ports;

use Closure;
use Illuminate\Database\Eloquent\Relations\Relation;
use Kabinet\Ports\Relations;

/** Belongs-to relationships as the Eloquent model's relation methods. */
final class EloquentRelations implements Relations
{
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

    public function loaded(object $record, string $relation): ?object
    {
        return $record->getRelation($relation);
    }

    private static function scoped(string $relation, Closure $scope): array
    {
        return [$relation => fn (Relation $related) => $scope($related->getQuery())];
    }
}
