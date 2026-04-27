<?php

namespace Tablar\CrudGenerator;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Class ModelGenerator.
 *
 * Builds Eloquent relationship declarations + property docblocks by
 * inspecting the database schema. Driver-agnostic: relies entirely on
 * Laravel 11+ `Schema::getForeignKeys()`, `Schema::getIndexes()`, and
 * `Schema::getTables()`. Works against MySQL, MariaDB, PostgreSQL,
 * SQLite, and SQL Server alike.
 */
class ModelGenerator
{
    private ?string $functions = null;

    private string $properties;

    public function __construct(
        private string $table,
        string $properties,
        private string $modelNamespace = 'App',
    ) {
        $this->properties = $properties;
        $this->_init();
    }

    /**
     * Get all the eloquent relations.
     *
     * @return array{0: ?string, 1: string}
     */
    public function getEloquentRelations(): array
    {
        return [$this->functions, $this->properties];
    }

    private function _init(): void
    {
        foreach ($this->_getTableRelations() as $relation) {
            if ($relation->ref) {
                $tableKeys = $this->_getTableKeys($relation->ref_table);
                $eloquent = $this->_getEloquent($relation, $tableKeys);
            } else {
                $eloquent = 'hasOne';
            }

            $this->functions .= $this->_getFunction($eloquent, $relation->ref_table, $relation->foreign_key, $relation->local_key);
        }
    }

    /**
     * Decide hasOne vs hasMany based on the reference table's index shape.
     *
     * @param  array<int, array<string, mixed>>  $tableKeys  output of Schema::getIndexes()
     */
    private function _getEloquent(object $relation, array $tableKeys): string
    {
        $eloquent = 'hasMany';

        foreach ($tableKeys as $idx) {
            $columns = $idx['columns'] ?? [];
            if (! in_array($relation->foreign_key, $columns, true)) {
                continue;
            }

            if (! empty($idx['primary'])) {
                $eloquent = 'hasOne';
            } elseif (! empty($idx['unique']) && ($columns[0] ?? null) === $relation->foreign_key) {
                $eloquent = 'hasOne';
            }
        }

        return $eloquent;
    }

    private function _getFunction(string $relation, string $table, string $foreign_key, string $local_key): string
    {
        [$model, $relationName] = $this->_getModelName($table, $relation);
        $relClass = ucfirst($relation);

        switch ($relation) {
            case 'hasOne':
                $this->properties .= "\n * @property $model $$relationName";
                break;
            case 'hasMany':
                $this->properties .= "\n * @property ".$model.'[] $'.$relationName;
                break;
        }

        return '
    /**
     * @return \Illuminate\Database\Eloquent\Relations\\'.$relClass.'
     */
    public function '.$relationName.'()
    {
        return $this->'.$relation.'(\''.$this->modelNamespace.'\\'.$model.'\', \''.$foreign_key.'\', \''.$local_key.'\');
    }
    ';
    }

    /**
     * @return array{0: string, 1: string} [studly model name, camel relation name]
     */
    private function _getModelName(string $name, string $relation): array
    {
        $class = Str::studly(Str::singular($name));
        $relationName = match ($relation) {
            'hasOne' => Str::camel(Str::singular($name)),
            'hasMany' => Str::camel(Str::plural($name)),
            default => '',
        };

        return [$class, $relationName];
    }

    /**
     * Resolve foreign-key relations driving this table, in both directions.
     *
     * - ref=1: this table is referenced by another (potential hasMany/hasOne)
     * - ref=0: this table references another (potential belongsTo, modeled
     *   as hasOne in the original code path — preserved for back-compat)
     *
     * @return array<int, object{ref_table:string, foreign_key:string, local_key:string, ref:string}>
     */
    private function _getTableRelations(): array
    {
        $relations = [];

        // Outbound: this table → other table (ref=0)
        foreach (Schema::getForeignKeys($this->table) as $fk) {
            $relations[] = (object) [
                'ref_table' => $fk['foreign_table'],
                'foreign_key' => $fk['columns'][0] ?? '',
                'local_key' => $fk['foreign_columns'][0] ?? '',
                'ref' => '0',
            ];
        }

        // Inbound: other table → this table (ref=1)
        foreach (Schema::getTables() as $tbl) {
            $name = $tbl['name'] ?? null;
            if ($name === null || $name === $this->table) {
                continue;
            }
            foreach (Schema::getForeignKeys($name) as $fk) {
                if (($fk['foreign_table'] ?? null) !== $this->table) {
                    continue;
                }
                $relations[] = (object) [
                    'ref_table' => $name,
                    'foreign_key' => $fk['columns'][0] ?? '',
                    'local_key' => $fk['foreign_columns'][0] ?? '',
                    'ref' => '1',
                ];
            }
        }

        usort($relations, static fn (object $a, object $b): int => strcmp($a->ref_table, $b->ref_table));

        return $relations;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function _getTableKeys(string $table): array
    {
        return Schema::getIndexes($table);
    }
}
