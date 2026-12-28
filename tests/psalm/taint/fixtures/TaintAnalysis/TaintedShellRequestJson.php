<?php declare(strict_types=1);

function archive(\Illuminate\Http\Request $request): void {
    system('gzip ' . (string) $request->json('payload')); // error: TaintedShell "Detected tainted shell code"
}
?>
