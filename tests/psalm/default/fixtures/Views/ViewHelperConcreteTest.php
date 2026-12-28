<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

// view() narrows past the stub's contract fallback: zero-arg narrows to the app's
// actual resolved factory class (the standard \Illuminate\View\Factory here), and
// argument-supplied calls narrow to the concrete \Illuminate\View\View.

$_factory = view();

$_shared = $_factory->getShared();
assertType('\\Illuminate\\View\\Factory', $_factory);

$_view = view('welcome');
assertType('array<array-key, mixed>', $_shared);

$_fragment = view('welcome')->fragment('x');
assertType('\\Illuminate\\View\\View', $_view);

// func_num_args() === 0 is Laravel's own branch condition — a supplied `null` first
// argument still takes the "argument supplied" branch (view(null) !== view()).
$_viewFromNull = view(null);
assertType('string', $_fragment);

$_viewWithData = view('welcome', ['k' => 'v'], []);
assertType('\\Illuminate\\View\\View', $_viewFromNull);

// A trailing spread hides neither the count (provably >= 1) nor the view name,
// so the argument-supplied narrowing still applies.
/** @psalm-var list<array<string, mixed>> $trailing */
$trailing = [];
assertType('\\Illuminate\\View\\View', $_viewWithData);
$_viewTrailingSpread = view('welcome', ...$trailing);

// A leading spread hides the argument count: an empty spread returns the factory,
// a non-empty one returns a View. The result is the sound union of both contracts,
// NOT a bare View — otherwise a concrete-only call would be falsely accepted on
// what is actually the factory at runtime.
/** @psalm-var list{0?: string} $args */
$args = [];
assertType('\\Illuminate\\View\\View', $_viewTrailingSpread);
$_viewLeadingSpread = view(...$args);
assertType('\\Illuminate\\Contracts\\View\\Factory|\\Illuminate\\Contracts\\View\\View', $_viewLeadingSpread);
?>
