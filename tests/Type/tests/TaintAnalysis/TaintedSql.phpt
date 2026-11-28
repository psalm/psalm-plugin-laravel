--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function searchPosts(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $searchTerm = $request->input('search');

    $builder->raw($searchTerm);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
