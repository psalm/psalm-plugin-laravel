<?php declare(strict_types=1);

class EloquentColumnSinkPost extends \Illuminate\Database\Eloquent\Model {}

function unsafeEloquentColumnWhere(\Illuminate\Http\Request $request): void {
    $column = $request->input('column'); // error: MixedAssignment "Unable to determine the type that $column is being assigned to"

    EloquentColumnSinkPost::where($column, 'safe-value'); // error: MixedArgument "Argument 1 of Illuminate\Database\Eloquent\Builder::where cannot be mixed, expecting Closure[impure](Illuminate\Database\Eloquent\Builder<EloquentColumnSinkPost&static>):mixed|Illuminate\Contracts\Database\Query\Expression|array<array-key, mixed>|string", TaintedSql "Detected tainted SQL"
}
?>
