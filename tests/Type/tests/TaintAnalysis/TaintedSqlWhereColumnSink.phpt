--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function unsafeColumnWhere(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $column = $request->input('column');

    $builder->where($column, 'safe-value');
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
