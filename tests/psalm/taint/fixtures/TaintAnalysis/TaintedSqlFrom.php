<?php declare(strict_types=1);

function unsafeFrom(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $table = $request->input('table'); // error: MixedAssignment "Unable to determine the type that $table is being assigned to"

    $builder->from($table); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::from cannot be mixed, expecting Closure[impure]|Illuminate\Contracts\Database\Query\Expression|Illuminate\Database\Eloquent\Builder<Illuminate\Database\Eloquent\Model>|Illuminate\Database\Query\Builder|string", TaintedSql "Detected tainted SQL"
}
?>
