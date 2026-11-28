--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function showPosts(\Illuminate\Http\Request $request): void {
    $postId = $request->input('id');
    foreach (DB::cursor("SELECT * FROM posts WHERE id = " . $postId) as $_post) {
    }
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
