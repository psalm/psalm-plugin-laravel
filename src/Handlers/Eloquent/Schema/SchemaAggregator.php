<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent\Schema;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use PhpParser;
use PhpParser\NodeFinder;

final class SchemaAggregator
{
    /**
     * @psalm-var list<lowercase-string>
     * @see \Illuminate\Database\Schema\Blueprint
     */
    private const METHODS_USE_HARDCODED_COLUMN_NAME = [
        'datetimes',
        'timestamps',
        'timestampstz',
        'nullabletimestamps',
        'nullabletimestampstz',
        'droptimestamps',
        'droptimestampstz',
        'dropremembertoken',
        'remembertoken',
    ];

    /**
     * @psalm-var array<lowercase-string, non-empty-string>
     * @see \Illuminate\Database\Schema\Blueprint
     */
    private const METHODS_HAVE_DEFAULT_COLUMN_NAME = [
        'id' => 'id',
        'dropsoftdeletes' => 'deleted_at',
        'dropsoftdeletesdatetime' => 'deleted_at',
        'dropsoftdeletestz' => 'deleted_at',
        'softdeletes' => 'deleted_at',
        'softdeletesdatetime' => 'deleted_at',
        'softdeletestz' => 'deleted_at',
        'uuid' => 'uuid',
        'ulid' => 'ulid',
        'ipaddress' => 'ip_address',
        'macaddress' => 'mac_address',
    ];

    /**
     * Blueprint methods that produce unsigned integers (non-negative-int).
     *
     * @psalm-var list<lowercase-string>
     */
    private const UNSIGNED_INT_METHODS = [
        'bigincrements',
        'foreignid',
        'id',
        'increments',
        'integerincrements',
        'mediumincrements',
        'smallincrements',
        'tinyincrements',
        'unsignedbiginteger',
        'unsignedinteger',
        'unsignedmediuminteger',
        'unsignedsmallinteger',
        'unsignedtinyinteger',
    ];

    /**
     * Tables of the default connection: plain `Schema::` calls, SQL dumps, and every call whose connection
     * is not a literal name. A project that never names a connection literally only ever fills this map.
     *
     * @var array<string, SchemaTable>
     */
    public array $tables = [];

    /**
     * Tables of the connections a migration names literally, by connection name.
     *
     * @var array<non-empty-string, array<string, SchemaTable>>
     */
    private array $connectionTables = [];

    /** @psalm-external-mutation-free */
    public function setTable(string $name, SchemaTable $table): void
    {
        $this->tables[$name] = $table;
    }

    /**
     * The table a model on $connection (null: the default connection, false: unknown) reads.
     *
     * Psalm seals model properties, so a missing or smaller table reports valid columns, and the default
     * connection's name (environment config) may be any named one. A reader therefore never comes back
     * empty while a copy exists: a name reads its own copy, else the default's; the default its own; then
     * the union of the remaining copies.
     *
     * $name takes an int because a model's getTable() returns an int `$table` as is, despite its docblock.
     *
     * @psalm-mutation-free
     */
    public function findTable(string|false|null $connection, int|string $name): ?SchemaTable
    {
        $name = (string) $name;
        $connection = \is_string($connection) ? self::normalizeConnection($connection) : $connection;

        if ($connection !== false) {
            $table = $this->tableIn($connection, $name) ?? $this->tables[$name] ?? null;
            if ($table instanceof SchemaTable) {
                return $table;
            }
        }

        $copies = [];
        foreach ($this->aliasBuckets(false) as $bucket) {
            $copy = $this->tableIn($bucket, $name);
            if ($copy instanceof SchemaTable) {
                $copies[] = $copy;
            }
        }

        if (\count($copies) < 2) {
            return $copies[0] ?? null;
        }

        $union = new SchemaTable();
        foreach ($copies as $copy) {
            foreach ($copy->columns as $column_name => $column) {
                $union->columns[$column_name] = $column;
            }
        }

        return $union;
    }

    /**
     * Laravel's `DatabaseManager::parseConnectionName()` strips `::read`/`::write`/`::direct`, and an empty
     * name is the default connection. A numeric name would become an int array key: unknown.
     *
     * @return non-empty-string|false|null
     * @psalm-pure
     */
    private static function normalizeConnection(string $name): string|false|null
    {
        $name = \preg_replace('/::(read|write|direct)$/', '', $name) ?? $name;

        if ($name === '') {
            return null;
        }

        return \is_numeric($name) ? false : $name;
    }

    /** @psalm-mutation-free */
    public function tableCount(): int
    {
        return \array_sum(\array_map(\count(...), $this->connectionTables)) + \count($this->tables);
    }

    /**
     * @param array<int, PhpParser\Node\Stmt> $stmts
     */
    public function addStatements(array $stmts): void
    {
        $nodeFinder = new NodeFinder();

        $classes = $nodeFinder->findInstanceOf($stmts, PhpParser\Node\Stmt\Class_::class);

        foreach ($classes as $stmt) {
            $this->addClassStatements($stmt->stmts, $this->migrationConnection($stmt));
        }
    }

    /**
     * The connection Laravel's migrator runs this class's plain `Schema::` calls on (it makes
     * `getConnection()` the default while `up()` runs). Read only from a literal `$connection` on a direct
     * `Migration` subclass; an overridden `getConnection()`, a constructor, a trait, an assignment to
     * `$this->connection`, or a custom base class may change it: unknown.
     *
     * @return non-empty-string|false|null false: unknown
     */
    private function migrationConnection(PhpParser\Node\Stmt\Class_ $class): string|false|null
    {
        if ($class->extends instanceof PhpParser\Node\Name && $class->extends->getAttribute('resolvedName') !== Migration::class) {
            return false;
        }

        $assigns_connection = (new NodeFinder())->findFirst(
            $class->stmts,
            static fn(PhpParser\Node $node): bool => ($node instanceof PhpParser\Node\Expr\Assign || $node instanceof PhpParser\Node\Expr\AssignRef)
                && $node->var instanceof PhpParser\Node\Expr\PropertyFetch
                && $node->var->var instanceof PhpParser\Node\Expr\Variable
                && $node->var->var->name === 'this'
                && $node->var->name instanceof PhpParser\Node\Identifier
                && $node->var->name->toString() === 'connection',
        );
        if ($assigns_connection instanceof PhpParser\Node) {
            return false;
        }

        $connection = null;

        foreach ($class->stmts as $stmt) {
            if (
                $stmt instanceof PhpParser\Node\Stmt\TraitUse
                || $stmt instanceof PhpParser\Node\Stmt\ClassMethod
                && \in_array($stmt->name->toLowerString(), ['getconnection', '__construct'], true)
            ) {
                return false;
            }

            if ($stmt instanceof PhpParser\Node\Stmt\Property) {
                foreach ($stmt->props as $prop) {
                    if ($prop->name->toString() === 'connection' && $prop->default instanceof PhpParser\Node\Expr) {
                        $connection = $this->connectionName($prop->default, null);
                    }
                }
            }
        }

        return $connection;
    }

