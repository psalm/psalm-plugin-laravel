<?php declare(strict_types=1);

function storeSearch(\Illuminate\Http\Request $request, \Illuminate\Session\Store $session): void {
    $session->put('search', $request->input('search'));
}

function unsafeSessionQuery(\Illuminate\Session\Store $session): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $searchTerm = $session->get('search'); // error: MixedAssignment "Unable to determine the type that $searchTerm is being assigned to"

    $builder->raw($searchTerm); // error: TaintedSql "Detected tainted SQL"
}
?>
