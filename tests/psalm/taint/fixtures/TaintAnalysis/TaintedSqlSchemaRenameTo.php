<?php declare(strict_types=1);

function unsafeSchemaRenameTo(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $to = $request->input('to'); // error: MixedAssignment "Unable to determine the type that $to is being assigned to"

    $schema->rename('old_table', $to); // error: MixedArgument "Argument 2 of Illuminate\Database\Schema\Builder::rename cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
}
?>