    /**
     * A connection argument as a bucket key. Null and `''` mean the migrator's default, which is the
     * migration's own connection while `up()` runs; `$this->getConnection()` and `$this->connection` hold
     * that same value unless overridden or reassigned, which already made $default unknown.
     *
     * @param non-empty-string|false|null $default
     * @return non-empty-string|false|null false: unknown
     */
    private function connectionName(PhpParser\Node\Expr $expr, string|false|null $default): string|false|null
    {
        if (
            $expr instanceof PhpParser\Node\Expr\MethodCall
            && $expr->var instanceof PhpParser\Node\Expr\Variable
            && $expr->var->name === 'this'
            && $expr->name instanceof PhpParser\Node\Identifier
            && $expr->name->toLowerString() === 'getconnection'
        ) {
            return $default;
        }

        if (
            $expr instanceof PhpParser\Node\Expr\PropertyFetch
            && $expr->var instanceof PhpParser\Node\Expr\Variable
            && $expr->var->name === 'this'
            && $expr->name instanceof PhpParser\Node\Identifier
            && $expr->name->toString() === 'connection'
        ) {
            return $default;
        }

        if ($this->isNullLiteral($expr)) {
            return $default;
        }

        $name = $this->resolveStringArgument($expr);
        if ($name === null) {
            return false;
        }

        $name = self::normalizeConnection($name);

        return $name ?? $default;
    }

    /**
     * Process all class methods except down() to catch Schema calls in helper methods.
     *
     * Migrations often delegate Schema calls to private helper methods called from up().
     * By processing all methods except down(), we capture these delegated calls.
     * This matches Larastan's behavior. See https://github.com/psalm/psalm-plugin-laravel/issues/507
     *
     * @param array<int, PhpParser\Node\Stmt> $stmts
     * @param non-empty-string|false|null $connection
     */
    private function addClassStatements(array $stmts, string|false|null $connection): void
    {
        foreach ($stmts as $stmt) {
            if (
                $stmt instanceof PhpParser\Node\Stmt\ClassMethod
                && $stmt->name->toLowerString() !== 'down'
                && \is_array($stmt->stmts)
            ) {
                $this->addMethodStatements($stmt->stmts, $connection);
            }
        }
    }

    /**
     * @param array<array-key, \PhpParser\Node\Stmt> $stmts
     * @param non-empty-string|false|null $class_connection
     */
    private function addMethodStatements(array $stmts, string|false|null $class_connection): void
    {
        // Local variables currently holding a Schema builder instance (e.g. `$schema = Schema::connection(...)`),
        // scoped to this method only, with the builder's connection.
        /** @var array<string, non-empty-string|false|null> $schema_vars */
        $schema_vars = [];

        // Flatten nested block structures (if/else, try/catch, foreach, etc.)
        // so Schema calls inside conditionals are not missed.
        foreach (self::flattenStatements($stmts) as $stmt) {
            // A foreach loop variable rebinds the name each iteration
            // (e.g. `foreach ($tables as $schema)`), so any tracked builder
            // under that name no longer holds a schema builder afterward.
            if ($stmt instanceof PhpParser\Node\Stmt\Foreach_) {
                if ($stmt->valueVar instanceof PhpParser\Node\Expr\Variable && \is_string($stmt->valueVar->name)) {
                    unset($schema_vars[$stmt->valueVar->name]);
                }

                continue;
            }

            if (!$stmt instanceof PhpParser\Node\Stmt\Expression) {
                continue;
            }

            $this->trackSchemaVariable($stmt->expr, $schema_vars, $class_connection);

            $extracted = $this->extractSchemaCall($stmt->expr, $schema_vars, $class_connection);
            if ($extracted === null) {
                continue;
            }

            [$schema_call, $connection] = $extracted;
            if (!$schema_call->name instanceof PhpParser\Node\Identifier) {
                continue;
            }

            switch ($schema_call->name->name) {
                case 'create':
                    $this->alterTable($schema_call, $connection, creating: true);
                    break;

                case 'table':
                    $this->alterTable($schema_call, $connection, creating: false);
                    break;

                case 'drop':
                case 'dropIfExists':
                    $this->dropTable($schema_call, $connection);
                    break;

                case 'dropColumns':
                    $this->dropColumnsFromTable($schema_call, $connection);
                    break;

                case 'rename':
                    $this->renameTable($schema_call, $connection);
            }
        }
    }

    /**
     * Track (or untrack) a local variable holding a Schema builder instance.
     *
     * Only `$var = <SchemaClass>::connection(...)` marks a variable as tracked — this
     * mirrors the connection-chained form already handled by extractSchemaCall() and
     * keeps the false-positive surface small (e.g. `$schema = Schema::make(...)` in
     * Filament's unrelated `Filament\Schemas\Schema` is never tracked).
     *
     * Any other assignment to a previously-tracked name (a new value, a reference
     * bind, or a compound assignment) untracks it: the variable no longer reliably
     * holds a schema builder.
     *
     * @param array<string, non-empty-string|false|null> $schema_vars
     * @param non-empty-string|false|null $class_connection
     */
    private function trackSchemaVariable(PhpParser\Node\Expr $expr, array &$schema_vars, string|false|null $class_connection): void
    {
        if (
            ($expr instanceof PhpParser\Node\Expr\AssignRef || $expr instanceof PhpParser\Node\Expr\AssignOp)
            && $expr->var instanceof PhpParser\Node\Expr\Variable
            && \is_string($expr->var->name)
        ) {
            unset($schema_vars[$expr->var->name]);

            return;
        }

        if (
            !$expr instanceof PhpParser\Node\Expr\Assign
            || !$expr->var instanceof PhpParser\Node\Expr\Variable
            || !\is_string($expr->var->name)
        ) {
            return;
        }

        $var_name = $expr->var->name;

        if ($this->isSchemaConnectionCall($expr->expr)) {
            $schema_vars[$var_name] = $this->connectionArgument($expr->expr, $class_connection);
        } else {
            unset($schema_vars[$var_name]);
        }
    }

    /**
     * @param non-empty-string|false|null $class_connection
     * @return non-empty-string|false|null
     */
    private function connectionArgument(PhpParser\Node\Expr\StaticCall $call, string|false|null $class_connection): string|false|null
    {
        return isset($call->args[0]) && $call->args[0] instanceof PhpParser\Node\Arg
            ? $this->connectionName($call->args[0]->value, $class_connection)
            : false;
    }

    /**
     * Whether an expression is `<SchemaClass>::connection(...)`.
     *
     * @psalm-assert-if-true PhpParser\Node\Expr\StaticCall $expr
     */
    private function isSchemaConnectionCall(PhpParser\Node\Expr $expr): bool
    {
        return $expr instanceof PhpParser\Node\Expr\StaticCall
            && $expr->class instanceof PhpParser\Node\Name
            && $expr->name instanceof PhpParser\Node\Identifier
            && $expr->name->name === 'connection'
            && $this->isSchemaClass($expr->class->getAttribute('resolvedName'));
    }

