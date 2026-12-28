<?php declare(strict_types=1);

function unsafeSchemaRename(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $from = $request->input('from'); // error: MixedAssignment "Unable to determine the type that $from is being assigned to"

    $schema->rename($from, 'new_table'); // error: MixedArgument "Argument 1 of Illuminate\Database\Schema\Builder::rename cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
}
?>
