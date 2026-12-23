<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

function runToolSqlLookup(\Laravel\Ai\Tools\Request $request): void {
    // The model picked the value of `q`; treat it like Request::input(): attacker-controllable.
    // `string()` (from the InteractsWithData stub) is annotated `@psalm-taint-source input`, so the
    // Stringable it returns carries taint into the SQL sink below.
    $needle = (string) $request->string('q');

    \Illuminate\Support\Facades\DB::delete('DELETE FROM users WHERE name = ' . $needle); // error: TaintedSql "Detected tainted SQL"
}
?>
