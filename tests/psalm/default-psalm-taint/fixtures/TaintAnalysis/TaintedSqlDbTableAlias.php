<?php declare(strict_types=1);

function unsafeDbTableAlias(\Illuminate\Http\Request $request): void {
    $alias = $request->input('alias'); // error: MixedAssignment "Unable to determine the type that $alias is being assigned to"

    \Illuminate\Support\Facades\DB::table('users', $alias); // error: MixedArgument "Argument 2 of Illuminate\Support\Facades\DB::table cannot be mixed, expecting null|string", TaintedSql "Detected tainted SQL"
}
?>
