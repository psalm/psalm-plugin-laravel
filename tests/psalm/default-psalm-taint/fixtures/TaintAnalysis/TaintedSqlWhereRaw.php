<?php declare(strict_types=1);

function filterPosts(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $filter = $request->input('filter'); // error: MixedAssignment "Unable to determine the type that $filter is being assigned to"
    $builder->whereRaw($filter); // error: MixedArgument "Argument 1 of Illuminate\Database\Query\Builder::whereRaw cannot be mixed, expecting Illuminate\Contracts\Database\Query\Expression|string", TaintedSql "Detected tainted SQL"
}
?>
