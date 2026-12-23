<?php declare(strict_types=1);

/** @psalm-taint-source html */
function taintedHtml(): string { return '<b>'; }

function reported(): void {
    echo value(fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
    echo rescue(fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
    echo once(fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
    echo with('x', fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
    echo retry(3, fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
    echo \Illuminate\Support\Facades\DB::transaction(fn () => taintedHtml()); // error: TaintedHtml "Detected tainted HTML"
}
?>
