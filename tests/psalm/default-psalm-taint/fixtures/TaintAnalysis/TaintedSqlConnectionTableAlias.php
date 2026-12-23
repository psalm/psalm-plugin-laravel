<?php declare(strict_types=1);

function unsafeConnectionTableAlias(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Database\Connection $connection */
    $connection = app()->make(\Illuminate\Database\Connection::class);
    $alias = $request->input('alias'); // error: MixedAssignment "Unable to determine the type that $alias is being assigned to"

    $connection->table('users', $alias); // error: MixedArgument "Argument 2 of Illuminate\Database\Connection::table cannot be mixed, expecting null|string", TaintedSql "Detected tainted SQL"
}
?>
