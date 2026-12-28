<?php declare(strict_types=1);

function unsafeOrderBy(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $column = $request->input('sort'); // error: MixedAssignment "Unable to determine the type that $column is being assigned to"

    $builder->orderBy($column); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::orderBy cannot be mixed, expecting Closure[impure]|Illuminate\Contracts\Database\Query\Expression|Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>|Illuminate\Database\Query\Builder|string", TaintedSql "Detected tainted SQL"
}
?>
