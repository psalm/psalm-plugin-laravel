--FILE--
<?php declare(strict_types=1);

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

/**
 * Assigned calls rebind through `@psalm-this-out`. Chained calls can keep the
 * receiver's old templates on analyzers that do not apply `@psalm-this-out` to the chain.
 */
function chained_set_collection_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $_chained = $paginator->setCollection(new Collection(['new' => 'a']))->items();
    /** @psalm-trace $_chained */;
}

function assigned_set_collection_rebinds_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $paginator->setCollection(new Collection(['new' => 'a']));
    $_assigned = $paginator->items();
    /** @psalm-check-type-exact $_assigned = array<'new'|int, 'a'> */
}
--EXPECTF--
Trace on line %d: $_chained: array<%r(?:(?:`_\d+:)*'old'\|int, (?:`_\d+:)*1|(?:`_\d+:)*'new'\|int, (?:`_\d+:)*'a')%r>