    /**
     * Extract a Schema facade call from an expression, if present.
     *
     * Handles three forms:
     * - Direct:   Schema::create('users', ...)
     * - Chained:  Schema::connection('mysql')->create('users', ...)
     * - Variable: $schema = Schema::connection('mysql'); $schema->create('users', ...)
     *
     * Only single-level chaining via connection() is detected.
     * Deeper chains like Schema::connection()->connection()->create() are not supported
     * because they are invalid at runtime.
     *
     * @param array<string, non-empty-string|false|null> $schema_vars variables tracked as holding a schema builder
     * @param non-empty-string|false|null $class_connection
     * @return array{PhpParser\Node\Expr\StaticCall|PhpParser\Node\Expr\MethodCall, non-empty-string|false|null}|null
     */
    private function extractSchemaCall(PhpParser\Node\Expr $expr, array $schema_vars, string|false|null $class_connection): ?array
    {
        // Direct Schema facade call: Schema::create(...), Schema::table(...), etc.
        if (
            $expr instanceof PhpParser\Node\Expr\StaticCall
            && $expr->class instanceof PhpParser\Node\Name
            && $expr->name instanceof PhpParser\Node\Identifier
            && $this->isSchemaClass($expr->class->getAttribute('resolvedName'))
        ) {
            return [$expr, $class_connection];
        }

        // Connection-chained call: Schema::connection('mysql')->create(...), etc.
        // The outer expression is a MethodCall whose var is a StaticCall on Schema.
        if (
            $expr instanceof PhpParser\Node\Expr\MethodCall
            && $expr->name instanceof PhpParser\Node\Identifier
            && $expr->var instanceof PhpParser\Node\Expr\StaticCall
            && $expr->var->class instanceof PhpParser\Node\Name
            && $expr->var->name instanceof PhpParser\Node\Identifier
            && $expr->var->name->name === 'connection'
            && $this->isSchemaClass($expr->var->class->getAttribute('resolvedName'))
        ) {
            return [$expr, $this->connectionArgument($expr->var, $class_connection)];
        }

        // Variable-held call: $schema->create(...), where $schema was tracked
        // by trackSchemaVariable() as `$schema = <SchemaClass>::connection(...)`.
        if (
            $expr instanceof PhpParser\Node\Expr\MethodCall
            && $expr->name instanceof PhpParser\Node\Identifier
            && $expr->var instanceof PhpParser\Node\Expr\Variable
            && \is_string($expr->var->name)
            && \array_key_exists($expr->var->name, $schema_vars)
        ) {
            return [$expr, $schema_vars[$expr->var->name]];
        }

        return null;
    }

    /**
     * Buckets (null: the default connection) that may be the same database as $connection: a name may be
     * the default and the default may be any name, but two names never are; an unknown one may be any.
     *
     * @param non-empty-string|false|null $connection
     * @return list<non-empty-string|null>
     * @psalm-mutation-free
     */
    private function aliasBuckets(string|false|null $connection): array
    {
        if (\is_string($connection)) {
            return [null];
        }

        $named = \array_keys($this->connectionTables);

        return $connection === null ? $named : [null, ...$named];
    }

    /**
     * @param list<non-empty-string|null> $buckets
     * @return list<non-empty-string|null>
     * @psalm-mutation-free
     */
    private function holding(array $buckets, string $name): array
    {
        return \array_values(\array_filter(
            $buckets,
            fn(?string $bucket): bool => $this->tableIn($bucket, $name) instanceof SchemaTable,
        ));
    }

    /**
     * Copies of an existing table that `table()`, `dropColumns()` or `rename()` on $connection change in
     * full (its own copy, else the only candidate), and copies it may hit without proof, which only gain
     * (see additively()). Keep columns: a removal applies only where its target is proven.
     *
     * @param non-empty-string|false|null $connection
     * @return array{list<non-empty-string|null>, list<non-empty-string|null>}
     * @psalm-mutation-free
     */
    private function targets(string|false|null $connection, string $name): array
    {
        $aliases = $this->holding($this->aliasBuckets($connection), $name);

        if ($connection !== false && $this->tableIn($connection, $name) instanceof SchemaTable) {
            return [[$connection], $aliases];
        }

        return \count($aliases) === 1 ? [$aliases, []] : [[], $aliases];
    }

    /**
     * Runs $operation on a bucket the call may hit without proof, then puts back every table and column it
     * removed, so the bucket only gains. The snapshot holds the column maps (copy-on-write, no clones); a
     * restored column is cloned because `renameColumn()` renames the column object in place, and named from
     * its key, cast back to string since PHP turns a numeric name such as `'2024'` into an int key.
     *
     * @param non-empty-string|null $bucket
     * @param callable(): void $operation
     */
    private function additively(?string $bucket, callable $operation): void
    {
        $before = \array_map(
            static fn(SchemaTable $table): array => $table->columns,
            $bucket === null ? $this->tables : $this->connectionTables[$bucket] ?? [],
        );

        $operation();

        foreach ($before as $name => $columns) {
            $table = $this->tableIn($bucket, (string) $name);
            if (!$table instanceof SchemaTable) {
                $table = new SchemaTable();
                $this->putTable($bucket, (string) $name, $table);
            }

            foreach ($columns as $column_name => $column) {
                if (!isset($table->columns[$column_name])) {
                    $restored = clone $column;
                    $restored->name = (string) $column_name;
                    $table->columns[$column_name] = $restored;
                }
            }
        }
    }

    /**
     * Whether a call on $connection may already have a table named $name: its own bucket or one it may alias.
     * Another named connection's copy, which the read fallback would show, is never the same database.
     *
     * @param non-empty-string|false|null $connection
     * @psalm-mutation-free
     */
    private function seenBy(string|false|null $connection, string $name): bool
    {
        return $connection !== false && $this->tableIn($connection, $name) instanceof SchemaTable
            || $this->holding($this->aliasBuckets($connection), $name) !== [];
    }

    /**
     * The table names seenBy() answers for, taken before a call that writes several buckets, so a later
     * bucket's rename is not decided by what an earlier bucket's rename just created.
     *
     * @param non-empty-string|false|null $connection
     * @return array<array-key, true>
     * @psalm-mutation-free
     */
    private function namesSeenBy(string|false|null $connection): array
    {
        $names = [];
        foreach ([...($connection === false ? [] : [$connection]), ...$this->aliasBuckets($connection)] as $bucket) {
            $names += \array_fill_keys(\array_keys($bucket === null ? $this->tables : $this->connectionTables[$bucket] ?? []), true);
        }

        return $names;
    }

    /** @psalm-capabilities read-props|write-props */
    private static function mergeColumns(SchemaTable $from, SchemaTable $into): void
    {
        foreach ($from->columns as $column_name => $column) {
            $into->columns[$column_name] = clone $column;
        }
    }

    /** @psalm-capabilities read-props */
    private static function copyTable(SchemaTable $table): SchemaTable
    {
        $copy = new SchemaTable();
        foreach ($table->columns as $column_name => $column) {
            $copy->columns[$column_name] = clone $column;
        }

        return $copy;
    }

    /**
     * Renames a table inside $bucket and returns the name the table being edited now has.
     * - $bucket already holds the target: the source is dropped and edits go to the target, as the single
     *   table map did (an additive bucket first merges the source's columns into the target).
     * - The call may see the target elsewhere ($seen, decided before the call): which copy the rename hit
     *   is unknown, so the moved source and every alias copy of the target each gain the other's columns.
     * - Otherwise a plain move. In an additive bucket, additively() puts the source back afterwards.
     * An additive bucket does nothing when the target is seen: the rename may sit behind a `hasTable()`
     * guard, and installing the source there would shadow the real target for that bucket's readers.
     *
     * @param non-empty-string|null $bucket
     * @param non-empty-string|false|null $connection
     * @psalm-capabilities read-props|write-props|write-this-props|write-refs
     */
    private function moveTable(?string $bucket, string|false|null $connection, string $old_name, string $new_name, bool $seen, bool $additive): string
    {
        $table = $this->tableIn($bucket, $old_name);
        if (!$table instanceof SchemaTable || $old_name === $new_name || $additive && $seen) {
            return $old_name;
        }

        $target = $this->tableIn($bucket, $new_name);
        $this->removeTable($bucket, $old_name);

        if ($target instanceof SchemaTable) {
            if ($additive) {
                self::mergeColumns($table, $target);
            }

            return $new_name;
        }

        $this->putTable($bucket, $new_name, $table);

        if ($seen) {
            foreach ($this->holding($this->aliasBuckets($connection), $new_name) as $alias) {
                $alias_table = $this->tableIn($alias, $new_name);
                if ($alias !== $bucket && $alias_table instanceof SchemaTable) {
                    foreach ($alias_table->columns as $column_name => $column) {
                        $table->columns[$column_name] ??= clone $column;
                    }

                    self::mergeColumns($table, $alias_table);
                }
            }
        }

        return $new_name;
    }

