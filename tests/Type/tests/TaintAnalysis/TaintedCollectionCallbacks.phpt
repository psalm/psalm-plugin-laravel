--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionCallbacks;

use Illuminate\Http\Request;
use Illuminate\Support\LazyCollection;

/** @psalm-taint-source input */
function userInput(): string { return ''; }

/** A callback gets the items, and what it returns is in the result. One finding per function, in source order. */
function eachItem(): void {
    collect([userInput()])->each(function (string $item): void {
        \exec($item);
    });
}

function mapKeepsItems(Request $request): void {
    \exec((string) $request->collect('x')->map(fn (mixed $item): string => (string) $item)->first());
}

/** The collection is clean, only what the callback returns is tainted. */
function mapReturnsTaint(): void {
    \exec((string) collect([1])->map(fn (): string => userInput())->first());
}

function lazyMapReturnsTaint(): void {
    \exec((string) LazyCollection::make([1])->map(fn (): string => userInput())->first());
}

function mapWithKeys(): void {
    \exec((string) collect([1])->mapWithKeys(fn (): array => ['k' => userInput()])->get('k'));
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
