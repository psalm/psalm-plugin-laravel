--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function exportPosts(\Illuminate\Http\Request $request): void {
    $conn = new \Illuminate\Database\Connection(new \PDO('sqlite::memory:'));
    $sql = $request->input('query');
    $conn->unprepared($sql);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
