<?php declare(strict_types=1);

/** @psalm-suppress MixedAssignment, MixedArgument */
function unsafeInsertUsingColumns(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $columns = $request->input('columns');

    $builder->insertUsing($columns, 'SELECT id, name FROM other_table'); // error: TaintedSql "Detected tainted SQL"
}
?>
