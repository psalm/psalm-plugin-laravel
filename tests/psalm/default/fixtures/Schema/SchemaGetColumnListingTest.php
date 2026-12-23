<?php declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use function Psalm\Testing\assertType;

// The facade's generated `@method static array getColumnListing(...)` is wider than
// Schema\Builder::getColumnListing(), which returns list<string>.

/** @return list<string> */
function columns(): array
{
    $columns = Schema::getColumnListing('users');
    assertType('list<string>', $columns);

    return $columns;
}
?>