    /** @psalm-mutation-free */
    private function tableIn(?string $bucket, string $name): ?SchemaTable
    {
        return $bucket === null ? $this->tables[$name] ?? null : $this->connectionTables[$bucket][$name] ?? null;
    }

    /**
     * @param non-empty-string|null $bucket
     * @psalm-external-mutation-free
     */
    private function putTable(?string $bucket, string $name, SchemaTable $table): void
    {
        if ($bucket === null) {
            $this->tables[$name] = $table;
        } else {
            $this->connectionTables[$bucket][$name] = $table;
        }
    }

    /** @psalm-external-mutation-free */
    private function removeTable(?string $bucket, string $name): void
    {
        if ($bucket === null) {
            unset($this->tables[$name]);
        } else {
            unset($this->connectionTables[$bucket][$name]);
        }
    }

    /**
     * @param non-empty-string|false|null $connection
     */
    private function alterTable(
        PhpParser\Node\Expr\StaticCall|PhpParser\Node\Expr\MethodCall $call,
        string|false|null $connection,
        bool $creating,
    ): void {
        if (!isset($call->args[0]) || !$call->args[0] instanceof PhpParser\Node\Arg) {
            return;
        }

        $table_name = $this->resolveStringArgument($call->args[0]->value);
        if ($table_name === null) {
            return;
        }

        if (
            !isset($call->args[1])
            || !$call->args[1] instanceof PhpParser\Node\Arg
            || !$this->isBlueprintCallback($call->args[1]->value)
            || \count($call->args[1]->value->params) < 1
            || $this->isForeignParamType($call->args[1]->value->params[0]->type)
        ) {
            return;
        }

        $callback = $call->args[1]->value;
        $call_arg_name = $callback->params[0]->var instanceof PhpParser\Node\Expr\Variable && \is_string($callback->params[0]->var->name)
            ? $callback->params[0]->var->name
            : null;
        $stmts = $this->callbackStatements($callback);
        $own = $connection === false ? null : $connection;

        // Schema::create() always starts fresh: a second create replaces the call's own copy. Copies it may
        // also be hitting (another connection that may be the same database) gain its columns, never lose any.
        if ($creating) {
            $table = new SchemaTable();
            $this->putTable($own, $table_name, $table);

            if ($call_arg_name !== null) {
                $this->processColumnUpdates($own, $connection, $table_name, $call_arg_name, $stmts);
            }

            foreach ($this->holding($this->aliasBuckets($connection), $table_name) as $bucket) {
                $alias = $this->tableIn($bucket, $table_name);
                if ($bucket !== $own && $alias instanceof SchemaTable) {
                    self::mergeColumns($table, $alias);
                }
            }

            return;
        }

        // Schema::table() may reference a table created in a migration not seen by
        // the aggregator (e.g., squashed into an SQL dump or published from a package),
        // so auto-create if missing, seeded with what the call's readers see. Only done after
        // validating the closure argument to avoid registering empty tables from unparsable calls.
        [$full, $additive] = $this->targets($connection, $table_name);

        if ($full === [] && $additive === []) {
            $seed = $this->findTable($connection, $table_name);
            $this->putTable($own, $table_name, $seed instanceof SchemaTable ? self::copyTable($seed) : new SchemaTable());
            $full = [$own];
        }

        if ($call_arg_name === null) {
            return;
        }

        $seen_names = \count($full) + \count($additive) > 1 ? $this->namesSeenBy($connection) : null;

        foreach ($full as $bucket) {
            $this->processColumnUpdates($bucket, $connection, $table_name, $call_arg_name, $stmts, $seen_names);
        }

        foreach ($additive as $bucket) {
            $this->additively(
                $bucket,
                fn() => $this->processColumnUpdates($bucket, $connection, $table_name, $call_arg_name, $stmts, $seen_names, additive: true),
            );
        }
    }

    /**
     * Blueprint callbacks are written as `function (Blueprint $table) {...}` or `fn (Blueprint $table) => ...`.
     *
     * @psalm-assert-if-true PhpParser\Node\Expr\Closure|PhpParser\Node\Expr\ArrowFunction $expr
     * @psalm-pure
     */
    private function isBlueprintCallback(PhpParser\Node\Expr $expr): bool
    {
        return $expr instanceof PhpParser\Node\Expr\Closure || $expr instanceof PhpParser\Node\Expr\ArrowFunction;
    }

    /**
     * True when the callback's parameter is typed as a class other than Blueprint.
     */
    private function isForeignParamType(?PhpParser\Node $type): bool
    {
        return $type instanceof PhpParser\Node\Name
            && $type->getAttribute('resolvedName') !== Blueprint::class;
    }

    /**
     * An arrow function body is a single expression, handled as a closure with one expression statement.
     *
     * @return array<array-key, PhpParser\Node\Stmt>
     */
    private function callbackStatements(PhpParser\Node\Expr\Closure|PhpParser\Node\Expr\ArrowFunction $callback): array
    {
        return $callback instanceof PhpParser\Node\Expr\ArrowFunction
            ? [new PhpParser\Node\Stmt\Expression($callback->expr)]
            : $callback->stmts;
    }

    /**
     * A drop removes only the call's own copy; on an unknown connection, only a copy that is the sole one.
     * When unsure, keep columns.
     *
     * Known limitation: the default connection's name is never resolved from config, so
     * `Schema::connection('mysql')->dropIfExists('users')` after a plain `Schema::create('users')` keeps the
     * default `users` even when `mysql` is the default. A later `Schema::connection('mysql')->create('users')`
     * or rename onto `users` merges its columns into that default copy, so the stale copy only misses errors.
     *
     * @param non-empty-string|false|null $connection
     */
    private function dropTable(PhpParser\Node\Expr\StaticCall|PhpParser\Node\Expr\MethodCall $call, string|false|null $connection): void
    {
        if (!isset($call->args[0]) || !$call->args[0] instanceof PhpParser\Node\Arg) {
            return;
        }

        $table_name = $this->resolveStringArgument($call->args[0]->value);
        if ($table_name === null) {
            return;
        }

        if ($connection !== false) {
            $this->removeTable($connection, $table_name);

            return;
        }

        $holders = $this->holding($this->aliasBuckets(false), $table_name);
        if (\count($holders) === 1) {
            $this->removeTable($holders[0], $table_name);
        }
    }

