<?php declare(strict_types=1);

function unsafeInsertOrIgnoreUsing(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $query = $request->input('query'); // error: MixedAssignment "Unable to determine the type that $query is being assigned to"

    $builder->insertOrIgnoreUsing(['id', 'name'], $query); // error: MixedArgument "Argument 2 of Illuminate\Database\Query\Builder::insertOrIgnoreUsing cannot be mixed, expecting Closure[impure]|Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>|Illuminate\Database\Query\Builder|string", TaintedSql "Detected tainted SQL"
}
?>
