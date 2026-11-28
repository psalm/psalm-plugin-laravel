--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function storeSearch(\Illuminate\Http\Request $request): void {
    session(['search' => $request->input('search')]);
}

function unsafeSessionHelperQuery(): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $searchTerm = session('search');

    $builder->raw($searchTerm);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