    /**
     * Handle Schema::dropColumns($table, $columns) — drops columns without a closure.
     *
     * @param non-empty-string|false|null $connection
     */
    private function dropColumnsFromTable(PhpParser\Node\Expr\StaticCall|PhpParser\Node\Expr\MethodCall $call, string|false|null $connection): void
    {
        if (
            !isset($call->args[0], $call->args[1])
            || !$call->args[0] instanceof PhpParser\Node\Arg
            || !$call->args[1] instanceof PhpParser\Node\Arg
        ) {
            return;
        }

        $table_name = $this->resolveStringArgument($call->args[0]->value);
        if ($table_name === null) {
            return;
        }

        // A removal: copies hit without proof keep their columns. Decided before the column names resolve,
        // since resolving a class constant autoloads its class.
        $buckets = $this->targets($connection, $table_name)[0];
        if ($buckets === []) {
            return;
        }

        $columns_arg = $call->args[1]->value;
        $column_names = [];

        if ($columns_arg instanceof PhpParser\Node\Expr\Array_) {
            foreach ($columns_arg->items as $item) {
                $column_names[] = $this->resolveStringArgument($item->value);
            }
        } else {
            $column_names[] = $this->resolveStringArgument($columns_arg);
        }

        foreach ($buckets as $bucket) {
            $table = $this->tableIn($bucket, $table_name);

            foreach ($column_names as $column_name) {
                if ($table instanceof SchemaTable && $column_name !== null) {
                    $table->dropColumn($column_name);
                }
            }
        }
    }

    /**
     * @param non-empty-string|false|null $connection
     */
    private function renameTable(PhpParser\Node\Expr\StaticCall|PhpParser\Node\Expr\MethodCall $call, string|false|null $connection): void
    {
        if (
            !isset($call->args[0], $call->args[1])
            || !$call->args[0] instanceof PhpParser\Node\Arg
            || !$call->args[1] instanceof PhpParser\Node\Arg
        ) {
            return;
        }

        $old_table_name = $this->resolveStringArgument($call->args[0]->value);
        $new_table_name = $this->resolveStringArgument($call->args[1]->value);
        if ($old_table_name === null || $new_table_name === null) {
            return;
        }

        [$full, $additive] = $this->targets($connection, $old_table_name);
        $seen = $this->seenBy($connection, $new_table_name);

        foreach ($full as $bucket) {
            $this->moveTable($bucket, $connection, $old_table_name, $new_table_name, $seen, additive: false);
        }

        foreach ($additive as $bucket) {
            $this->additively($bucket, function () use ($bucket, $connection, $old_table_name, $new_table_name, $seen): void {
                $this->moveTable($bucket, $connection, $old_table_name, $new_table_name, $seen, additive: true);
            });
        }
    }

