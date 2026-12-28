--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionMethods;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Enumerable;
use Illuminate\Support\LazyCollection;

/** @psalm-taint-source input */
function userInput(): string { return ''; }

/** What a collection holds is in the results of its methods. One finding per function, in source order. */
function chain(Request $request): void {
    \exec($request->collect('x')->filter()->values()->unique()->sortBy('n')->implode(','));
}

function constructed(): void {
    \exec((string) (new Collection([userInput()]))->last());
}

function made(): void {
    \exec(Collection::make([['active' => true, 'name' => userInput()]])->firstWhere('active', true)['name'] ?? '');
}

function plucked(): void {
    \exec((string) collect([['name' => userInput()]])->pluck('name')->first());
}

function grouped(): void {
    \exec((string) collect([userInput()])->groupBy('type')->first()?->first());
}

function lazy(): void {
    \exec((string) LazyCollection::make([userInput()])->filter()->values()->first());
}

/** @param Enumerable<int, string> $items */
function enumerable(Enumerable $items): void {
    \exec((string) $items->first());
}

function enumerableCaller(): void {
    enumerable(collect([userInput()]));
}

/** @psalm-taint-source input */
function userCustomer(): \App\Models\Customer { return new \App\Models\Customer(); }

function eloquent(): void {
    \exec((new EloquentCollection([userCustomer()]))->unique()->toJson());
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
