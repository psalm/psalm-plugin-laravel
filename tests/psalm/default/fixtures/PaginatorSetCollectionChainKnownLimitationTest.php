<?php declare(strict_types=1);

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

/** A chained call must expose the same rebound templates as a separate call. */
function chained_set_collection_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $_chained = $paginator->setCollection(new Collection(['new' => 'a']))->items();
    assertType('array<\'new\'|int, \'a\'>', $_chained); ;
}

function assigned_set_collection_rebinds_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $paginator->setCollection(new Collection(['new' => 'a']));
    $_assigned = $paginator->items();
    assertType('array<\'new\'|int, \'a\'>', $_assigned); ;
}
