<?php declare(strict_types=1);

function listPosts(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $sortClause = $request->input('sort'); // error: MixedAssignment "Unable to determine the type that $sortClause is being assigned to"
    $builder->orderByRaw($sortClause); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::orderByRaw cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
}
?>
