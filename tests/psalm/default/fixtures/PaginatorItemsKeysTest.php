<?php declare(strict_types=1);

use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/** @param LengthAwarePaginator<string, int> $paginator */
function length_aware_items(LengthAwarePaginator $paginator): void
{
    $_items = $paginator->items();
                                                                \Psalm\Testing\assertType('array<string, int>', $_items);
}

/** @param Paginator<string, int> $paginator */
function simple_items(Paginator $paginator): void
{
    $_items = $paginator->items();
                                                                \Psalm\Testing\assertType('array<string, int>', $_items);
}

/** @param CursorPaginator<string, int> $paginator */
function cursor_items(CursorPaginator $paginator): void
{
    $_items = $paginator->items();
                                                                    \Psalm\Testing\assertType('array<int|string, int>', $_items);
}

/** @param PaginatorContract<string, int> $paginator */
function contract_items(PaginatorContract $paginator): void
{
    $_items = $paginator->items();
                                                                \Psalm\Testing\assertType('array<string, int>', $_items);
}

/** @param CursorPaginatorContract<string, int> $paginator */
function cursor_contract_items(CursorPaginatorContract $paginator): void
{
    $_items = $paginator->items();
                                                                    \Psalm\Testing\assertType('array<int|string, int>', $_items);
}
function cursor_items_constructed_from_named_keys(): void
{
    // setItems() ends with values(), so the runtime list is reindexed whatever the input keys were.
    $paginator = new CursorPaginator(['named' => 42], 10);
    $_items = $paginator->items();
                                                                   

    $_first = $_items[0]; \Psalm\Testing\assertType('array<\'named\'|int, 42>', $_items);
                                                \Psalm\Testing\assertType('42', $_first);
}

