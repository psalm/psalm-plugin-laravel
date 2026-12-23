<?php declare(strict_types=1);

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/** @param LengthAwarePaginator<int, string> $paginator */
function length_aware_through_inline(LengthAwarePaginator $paginator): LengthAwarePaginator
{
    // Inline return: value template remapped via @return static<...>.
    return $paginator->through(fn (string $value): int => (int) $value);
}

/** @param LengthAwarePaginator<int, string> $paginator */
function length_aware_through_remaps_value(LengthAwarePaginator $paginator): void
{
    $_mapped = $paginator->through(fn (string $value): array => [$value, (int) $value]);
                                                                                           \Psalm\Testing\assertType('LengthAwarePaginator<int, list{string, int}>', $_mapped);
}

/** @param Paginator<int, string> $paginator */
function paginator_through_remaps_value(Paginator $paginator): void
{
    $_mapped = $paginator->through(fn (string $value): int => (int) $value);
                                                                  \Psalm\Testing\assertType('Paginator<int, int>', $_mapped);
}

/** @param CursorPaginator<int, string> $paginator */
function cursor_through_remaps_value(CursorPaginator $paginator): void
{
    $_mapped = $paginator->through(fn (string $value): int => (int) $value);
                                                                        \Psalm\Testing\assertType('CursorPaginator<int, int>', $_mapped);
}

/** @param LengthAwarePaginator<int, string> $paginator */
function length_aware_through_this_out(LengthAwarePaginator $paginator): void
{
    // Assigned-variable case: @psalm-this-out mutates the receiver in place.
    $paginator->through(fn (string $value): int => (int) $value);
    $_collection = $paginator->getCollection();
                                                                                          \Psalm\Testing\assertType('Illuminate\\Support\\Collection<int, int>', $_collection);
}

