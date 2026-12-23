<?php declare(strict_types=1);

function unsafeDbTable(\Illuminate\Http\Request $request): void {
    $table = $request->input('table'); // error: MixedAssignment "Unable to determine the type that $table is being assigned to"

    \Illuminate\Support\Facades\DB::table($table); // error: MixedArgument "Argument 1 of Illuminate\Support\Facades\DB::table cannot be mixed, expecting Closure[impure]|Illuminate\Contracts\Database\Query\Expression|Illuminate\Database\Query\Builder|UnitEnum|string", TaintedSql "Detected tainted SQL"
}
?>
