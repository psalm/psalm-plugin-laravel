--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionCallbacks;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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

function flatMap(): void {
    \exec((string) collect([1])->flatMap(fn (): array => [userInput()])->first());
}

function mapToGroups(): void {
    \exec((string) collect([1])->mapToGroups(fn (): array => ['k' => userInput()])->first()?->first());
}

function implodeCallback(): void {
    \exec(collect([1])->implode(fn (): string => userInput(), ','));
}

/** The keys are those the callback returns. */
function mapToGroupsKeys(): void {
    \exec((string) collect([1])->mapToGroups(fn (): array => [userInput() => 1])->keys()->first());
}

function countByKeys(): void {
    \exec((string) collect([1])->countBy(fn (): string => userInput())->keys()->first());
}

function pipe(): void {
    \exec(collect([userInput()])->pipe(fn (Collection $items): string => $items->implode(',')));
}

function reduce(): void {
    \exec(collect([userInput()])->reduce(fn (string $carry, string $item): string => $carry . $item, ''));
}

/** The callback gets back what it returned for the item before. */
function reduceCarry(): void {
    collect([1, 2])->reduce(function (string $carry): string {
        \exec($carry);

        return userInput();
    }, '');
}

/** The callback gets `$initial` for the first item. */
function reduceInitial(): void {
    collect(['x'])->reduce(function (string $carry): string {
        \exec($carry);

        return '';
    }, userInput());
}

/** Callbacks that only test, group or compare items get them too: one method per name of the callback parameter. */
function containsCallback(): void {
    collect([userInput()])->contains(function (string $item): bool {
        \exec($item);

        return true;
    });
}

function takeUntilCallback(): void {
    collect([userInput()])->takeUntil(function (string $item): bool {
        \exec($item);

        return true;
    });
}

function sortByCallback(): void {
    collect([userInput()])->sortBy(function (string $item): int {
        \exec($item);

        return 1;
    });
}

function groupByCallback(): void {
    collect([userInput()])->groupBy(function (string $item): string {
        \exec($item);

        return 'group';
    });
}

function keyByCallback(): void {
    collect([userInput()])->keyBy(function (string $item): string {
        \exec($item);

        return 'key';
    });
}

function countByCallback(): void {
    LazyCollection::make([userInput()])->countBy(function (string $item): string {
        \exec($item);

        return 'key';
    });
}

/** `max()` returns what the callback returns. */
function maxReturnsTaint(): void {
    \exec((string) collect([1])->max(fn (): string => userInput()));
}

/** The duplicates are what the callback returns, not the items. */
function duplicatesReturnsTaint(): void {
    \exec((string) collect([1, 1])->duplicates(fn (): string => userInput())->first());
}

/** Returns the collection itself, or what the callback returns. */
function whenEmptyKeepsItems(): void {
    \exec((string) collect([userInput()])->whenEmpty(fn (): Collection => collect(['none']))->first());
}

function whenEmptyReturnsTaint(): void {
    \exec((string) collect([])->whenEmpty(fn (): Collection => collect([userInput()]))->first());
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
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
TaintedShell on line %d: Detected tainted shell code
