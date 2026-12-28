<?php declare(strict_types=1);

function unsafeSchemaTable(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $table = $request->input('table'); // error: MixedAssignment "Unable to determine the type that $table is being assigned to"

    $schema->table($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) { // error: MixedArgument "Argument 1 of Illuminate\Database\Schema\Builder::table cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
        $blueprint->string('name');
    });
}
?>