    /**
     * @param non-empty-string|null $bucket
     * @param non-empty-string|false|null $connection the call's connection, for a Blueprint rename()
     * @param array<array-key, PhpParser\Node\Stmt> $stmts
     * @param array<array-key, true>|null $seen_names namesSeenBy() before a call writing several buckets
     */
    private function processColumnUpdates(
        ?string $bucket,
        string|false|null $connection,
        string $table_name,
        string $call_arg_name,
        array $stmts,
        ?array $seen_names = null,
        bool $additive = false,
    ): void {
        $table = $this->tableIn($bucket, $table_name);
        if (!$table instanceof SchemaTable) {
            return;
        }

        // Flatten nested block structures so Blueprint calls inside
        // conditionals (e.g., if (!Schema::hasColumn(...))) are discovered.
        foreach (self::flattenStatements($stmts) as $stmt) {
            $is_named_method_call = $stmt instanceof PhpParser\Node\Stmt\Expression
                && $stmt->expr instanceof PhpParser\Node\Expr\MethodCall
                && $stmt->expr->name instanceof PhpParser\Node\Identifier;

            if (!$is_named_method_call) {
                continue;
            }

            $root_var = $stmt->expr;

            $nullable = false;
            /** @var SchemaColumnDefault|null $default */
            $default = null;
            $unsigned = false;

            while ($root_var instanceof PhpParser\Node\Expr\MethodCall) {
                if ($root_var->name instanceof PhpParser\Node\Identifier) {
                    if ($root_var->name->name === 'nullable') {
                        $nullable = true;

                        /**
                         * Possible cases:
                         * ->nullable()
                         * ->nullable(false)
                         * ->nullable(true)
                         *
                         * Process this ->nullable(false)
                         */
                        if ($root_var->args !== []) {
                            $first_argument_of_nullable = $root_var->args[0];
                            if (
                                $first_argument_of_nullable instanceof PhpParser\Node\Arg
                                && $first_argument_of_nullable->value instanceof PhpParser\Node\Expr\ConstFetch
                                && $first_argument_of_nullable->value->name->getParts() === ['false']
                            ) {
                                $nullable = false;
                            }
                        }
                    }

                    if (
                        $root_var->name->name === 'default'
                        && isset($root_var->args[0])
                        && $root_var->args[0] instanceof PhpParser\Node\Arg
                    ) {
                        $default = $this->resolveDefaultValue($root_var->args[0]->value);
                    }

                    if ($root_var->name->name === 'unsigned') {
                        $unsigned = true;
                    }
                }

                $first_method_call = $root_var;
                $root_var = $root_var->var;
            } // while

            $is_first_method_named_method = $root_var instanceof PhpParser\Node\Expr\Variable
                && $root_var->name === $call_arg_name
                && $first_method_call->name instanceof PhpParser\Node\Identifier;

            if (!$is_first_method_named_method) {
                continue;
            }

            $first_arg = $first_method_call->args[0]->value ?? null;
            $second_arg = $first_method_call->args[1]->value ?? null;

            $first_method_name_lc = \strtolower($first_method_call->name->name);

            // Handle methods that always produce the same hardcoded column names,
            // regardless of arguments (args are precision values, not column names).
            if (\in_array($first_method_name_lc, self::METHODS_USE_HARDCODED_COLUMN_NAME, true)) {
                switch ($first_method_name_lc) {
                    case 'droptimestamps':
                    case 'droptimestampstz':
                        $table->dropColumn('created_at');
                        $table->dropColumn('updated_at');
                        break;

                    case 'remembertoken':
                        // Blueprint::rememberToken() always chains ->nullable() internally.
                        $table->setColumn(new SchemaColumn('remember_token', 'string', true));
                        break;

                    case 'dropremembertoken':
                        $table->dropColumn('remember_token');
                        break;

                    case 'datetimes':
                    case 'timestamps':
                    case 'timestampstz':
                    case 'nullabletimestamps':
                    case 'nullabletimestampstz':
                        $table->setColumn(new SchemaColumn('created_at', 'string', true));
                        $table->setColumn(new SchemaColumn('updated_at', 'string', true));
                        break;
                }

                continue; // foreach
            }

            // foreignIdFor()/foreignUuidFor()/foreignUlidFor() with class reference: $table->foreignIdFor(User::class).
            // Handled before name resolution because `User::class` is a class constant fetch that would
            // otherwise resolve to the FQCN string and be mistaken for a column name.
            // foreignUuidFor()/foreignUlidFor() take only a model (class name or instance), never a column name
            // first, so any other first argument must register nothing instead of a bogus column.
            $is_always_string_foreign_for = $first_method_name_lc === 'foreignuuidfor'
                || $first_method_name_lc === 'foreignulidfor';

            if (
                $is_always_string_foreign_for
                || (
                    $first_arg instanceof PhpParser\Node\Expr\ClassConstFetch
                    && $first_method_name_lc === 'foreignidfor'
                )
            ) {
                $column = $this->resolveForeignKeyColumn(
                    $first_arg,
                    $second_arg,
                    $nullable,
                    $default,
                    always_string: $is_always_string_foreign_for,
                );
                if ($column instanceof SchemaColumn) {
                    $table->setColumn($column);
                }

                continue;
            }

            if ($first_method_call->args === []) {
                if (\array_key_exists($first_method_name_lc, self::METHODS_HAVE_DEFAULT_COLUMN_NAME)) {
                    $column_name = self::METHODS_HAVE_DEFAULT_COLUMN_NAME[$first_method_name_lc];
                } else {
                    continue; // unknown type [method call without args] :/
                }
            } elseif ($first_arg instanceof PhpParser\Node\Expr\Array_) {
                // Handle dropColumn/removeColumn with array argument: $table->dropColumn(['col1', 'col2'])
                if (\in_array($first_method_name_lc, ['dropcolumn', 'removecolumn'], true)) {
                    foreach ($first_arg->items as $item) {
                        $item_name = $this->resolveStringArgument($item->value);

                        if ($item_name !== null) {
                            $table->dropColumn($item_name);
                        }
                    }
                }

                continue;
            } else {
                $resolved_column_name = $first_arg instanceof PhpParser\Node\Expr
                    ? $this->resolveStringArgument($first_arg)
                    : null;

                if ($resolved_column_name === null) {
                    continue; // unknown type [method call with unknown argument type] :/
                }

                $column_name = $resolved_column_name;
            }

            $second_arg_array = null;

            if ($second_arg instanceof PhpParser\Node\Expr\Array_) {
                $second_arg_array = [];

                foreach ($second_arg->items as $array_item) {
                    if ($array_item->value instanceof PhpParser\Node\Scalar\String_) {
                        $second_arg_array[] = $array_item->value->value;
                    }
                }
            }

            // addColumn('type', 'name') → remap to the resolved type method and re-dispatch
            if (
                $first_method_name_lc === 'addcolumn'
                && $first_arg instanceof PhpParser\Node\Scalar\String_
                && $second_arg instanceof PhpParser\Node\Expr
            ) {
                $added_column_name = $this->resolveStringArgument($second_arg);

                // An unresolvable name must not fall through: the type string would be registered as the column name.
                if ($added_column_name === null) {
                    continue;
                }

                $first_method_name_lc = \strtolower($first_arg->value);
                $column_name = $added_column_name;
                $second_arg = null;
                $second_arg_array = null;
            }

            $is_unsigned = $unsigned || \in_array($first_method_name_lc, self::UNSIGNED_INT_METHODS, true);

            switch ($first_method_name_lc) {
                case 'biginteger':
                case 'bigincrements':
                case 'unsignedtinyinteger':
                case 'unsignedsmallinteger':
                case 'unsignedmediuminteger':
                case 'unsignedinteger':
                case 'unsignedbiginteger':
                case 'tinyinteger':
                case 'tinyincrements':
                case 'smallinteger':
                case 'smallincrements':
                case 'mediuminteger':
                case 'mediumincrements':
                case 'id':
                case 'integerincrements':
                case 'integer':
                case 'increments':
                case 'foreignid':
                    $table->setColumn(new SchemaColumn($column_name, 'int', $nullable, default: $default, unsigned: $is_unsigned));
                    break;

                case 'year':
                    $table->setColumn(new SchemaColumn($column_name, SchemaColumn::TYPE_YEAR, $nullable, default: $default));
                    break;

                case 'foreignidfor':
                    // foreignIdFor() accepts a class-string as first arg (e.g. foreignIdFor('App\Models\User')).
                    // If the string contains a namespace separator, it's a class name, not a column name —
                    // skip it to avoid registering a bogus column. We can only resolve class-const refs above.
                    if (\str_contains($column_name, '\\')) {
                        break;
                    }

                    $table->setColumn(new SchemaColumn($column_name, 'int', $nullable, default: $default, unsigned: true));
                    break;

                case 'binary':
                case 'foreignulid':

                case 'char':
                case 'date':
                case 'datetime':
                case 'datetimetz':
                case 'uuid':
                case 'ulid':
                case 'timestamp':
                case 'timestamptz':
                case 'time':
                case 'timetz':
                case 'tinytext':
                case 'text':
                case 'string':
                case 'multilinestring':
                case 'mediumtext':
                case 'macaddress':
                case 'longtext':
                case 'linestring':
                case 'jsonb':
                case 'json':
                case 'ipaddress':
                case 'foreignuuid':
                case 'tsvector':
                    $table->setColumn(new SchemaColumn($column_name, 'string', $nullable, default: $default));
                    break;

                case 'boolean':
                    $table->setColumn(new SchemaColumn($column_name, 'bool', $nullable, default: $default));
                    break;

                case 'vector':
                    $table->setColumn(new SchemaColumn($column_name, 'array', $nullable, default: $default));
                    break;

                case 'rawcolumn':
                case 'polygon':
                case 'point':
                case 'multipolygonz':
                case 'multipolygon':
                case 'multipoint':
                case 'geometrycollection':
                case 'geography':
                case 'geometry':
                case 'computed':
                    // addColumn is handled above the switch via variable remapping
                default:
                    // Unknown Blueprint methods (e.g. custom macros) — register as mixed
                    // so the column is visible to static analysis with a conservative type
                    $table->setColumn(new SchemaColumn($column_name, 'mixed', $nullable, default: $default));
                    break;

                case 'double':
                case 'unsigneddecimal':
                case 'float':
                case 'unsignedfloat':
                case 'unsigneddouble':
                case 'decimal':
                    $table->setColumn(new SchemaColumn($column_name, 'float', $nullable, default: $default));
                    break;

                case 'removecolumn':
                case 'dropconstrainedforeignid':
                case 'dropsoftdeletestz':
                case 'dropsoftdeletesdatetime':
                case 'dropsoftdeletes':
                case 'dropifexists':
                case 'drop':
                    $table->dropColumn($column_name);
                    break;

                case 'dropcolumn':
                    // Blueprint::dropColumn() reads func_get_args(), so every string argument is dropped.
                    foreach ($first_method_call->args as $drop_arg) {
                        $drop_name = $drop_arg instanceof PhpParser\Node\Arg
                            ? $this->resolveStringArgument($drop_arg->value)
                            : null;

                        if ($drop_name !== null) {
                            $table->dropColumn($drop_name);
                        }
                    }

                    break;

                case 'after':
                    if (
                        $second_arg !== null
                        && $this->isBlueprintCallback($second_arg)
                        && \count($second_arg->params) >= 1
                        && $second_arg->params[0]->var instanceof PhpParser\Node\Expr\Variable
                        && \is_string($second_arg->params[0]->var->name)
                    ) {
                        $this->processColumnUpdates(
                            $bucket,
                            $connection,
                            $table_name,
                            $second_arg->params[0]->var->name,
                            $this->callbackStatements($second_arg),
                            $seen_names,
                            $additive,
                        );
                    }

                    break;

                case 'dropforeign':
                case 'dropforeignidfor':
                case 'dropconstrainedforeignidfor':
                case 'dropfulltext':
                case 'dropindex':
                case 'dropprimary':
                case 'dropunique':
                case 'fulltext':
                case 'unique':
                case 'spatialindex':
                case 'vectorindex':
                case 'rawindex':
                case 'renameindex':
                case 'primary':
                case 'index':
                case 'foreign':
                case 'dropspatialindex':
                case 'dropvectorindex':
                    // Table-level property methods — these don't create columns.
                    // Without this, $table->engine('InnoDB') would register 'InnoDB' as a column.
                case 'engine':
                case 'charset':
                case 'collation':
                case 'comment':
                    break;

                case 'dropmorphs':
                    $table->dropColumn($column_name . '_type');
                    $table->dropColumn($column_name . '_id');
                    break;

                case 'enum':
                    $table->setColumn(new SchemaColumn($column_name, SchemaColumn::TYPE_ENUM, $nullable, $second_arg_array ?? [], default: $default));
                    break;

                case 'numericmorphs':
                    $table->setColumn(new SchemaColumn($column_name . '_type', 'string', $nullable));
                    $table->setColumn(new SchemaColumn($column_name . '_id', 'int', $nullable, unsigned: true));
                    break;

                case 'nullablenumericmorphs':
                    $table->setColumn(new SchemaColumn($column_name . '_type', 'string', true));
                    $table->setColumn(new SchemaColumn($column_name . '_id', 'int', true, unsigned: true));
                    break;

                case 'morphs':
                case 'nullablemorphs':
                    // Blueprint::morphs() branches on the key type a service provider set via
                    // Schema::morphUsingUuids()/morphUsingUlids(); the booted app has already run it.
                    $morph_nullable = $nullable || $first_method_name_lc === 'nullablemorphs';
                    $table->setColumn(new SchemaColumn($column_name . '_type', 'string', $morph_nullable));
                    $table->setColumn(
                        Builder::$defaultMorphKeyType === 'int'
                            ? new SchemaColumn($column_name . '_id', 'int', $morph_nullable, unsigned: true)
                            : new SchemaColumn($column_name . '_id', 'string', $morph_nullable),
                    );
                    break;

                case 'uuidmorphs':
                case 'ulidmorphs':
                    $table->setColumn(new SchemaColumn($column_name . '_type', 'string', $nullable));
                    $table->setColumn(new SchemaColumn($column_name . '_id', 'string', $nullable));
                    break;

                case 'nullableuuidmorphs':
                case 'nullableulidmorphs':
                    $table->setColumn(new SchemaColumn($column_name . '_type', 'string', true));
                    $table->setColumn(new SchemaColumn($column_name . '_id', 'string', true));
                    break;

                case 'rename':
                    // $table->rename('new_name') - renames the table itself
                    $seen = $seen_names === null
                        ? $this->seenBy($connection, $column_name)
                        : isset($seen_names[$column_name]);
                    $table_name = $this->moveTable($bucket, $connection, $table_name, $column_name, $seen, $additive);
                    $table = $this->tableIn($bucket, $table_name) ?? $table;

                    break;

                case 'renamecolumn':
                    $new_column_name = $second_arg instanceof PhpParser\Node\Expr
                        ? $this->resolveStringArgument($second_arg)
                        : null;

                    if ($new_column_name !== null) {
                        $table->renameColumn($column_name, $new_column_name);
                    }

                    break;

                case 'set':
                    $table->setColumn(new SchemaColumn($column_name, SchemaColumn::TYPE_SET, $nullable, $second_arg_array ?? [], default: $default));
                    break;

                case 'softdeletesdatetime':
                case 'softdeletestz':
                case 'softdeletes':
                    $table->setColumn(new SchemaColumn($column_name, 'string', true, default: $default));
                    break;
            }
        }
    }

