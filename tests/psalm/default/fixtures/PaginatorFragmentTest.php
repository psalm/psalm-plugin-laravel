<?php declare(strict_types=1);

use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use function Psalm\Testing\assertType;

// fragment() is get-or-set: a null arg reads the fragment (string|null), any other arg
// sets it and returns the paginator (carrying its templates) for chaining.

/**
 * The reported shape (#1925): the setter result must stay a paginator, not `$this|string|null`.
 *
 * @param LengthAwarePaginator<int, stdClass> $p
 */
function reported_chain(LengthAwarePaginator $p): void
{
    $_html = $p->fragment('members')->links();
    assertType('Illuminate\\Contracts\\Support\\Htmlable', $_html);
}

/** @param LengthAwarePaginator<int, string> $paginator */
function length_aware_fragment(LengthAwarePaginator $paginator): void
{
    $_get = $paginator->fragment();

    $_explicit_null = $paginator->fragment(null);
    assertType('string|null', $_get);

    $_set = $paginator->fragment('foo');
    assertType('string|null', $_explicit_null);

    $_chained = $paginator->fragment('foo')->items();
    assertType('LengthAwarePaginator<int, string>', $_set);
    assertType('array<int, string>', $_chained);
}

/** @param Paginator<int, string> $paginator */
function simple_paginator_fragment(Paginator $paginator): void
{
    $_get = $paginator->fragment();

    $_set = $paginator->fragment('foo');
    assertType('string|null', $_get);

    $_chained = $paginator->fragment('foo')->items();
    assertType('Paginator<int, string>', $_set);
    assertType('array<int, string>', $_chained);
}

/** @param CursorPaginator<int, string> $paginator */
function cursor_paginator_fragment(CursorPaginator $paginator): void
{
    $_get = $paginator->fragment();

    $_set = $paginator->fragment('foo');
    assertType('string|null', $_get);

    $_chained = $paginator->fragment('foo')->items();
    assertType('CursorPaginator<int, string>', $_set);
    assertType('array<int, string>', $_chained);
}

/** @param LengthAwarePaginatorContract<int, string> $paginator */
function length_aware_contract_fragment(LengthAwarePaginatorContract $paginator): void
{
    $_get = $paginator->fragment();

    $_set = $paginator->fragment('foo');
    assertType('string|null', $_get);

    $_chained = $paginator->fragment('foo')->items();
    assertType('LengthAwarePaginatorContract<int, string>', $_set);
    assertType('array<int, string>', $_chained);
}

/** @param CursorPaginatorContract<int, string> $paginator */
function cursor_contract_fragment(CursorPaginatorContract $paginator): void
{
    $_get = $paginator->fragment();

    $_set = $paginator->fragment('foo');
    assertType('string|null', $_get);
    assertType('CursorPaginatorContract<int, string>', $_set);
}

/**
 * A userland subclass keeps its own class through the chain. `getIterator()` is overridden only
 * because inheriting it unchanged reports an unrelated ImmutableDependency on every paginator subclass.
 *
 * @extends LengthAwarePaginator<int, string>
 */
class FragmentSubclassPaginator extends LengthAwarePaginator
{
    #[\Override]
    public function getIterator(): Traversable
    {
        return parent::getIterator();
    }
}

function subclass_fragment(FragmentSubclassPaginator $paginator): void
{
    $_set = $paginator->fragment('foo');

    $_get = $paginator->fragment();
    assertType('FragmentSubclassPaginator', $_set);
    assertType('string|null', $_get);
}

/**
 * A possibly-empty unpack may call the getter (`$args = []`) or the setter, so both branches are kept.
 *
 * @param LengthAwarePaginator<int, string> $p
 * @param array{0?: string} $shape
 * @param list<string> $list
 */
function fragment_possibly_empty_unpack(LengthAwarePaginator $p, array $shape, array $list): void
{
    $_shape = $p->fragment(...$shape);

    $_list = $p->fragment(...$list);
    assertType('LengthAwarePaginator<int, string>|null|string', $_shape);
    assertType('LengthAwarePaginator<int, string>|null|string', $_list);
}
?>
