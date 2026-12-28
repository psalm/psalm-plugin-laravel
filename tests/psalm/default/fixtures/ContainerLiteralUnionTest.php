<?php declare(strict_types=1);

// `app($flag ? 'cache' : 'db')` has a union-of-string-literals abstract. ContainerResolver resolves
// every literal through the container and returns the combined union, or declines (mixed) when any
// element cannot be resolved or when a non-literal member is mixed in.

use Illuminate\Cache\CacheManager;
use Illuminate\Database\DatabaseManager;
use function Psalm\Testing\assertType;

function literalUnionViaApp(bool $flag): int
{
    $manager = app($flag ? 'cache' : 'db');
    assertType('CacheManager|DatabaseManager', $manager);
    return \spl_object_id($manager);
}

function literalUnionViaResolve(bool $flag): int
{
    $manager = resolve($flag ? 'cache' : 'db');
    assertType('CacheManager|DatabaseManager', $manager);
    return \spl_object_id($manager);
}

function classConstantUnion(bool $flag): int
{
    $manager = app($flag ? CacheManager::class : DatabaseManager::class);
    assertType('CacheManager|DatabaseManager', $manager);
    return \spl_object_id($manager);
}

function literalUnionViaMake(bool $flag): int
{
    $manager = app()->make($flag ? 'cache' : 'db');
    assertType('CacheManager|DatabaseManager', $manager);
    return \spl_object_id($manager);
}

function literalUnionViaArrayAccess(bool $flag): int
{
    $manager = app()[$flag ? 'cache' : 'db'];
    assertType('CacheManager|DatabaseManager', $manager);
    return \spl_object_id($manager);
}

// An alias and its concrete class name resolve to the same class: one atomic.
function sameClassCollapses(bool $flag): int
{
    $manager = app($flag ? 'cache' : CacheManager::class);
    assertType('CacheManager', $manager);
    return \spl_object_id($manager);
}

// One unresolvable element declines the whole call: a partial union would be unsound.
function unresolvableBranchDeclines(bool $flag): void
{
    assertType('mixed', app($flag ? 'cache' : 'definitely-not-bound'));
    $manager = app($flag ? 'cache' : 'definitely-not-bound'); // error: MixedAssignment "Unable to determine the type that $manager is being assigned to", UnusedVariable "$manager is never referenced or the value is not used"
}

// A literal mixed with a non-literal member declines.
/** @param 'cache'|class-string<\Illuminate\Routing\Redirector> $abstract */
function literalWithClassStringDeclines(string $abstract): void
{
    assertType('mixed', app($abstract));
    $manager = app($abstract); // error: MixedAssignment "Unable to determine the type that $manager is being assigned to", UnusedVariable "$manager is never referenced or the value is not used"
}
?>
