--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function unsafeSchemaTable(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Schema\Builder $schema */
    $schema = app()->make(\Illuminate\Database\Schema\Builder::class);
    $table = $request->input('table');

    $schema->table($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) {
        $blueprint->string('name');
    });
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
