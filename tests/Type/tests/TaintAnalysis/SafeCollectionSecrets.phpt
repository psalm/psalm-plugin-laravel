--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\CollectionSecrets;

use Illuminate\Support\Collection;

/** @psalm-taint-source user_secret */
function password(): string { return ''; }

/**
 * @return Collection<int, string>
 * @psalm-taint-source user_secret
 */
function passwords(): Collection { return new Collection(); }

function show(string $value): void { echo \strlen($value); }

/** Secrets do not flow through a collection, or every closure that gets an item would report TaintedStackTrace. */
function secretInCollection(): void {
    collect([password()])->map(fn (string $item): string => $item);
    (new Collection([password()]))->each(function (string $item): void { echo \strlen($item); });
    show((string) collect(['a'])->map(fn (): string => password())->first());
}

/** The collection itself is the source. */
function secretCollection(): void {
    passwords()->each(function (string $item): void { echo \strlen($item); });
    show((string) passwords()->first());
}

/** The control. */
function direct(): void {
    show(password());
}
?>
--EXPECTF--
TaintedStackTrace on line %d: Detected a user secret passed to a parameter that stack traces print: mark it #[\SensitiveParameter]
