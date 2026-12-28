<?php declare(strict_types=1);

function filterPosts(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder(); // error: TooFewArguments "Too few arguments for Illuminate\Database\Query\Builder::__construct - expecting connection to be passed"
    $builder->whereRaw((string) $request->filter); // error: TaintedSql "Detected tainted SQL"
}
?>
