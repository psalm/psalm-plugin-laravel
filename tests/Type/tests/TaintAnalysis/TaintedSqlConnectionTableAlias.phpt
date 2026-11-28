--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function unsafeConnectionTableAlias(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Connection $connection */
    $connection = app()->make(\Illuminate\Database\Connection::class);
    $alias = $request->input('alias');

    $connection->table('users', $alias);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
