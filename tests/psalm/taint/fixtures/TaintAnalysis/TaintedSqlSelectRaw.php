<?php declare(strict_types=1);

function getPostStats(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $column = $request->input('column'); // error: MixedAssignment "Unable to determine the type that $column is being assigned to"
    $builder->selectRaw($column); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::selectRaw cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
}
?>
