<?php declare(strict_types=1);

function unsafeSchemaCreate(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $table = $request->input('table'); // error: MixedAssignment "Unable to determine the type that $table is being assigned to"

    $schema->create($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) { // error: MixedArgument "Argument 1 of Illuminate\Database\Schema\Builder::create cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
        $blueprint->id();
    });
}
?>
