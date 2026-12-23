<?php declare(strict_types=1);

/**
 * Direct Builder::hasTable() call path. Exercises the `@psalm-taint-sink sql $table`
 * annotation on the Builder stub (stubs/common/Database/Schema/Builder.phpstub). Mirrors
 * sibling TaintedSqlSchemaDrop / Rename / Table tests in this directory.
 *
 * Facade variant lives in TaintedSqlSchemaHasTable.phpt.
 */
function unsafeSchemaBuilderHasTable(\Illuminate\Http\Request $request): bool {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $table = $request->input('table'); // error: MixedAssignment "Unable to determine the type that $table is being assigned to"

    return $schema->hasTable($table); // error: MixedArgument "Argument 1 of Illuminate\Database\Schema\Builder::hasTable cannot be mixed, expecting Stringable[impure]|string", TaintedSql "Detected tainted SQL"
}
?>
