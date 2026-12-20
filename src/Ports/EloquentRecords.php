<?php

namespace Kabinet\Laravel\Ports;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Kabinet\Ports\Records;
use RuntimeException;
use Throwable;

/** Records as Eloquent models. */
final class EloquentRecords implements Records
{
    public function make(string $model): object
    {
        return new $model;
    }

    public function key(object $record): string
    {
        return (string) $record->getKey();
    }

    public function keyName(string|object $model): string
    {
        return (is_string($model) ? new $model : $model)->getKeyName();
    }

    public function exists(object $record): bool
    {
        return $record->exists;
    }

    /**
     * `attributesToArray`, so the model's `$hidden` columns never leak, and what the model's `kabinetValues()`
     * adds: values that aren't columns, for the panel only. `$appends` would put them, and their queries, in
     * every JSON of the model.
     */
    public function values(object $record): array
    {
        $values = $record->attributesToArray();

        return method_exists($record, 'kabinetValues') ? [...$values, ...$record->kabinetValues()] : $values;
    }

    public function stored(object $record): array
    {
        return $record->getRawOriginal();
    }

    public function has(object $record, string $column): bool
    {
        return array_key_exists($column, $record->getAttributes());
    }

    public function get(object $record, string $column): mixed
    {
        return $record->getAttribute($column);
    }

    public function fill(object $record, array $values): void
    {
        $record->forceFill($values);
    }

    public function save(object $record): void
    {
        $record->save() || self::cancelled('save', $record);
    }

    public function refresh(object $record): void
    {
        $record->refresh();
    }

    public function fresh(object $record): ?object
    {
        return $record->fresh();
    }

    public function delete(object $record, bool $force): void
    {
        // A model without `SoftDeletes` has `forceDelete` too: a plain delete.
        ($force ? $record->forceDelete() : $record->delete()) === false && self::cancelled('delete', $record);
    }

    public function restore(object $record): void
    {
        $record->restore() || self::cancelled('restore', $record);
    }

    /**
     * A model event (`saving`, `deleting`, …) returned false: Eloquent changes nothing and says so only by its
     * answer. The panel would report a change that never happened, and finish what goes with it (files, events).
     */
    private static function cancelled(string $what, Model $record): never
    {
        throw new RuntimeException('kabinet: a model event cancelled the '.$what.' of '.$record::class.'.');
    }

    public function trashed(object $record): bool
    {
        return method_exists($record, 'trashed') && $record->trashed();
    }

    public function softDeletes(string $model): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($model), true);
    }

    public function nullable(object $record): array
    {
        $connection = $record->getConnection();
        $schema = $connection->getSchemaBuilder();
        if (method_exists($schema, 'getColumns')) {
            return array_column($schema->getColumns($record->getTable()), 'nullable', 'name');
        }

        // ponytail: Laravel before 10.3x has no getColumns(); this goes once the minimum is 12.
        $table = $connection->getTablePrefix().$record->getTable();
        $rows = match ($connection->getDriverName()) {
            'sqlite' => $connection->select('select name, "notnull" = 0 as nullable from pragma_table_info(?)', [$table]),
            'pgsql' => $connection->select("select column_name as name, is_nullable = 'YES' as nullable from information_schema.columns where table_schema = current_schema() and table_name = ?", [$table]),
            'mysql', 'mariadb' => $connection->select("select column_name as name, is_nullable = 'YES' as nullable from information_schema.columns where table_schema = database() and table_name = ?", [$table]),
            default => $connection->select("select column_name as name, case when is_nullable = 'YES' then 1 else 0 end as nullable from information_schema.columns where table_name = ?", [$table]),
        };

        return array_map('boolval', array_column(array_map(fn ($row) => (array) $row, $rows), 'nullable', 'name'));
    }

    public function isInteger(object $record, string $column): bool
    {
        return $record->hasCast($column, ['int', 'integer']);
    }

    /** As Laravel's `unique` rule checks it: on the table, not through the model's scopes, so the trash counts. */
    public function taken(string $model, string $column, mixed $value, ?object $except, array $where = []): bool
    {
        /** @var Model $instance */
        $instance = new $model;
        $rows = $instance->getConnection()->table($instance->getTable())->where($column, '=', $value);
        foreach ($where as $other => $its) {
            // `where(…, '=', null)` is Laravel's `whereNull`: a row without a value shares "none".
            $rows->where($other, '=', $its);
        }
        if ($except?->exists) {
            $rows->where($except->getKeyName(), '<>', $except->getKey());
        }

        return $rows->exists();
    }

    public function onPurge(string $model, Closure $purged): void
    {
        $this->softDeletes($model) ? $model::forceDeleted($purged) : $model::deleted($purged);
    }

    public function transaction(Closure $work): mixed
    {
        return DB::transaction($work);
    }

    public function afterCommit(Closure $then): void
    {
        DB::afterCommit($then);
    }

    /** SQLSTATE class 23 (integrity constraint violation) is standard SQL; on a delete it can only be a foreign key. */
    public function inUse(Throwable $failure): bool
    {
        return $failure instanceof QueryException && str_starts_with((string) $failure->getCode(), '23');
    }
}
