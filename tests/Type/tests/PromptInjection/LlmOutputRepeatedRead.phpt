--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelAiCapability::skipUnlessInstalled();
--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function readAfterGuard(\Laravel\Ai\Responses\AgentResponse $response): void {
    // The guard reads `$response->text` first; the read inside the branch is a second
    // read of the same property in one scope, and must be sourced on its own.
    if ($response->text !== '') {
        $query = 'SELECT ' . $response->text;
        \Illuminate\Support\Facades\DB::select($query);
    }
}

function readAfterLengthCheck(\Laravel\Ai\Responses\AgentResponse $response): void {
    if (strlen($response->text) > 0) {
        \Illuminate\Support\Facades\DB::select($response->text);
    }
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
