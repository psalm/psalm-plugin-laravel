<?php declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use function Psalm\Testing\assertType;

// The facade's generated `@method static array[] getQueryLog()` drops the entry shape
// that Connection::getQueryLog() documents.

function first_logged_query(): ?string
{
    $log = DB::getQueryLog();
    assertType('list<array{bindings: array<array-key, mixed>, query: string, readWriteType?: null|string, time: float|null}>', $log);

    return $log[0]['query'] ?? null;
}
?>
