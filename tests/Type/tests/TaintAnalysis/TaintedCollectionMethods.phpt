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

/** Taint a collection holds reaches the results of its methods. One finding per function, in source order. */
function collectionFirst(Request $request): void {
    \exec((string) $request->collect('name')->first());
}

function collectionGet(Request $request): void {
    \exec((string) collect([$request->input('x')])->get(0));
}

function collectionLast(): void {
    \exec((string) collect([1, userInput()])->last());
}

function constructed(): void {
    \exec((new Collection([userInput()]))->sole());
}

function made(): void {
    \exec(Collection::make([['active' => true, 'name' => userInput()]])->firstWhere('active', true)['name'] ?? '');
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

/** @param EloquentCollection<int, \App\Models\Customer> $customers */
function eloquent(EloquentCollection $customers): void {
    \exec((string) $customers->toBase()->concat([userInput()])->last());
}

/** @psalm-taint-source input */
function userCustomer(): \App\Models\Customer { return new \App\Models\Customer(); }

function eloquentReceiver(): void {
    \exec((new EloquentCollection([userCustomer()]))->load('vehicles')->unique()->toJson());
}

function chain(Request $request): void {
    \exec($request->collect('x')->filter()->values()->unique()->sortBy('n')->implode(','));
}

/** A key of the result is an item of the collection. */
function flipped(): void {
    \exec((string) collect([userInput()])->flip()->keys()->first());
}

function nested(): void {
    \exec((string) collect([userInput()])->chunk(2)->first()?->first());
}

/** Re-indexed: the item leaves key 0 of the argument for another one. */
function concatenated(): void {
    \exec(collect(['a'])->concat([userInput()])->all()[1]);
}

function combined(): void {
    \exec(collect(['k'])->combine([userInput()])->all()['k'] ?? '');
}

function pushed(): void {
    \exec((string) collect(['a'])->push(userInput())->last());
}

function prepended(): void {
    \exec(collect([userInput()])->prepend('a')->all()[1]);
}

function zipped(): void {
    \exec((string) collect(['a'])->zip([userInput()])->first()?->last());
}

function lazyFirstDefault(): void {
    \exec(LazyCollection::make(['a'])->first(null, userInput()));
}

function lazyLastDefault(): void {
    \exec(LazyCollection::make(['a'])->last(null, userInput()));
}

/** Laravel declares numbers, which hold no taint, but the result is the items themselves. */
function mode(): void {
    /** @var list<string> $modes */
    $modes = collect([userInput()])->mode();
    \exec(\implode(',', $modes));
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
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
