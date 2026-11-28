--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function getPostStats(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $column = $request->input('column');
    $builder->selectRaw($column);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
