<?php declare(strict_types=1);

use Illuminate\Support\Facades\Schema;

// The facade's generated `@method static array getColumnListing(...)` is wider than
// Schema\Builder::getColumnListing(), which returns list<string>.

/** @return list<string> */
function columns(): array
{
                                                          
    $columns = Schema::getColumnListing('users'); \Psalm\Testing\assertType('list<string>', $columns);

    return $columns;
}
?>
