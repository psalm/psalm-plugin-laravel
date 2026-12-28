<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
// psalm-tester: requires laravel/framework >=13.40.0
declare(strict_types=1);

// Tools\Request takes its casts from InteractsWithData, so Laravel 13.40's `$strict` flag reaches it
// with the framework version, not the laravel/ai one.

function toolStrictStringIsTainted(\Laravel\Ai\Tools\Request $request): void {
    \Illuminate\Support\Facades\DB::delete('DELETE FROM users WHERE name = ' . (string) $request->string('q', null, true)); // error: TaintedSql "Detected tainted SQL"
}

function toolStrictIntegerIsSafe(\Laravel\Ai\Tools\Request $request): void {
    \Illuminate\Support\Facades\DB::delete('DELETE FROM users WHERE id = ' . $request->integer('id', 0, true));
}
?>
