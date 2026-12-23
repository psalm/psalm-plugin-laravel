<?php declare(strict_types=1);

use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;

function consume_string(string $value): void { echo $value; }

/**
 * @param list<string> $value
 */
function consume_string_list(array $value): void { echo implode(",", $value); }

/**
 * The facade's generated `@method static array ...` tags are dropped for the `@mixin Schema\Builder` real
 * methods, so Builder's types apply. Where Laravel's Builder docblock contradicts the driver processors
 * (or is absent), stubs/common/Database/Schema/Builder.phpstub declares the runtime-true shape.
 */
function schema_facade_introspection_resolves_through_builder(): void
{
    foreach (Schema::getTables() as $table) {
        consume_string($table['name']);
    }

    foreach (Schema::getViews('main') as $view) {
        consume_string($view['name']);
    }

    consume_string_list(Schema::getTableListing());
}

/** SQL Server's `sys.sql_modules.definition` is NULL for encrypted views; Laravel documents `string`. */
function schema_facade_get_views_definition_may_be_null(): bool
{
    foreach (Schema::getViews() as $view) {
        if ($view['definition'] === null) {
            return true;
        }
    }

    return false;
}

/** Laravel 12.x and 13.0-13.7 omit `collation`; every line documents `generation.type` as non-null. */
function schema_facade_get_columns_follows_the_processors(): void
{
    foreach (Schema::getColumns('users') as $column) {
        consume_string($column['name']);

        $_collation = $column['collation'];
                                                                
        echo $_collation; \Psalm\Testing\assertType('null|string', $_collation);

        $generation = $column['generation'];

        if ($generation !== null) {
            $_generationType = $generation['type'];
                                                                         
            echo $_generationType; \Psalm\Testing\assertType('null|string', $_generationType);
        }
    }
}

/** Every line documents `type: string`, but SQLite always emits null; SQLite's result is not a list. */
function schema_facade_get_indexes_follows_the_processors(): void
{
    $_indexes = Schema::getIndexes('users');
                                                                                                                                                     

    foreach ($_indexes as $index) {
        consume_string($index['name']);
        consume_string_list($index['columns']);
    } \Psalm\Testing\assertType('array<int, array{columns: list<string>, name: string, primary: bool, type: null|string, unique: bool}>', $_indexes);
}

/** Laravel 12.x and 13.0-13.6 document a bare `array`; SQLite emits a null constraint name. */
function schema_facade_get_foreign_keys_is_typed_on_every_line(): void
{
    foreach (Schema::getForeignKeys('posts') as $foreignKey) {
        consume_string_list($foreignKey['columns']);

        $_name = $foreignKey['name'];
                                                           
        echo $_name; \Psalm\Testing\assertType('null|string', $_name);
    }
}

/** Laravel < 13.7 repeats the `type` key and < 13.8 omits `schema_qualified_name`; Postgres emits null codes. */
function schema_facade_get_types_follows_the_processors(): void
{
    foreach (Schema::getTypes() as $type) {
        consume_string($type['name']);
        consume_string($type['schema_qualified_name']);

        $_category = $type['category'];
                                                               
        echo $_category; \Psalm\Testing\assertType('null|string', $_category);

        $_kind = $type['type'];
                                                           
        echo $_kind; \Psalm\Testing\assertType('null|string', $_kind);
    }
}

/** `Schema::connection()` returns the Builder itself, so the instance path shares the corrected types. */
function schema_connection_instance_calls_share_the_corrected_types(): void
{
    foreach (Schema::connection(null)->getColumns('users') as $column) {
        $generation = $column['generation'];

        if ($generation !== null) {
            $_generationType = $generation['type'];
                                                                         
            echo $_generationType; \Psalm\Testing\assertType('null|string', $_generationType);
        }
    }
}

/**
 * Builder documents `array<string>` for the column lists, but the facade's `@method` tags accept any
 * array, and the runtime handles Expression (grammar wrap) and Stringable (strtolower coercion).
 * The facade stub restates the tags so these calls stay clean.
 */
function schema_facade_column_lists_keep_the_facade_param_types(): void
{
    Schema::dropColumns('users', [new Expression('obsolete')]);

    $_hasColumns = Schema::hasColumns('users', [Str::of('id')]);
                                                      
    echo $_hasColumns; \Psalm\Testing\assertType('bool', $_hasColumns);
}

/** Methods Builder does not type more precisely keep their facade types. */
function schema_facade_other_methods_keep_facade_types(): void
{
    $_hasColumn = Schema::hasColumn('users', 'id');
                                                     

    $_columnListing = Schema::getColumnListing('users'); \Psalm\Testing\assertType('bool', $_hasColumn);
                                                                 

    $_schemaName = Schema::getCurrentSchemaName(); \Psalm\Testing\assertType('list<string>', $_columnListing);
                                                              \Psalm\Testing\assertType('null|string', $_schemaName);
}
?>
