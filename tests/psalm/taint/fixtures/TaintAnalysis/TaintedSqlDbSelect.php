<?php declare(strict_types=1);

function showPost(\Illuminate\Http\Request $request): void {
    $conn = new \Illuminate\Database\Connection(new \PDO('sqlite::memory:'));
    $postId = $request->input('id'); // error: MixedAssignment "Unable to determine the type that $postId is being assigned to"
    $conn->select("SELECT * FROM posts WHERE id = " . $postId); // error: TaintedSql "Detected tainted SQL", MixedOperand "Right operand cannot be mixed"
}
?>
