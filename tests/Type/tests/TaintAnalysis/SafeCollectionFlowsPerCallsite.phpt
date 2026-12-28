--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionFlowsPerCallsite;

use Illuminate\Http\Request;

/**
 * Only the controls report. Every silent case has a sink of its own.
 *
 * @psalm-taint-sink html $value
 */
function sinkEscaped(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkClean(mixed $value): void { echo \gettype($value); }

/** @psalm-taint-sink html $value */
function sinkControl(mixed $value): void { echo \gettype($value); }

/** The result of `map()` is what the callback returns, not the items. */
function escaped(Request $request): void {
    sinkEscaped($request->collect('x')->map(fn (mixed $item): string => e((string) $item))->first());
    sinkControl($request->collect('x')->map(fn (mixed $item): string => \trim((string) $item))->first());
}

/** A clean collection next to a tainted one stays clean. */
function perCallsite(Request $request): void {
    sinkControl($request->collect('x')->filter()->first());
    sinkClean(collect(['a'])->filter()->first());
    $request->collect('x')->each(function (mixed $item): void { sinkControl($item); });
    collect(['a'])->each(function (string $item): void { sinkClean($item); });
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
TaintedHtml on line %d: Detected tainted HTML
