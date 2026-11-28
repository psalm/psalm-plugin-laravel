--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function unsafeInsertOrIgnoreUsing(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $query = $request->input('query');

    $builder->insertOrIgnoreUsing(['id', 'name'], $query);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
