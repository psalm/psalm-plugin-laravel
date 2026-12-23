<?php declare(strict_types=1);

function exportPosts(\Illuminate\Http\Request $request): void {
    $conn = new \Illuminate\Database\Connection(new \PDO('sqlite::memory:'));
    $sql = $request->input('query'); // error: MixedAssignment "Unable to determine the type that $sql is being assigned to"
    $conn->unprepared($sql); // error: MixedArgument "Argument 1 of Illuminate\Database\Connection::unprepared cannot be mixed, expecting string", TaintedSql "Detected tainted SQL"
}
?>