    /**
     * Recursively collect all statements from nested block structures
     * (if/elseif/else, try/catch/finally, foreach, for, while, do-while, switch).
     *
     * Does NOT recurse into closures or function bodies — those have their own
     * scope and are handled separately (e.g., the ->after() closure case).
     *
     * @param array<array-key, PhpParser\Node\Stmt> $stmts
     * @return list<PhpParser\Node\Stmt>
     * @psalm-mutation-free
     */
    private static function flattenStatements(array $stmts): array
    {
        $result = [];

        foreach ($stmts as $stmt) {
            $result[] = $stmt;

            // Recurse into block structures that may contain Schema/Blueprint calls
            $nested_blocks = match (true) {
                $stmt instanceof PhpParser\Node\Stmt\If_ => [
                    $stmt->stmts,
                    ...\array_map(static fn(PhpParser\Node\Stmt\ElseIf_ $e): array => $e->stmts, $stmt->elseifs),
                    ...($stmt->else instanceof \PhpParser\Node\Stmt\Else_ ? [$stmt->else->stmts] : []),
                ],
                $stmt instanceof PhpParser\Node\Stmt\TryCatch => [
                    $stmt->stmts,
                    ...\array_map(static fn(PhpParser\Node\Stmt\Catch_ $c): array => $c->stmts, $stmt->catches),
                    ...($stmt->finally instanceof \PhpParser\Node\Stmt\Finally_ ? [$stmt->finally->stmts] : []),
                ],
                $stmt instanceof PhpParser\Node\Stmt\Foreach_,
                $stmt instanceof PhpParser\Node\Stmt\For_,
                $stmt instanceof PhpParser\Node\Stmt\While_,
                $stmt instanceof PhpParser\Node\Stmt\Do_ => [$stmt->stmts],
                $stmt instanceof PhpParser\Node\Stmt\Switch_ => \array_map(
                    static fn(PhpParser\Node\Stmt\Case_ $c): array => $c->stmts,
                    $stmt->cases,
                ),
                default => [],
            };

            foreach ($nested_blocks as $block) {
                \array_push($result, ...self::flattenStatements($block));
            }
        }

        return $result;
    }

    /**
     * Check if a class name refers to the Schema facade or a subclass of it.
     * Handles the FQCN, the root-namespace 'Schema' alias, and custom subclasses.
     *
     * Note: is_a() with allow_string=true may trigger autoloading (a side effect),
     * so this method is not truly pure, but the side effect is harmless.
     * Psalm requires @psalm-pure here (MissingPureAnnotation) for security analysis.
     * @psalm-pure
     */
    private function isSchemaClass(mixed $class_name): bool
    {
        if (!\is_string($class_name)) {
            return false;
        }

        // Fast-path for the two common cases: avoids is_a() autoloading overhead
        // for 99% of migrations that use the standard facade or root-namespace alias.
        if ($class_name === Schema::class || $class_name === 'Schema') {
            return true;
        }

        // Fall back to subclass check for custom Schema facades.
        // is_a() with allow_string=true may trigger autoloading, which is acceptable
        // here — same pattern as resolveForeignKeyColumn() using reflection.
        try {
            return \is_a($class_name, Schema::class, true);
        } catch (\Exception) {
            // is_a() with allow_string=true may trigger autoloading; broken autoloaders
            // can throw RuntimeException or similar. \Error types (fatal autoloading failures)
            // are not caught — those indicate a genuinely broken environment.
            return false;
        }
    }

    private function isNullLiteral(PhpParser\Node\Expr $expr): bool
    {
        return $expr instanceof PhpParser\Node\Expr\ConstFetch && $expr->name->toLowerString() === 'null';
    }

    /**
     * Resolve a table or column name from a call argument expression.
     * Supports string literals ('users') and class constant fetches (User::TABLE).
     */
    private function resolveStringArgument(PhpParser\Node\Expr $expr): ?string
    {
        if ($expr instanceof PhpParser\Node\Scalar\String_) {
            return $expr->value;
        }

        if ($expr instanceof PhpParser\Node\Expr\ClassConstFetch) {
            return $this->resolveClassConstantString($expr);
        }

        return null;
    }

