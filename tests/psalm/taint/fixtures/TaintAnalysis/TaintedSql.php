<?php declare(strict_types=1);

function searchPosts(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $searchTerm = $request->input('search'); // error: MixedAssignment "Unable to determine the type that $searchTerm is being assigned to"

    $builder->raw($searchTerm); // error: TaintedSql "Detected tainted SQL"
}
?>
