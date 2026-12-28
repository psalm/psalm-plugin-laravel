<?php declare(strict_types=1);

function unsafeColumnWhere(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $column = $request->input('column'); // error: MixedAssignment "Unable to determine the type that $column is being assigned to"

    $builder->where($column, 'safe-value'); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::where cannot be mixed, expecting Closure[impure]|Illuminate\Contracts\Database\Query\Expression|array<array-key, mixed>|string", TaintedSql "Detected tainted SQL"
}
?>