    /**
     * Resolve a class constant fetch (e.g. User::TABLE) to its string value.
     * Returns null if the class or constant cannot be resolved or isn't a string.
     *
     * Uses constant() which requires the class to be autoloadable — acceptable here
     * because the Laravel app is booted via Testbench before schema aggregation runs.
     * Same autoloading pattern as resolveForeignKeyColumn() which uses reflection.
     */
    private function resolveClassConstantString(PhpParser\Node\Expr\ClassConstFetch $node): ?string
    {
        if (!$node->class instanceof PhpParser\Node\Name || !$node->name instanceof PhpParser\Node\Identifier) {
            return null;
        }

        $class_name = $node->class->getAttribute('resolvedName');
        if (!\is_string($class_name) || $class_name === '') {
            return null;
        }

        // constant() throws \Error when the class doesn't exist (autoloading fails)
        // and \ValueError when the constant doesn't exist (PHP 8.0+).
        // Broken autoloaders may also throw \Exception subclasses.
        // Unlike is_a() which returns false for missing classes, constant() always
        // throws on failure — so \Throwable is the correct catch scope here.
        try {
            /** @var scalar|array<array-key, mixed>|null — constant() returns mixed, but class constants are always scalar, array, or null */
            $value = \constant($class_name . '::' . $node->name->name);
        } catch (\Throwable) {
            return null;
        }

        return \is_string($value) ? $value : null;
    }

    private function resolveDefaultValue(PhpParser\Node\Expr $expr): SchemaColumnDefault
    {
        if ($expr instanceof PhpParser\Node\Scalar\String_) {
            return SchemaColumnDefault::resolved($expr->value);
        }

        if ($expr instanceof PhpParser\Node\Scalar\LNumber) {
            return SchemaColumnDefault::resolved($expr->value);
        }

        if ($expr instanceof PhpParser\Node\Scalar\DNumber) {
            return SchemaColumnDefault::resolved($expr->value);
        }

        if ($expr instanceof PhpParser\Node\Expr\ConstFetch) {
            $parts = $expr->name->getParts();

            if ($parts === ['true'] || $parts === ['TRUE']) {
                return SchemaColumnDefault::resolved(true);
            }

            if ($parts === ['false'] || $parts === ['FALSE']) {
                return SchemaColumnDefault::resolved(false);
            }

            if ($parts === ['null'] || $parts === ['NULL']) {
                return SchemaColumnDefault::resolved(null);
            }

            return SchemaColumnDefault::unresolvable();
        }

        if ($expr instanceof PhpParser\Node\Expr\UnaryMinus) {
            if ($expr->expr instanceof PhpParser\Node\Scalar\LNumber) {
                return SchemaColumnDefault::resolved(-$expr->expr->value);
            }

            if ($expr->expr instanceof PhpParser\Node\Scalar\DNumber) {
                return SchemaColumnDefault::resolved(-$expr->expr->value);
            }
        }

        // new Expression('...'), variables, function calls → not statically resolvable
        return SchemaColumnDefault::unresolvable();
    }

    /**
     * Resolve a SchemaColumn for foreignIdFor()/foreignUuidFor()/foreignUlidFor() when called
     * with a class reference.
     *
     * foreignIdFor(User::class) resolves to 'user_id' (based on model's foreign key convention).
     * For foreignIdFor() the column type is determined by looking up the referenced model's primary
     * key in the already-parsed schema: if the PK is a string (e.g., uuid/ulid), the FK column is
     * also a string; otherwise it defaults to unsigned int. foreignUuidFor()/foreignUlidFor() pass
     * $always_string and always produce a string column.
     */
    private function resolveForeignKeyColumn(
        ?PhpParser\Node\Expr $first_arg,
        ?PhpParser\Node\Expr $second_arg,
        bool $nullable,
        ?SchemaColumnDefault $default,
        bool $always_string = false,
    ): ?SchemaColumn {
        if (!$first_arg instanceof PhpParser\Node\Expr\ClassConstFetch) {
            return null;
        }

        if (
            !$first_arg->class instanceof PhpParser\Node\Name
            || !$first_arg->name instanceof PhpParser\Node\Identifier
            || $first_arg->name->name !== 'class'
        ) {
            return null;
        }

        $class_name = $first_arg->class->getAttribute('resolvedName');

        if (!\is_string($class_name)) {
            return null;
        }

        // The schema is built at plugin init, before Psalm populates its storage, so only the
        // autoloader can answer here. A class whose load raises (a deprecation, under Psalm's error
        // handler) must drop this one column, not escape to Plugin::__invoke() and disable the whole
        // plugin (#1652).
        try {
            // A misspelled or missing class throws ReflectionException, caught below.
            /** @psalm-suppress ArgumentTypeCoercion */
            $reflection = new \ReflectionClass($class_name);
            if (!$reflection->isSubclassOf(Model::class)) {
                return null;
            }

            $instance = $reflection->newInstanceWithoutConstructor();
        } catch (\Throwable) {
            return null;
        }

        // Column name: omitted (or literal null) uses the model's foreign key convention. An explicit
        // argument that can't be resolved statically (self::X, variable, call) names an unknown column,
        // so register nothing rather than overwrite the conventional column with the wrong type.
        if (!$second_arg instanceof \PhpParser\Node\Expr || $this->isNullLiteral($second_arg)) {
            $column_name = $instance->getForeignKey();
        } else {
            $column_name = $this->resolveStringArgument($second_arg);

            if ($column_name === null || $column_name === '') {
                return null;
            }
        }

        // foreignUuidFor()/foreignUlidFor() always create a string column, whatever the PK type.
        if ($always_string) {
            return new SchemaColumn($column_name, 'string', $nullable, default: $default);
        }

        // Resolve type from the referenced model's primary key in the parsed schema, read on the model's own
        // connection: Laravel picks the column type from the model, wherever its table lives.
        // If the PK column is a string (uuid, ulid, etc.), the FK should also be string.
        // The table and key are read first, so a getConnectionName() with side effects cannot change them.
        $table_name = $instance->getTable();
        $key_name = $this->asNonEmptyString($instance->getKeyName());

        // A getConnectionName() override may resolve a tenant or read an uninitialized property on this
        // constructorless instance: read it like the class load above (#1652), falling back to the default.
        try {
            $model_connection = $instance->getConnectionName();
        } catch (\Throwable) {
            $model_connection = null;
        }

        $model_connection = \is_string($model_connection) ? self::normalizeConnection($model_connection) : null;
        $referenced_table = $this->findTable($model_connection === false ? null : $model_connection, $table_name);
        $pk_column = $key_name !== null
            ? $referenced_table->columns[$key_name] ?? null
            : null;

        if ($pk_column !== null && $pk_column->type === 'string') {
            return new SchemaColumn($column_name, 'string', $nullable, default: $default);
        }

        // Default: unsigned int — either the PK is actually an int, or the referenced
        // table hasn't been parsed yet (migration ordering). We can't safely call
        // getKeyType() because newInstanceWithoutConstructor() skips trait initialization.
        return new SchemaColumn($column_name, 'int', $nullable, default: $default, unsigned: true);
    }

    /**
     * Laravel documents getKeyName() as string, but its untyped backing property is null/empty
     * in real keyless models. The mixed boundary normalizes that false contract without suppression.
     *
     * @return non-empty-string|null
     * @psalm-pure
     */
    private function asNonEmptyString(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? $value : null;
    }
}
