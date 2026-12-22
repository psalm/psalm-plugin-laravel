--FILE--
<?php declare(strict_types=1);

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

/** A chained call must expose the same rebound templates as a separate call. */
function chained_set_collection_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $_chained = $paginator->setCollection(new Collection(['new' => 'a']))->items();
    /** @psalm-check-type-exact $_chained = array<'new'|int, 'a'> */;
}

function assigned_set_collection_rebinds_templates(): void
{
    $paginator = new CursorPaginator(['old' => 1], 10);
    $paginator->setCollection(new Collection(['new' => 'a']));
    $_assigned = $paginator->items();
    /** @psalm-check-type-exact $_assigned = array<'new'|int, 'a'> */;
}
--EXPECTF--
