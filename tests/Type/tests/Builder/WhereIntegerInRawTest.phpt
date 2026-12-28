--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @param Collection<int, int> $ids */
function test_collection_of_ids(Builder $query, Collection $ids): Builder
{
    return $query
        ->whereIntegerInRaw('id', $ids)
        ->orWhereIntegerInRaw('id', $ids)
        ->whereIntegerNotInRaw('id', $ids)
        ->orWhereIntegerNotInRaw('id', $ids)
        ->whereIntegerInRaw(DB::raw('lower(id)'), [1, 2]);
}
?>
--EXPECTF--
