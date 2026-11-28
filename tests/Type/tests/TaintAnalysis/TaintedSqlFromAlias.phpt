--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function unsafeFromAlias(\Illuminate\Http\Request $request): void {
    $builder = new \Illuminate\Database\Query\Builder();
    $alias = $request->input('alias');

    $builder->from('users', $alias);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
