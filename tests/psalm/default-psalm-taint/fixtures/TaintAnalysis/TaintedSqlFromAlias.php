<?php declare(strict_types=1);

function unsafeFromAlias(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $alias = $request->input('alias'); // error: MixedAssignment "Unable to determine the type that $alias is being assigned to"

    $builder->from('users', $alias); // error: MixedArgument "Argument 2 of Illuminate\Database\Query\Builder::from cannot be mixed, expecting null|string", TaintedSql "Detected tainted SQL"
}
?>
