<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;

function showPosts(\Illuminate\Http\Request $request): void {
    $postId = $request->input('id'); // error: MixedAssignment "Unable to determine the type that $postId is being assigned to"
    foreach (DB::cursor("SELECT * FROM posts WHERE id = " . $postId) as $_post) { // error: TaintedSql "Detected tainted SQL", MixedOperand "Right operand cannot be mixed"
    }
}
?>
