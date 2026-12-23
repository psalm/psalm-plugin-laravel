<?php declare(strict_types=1);

use Illuminate\Database\Connection;
use function Psalm\Testing\assertType;

function connection_query_log(Connection $connection): void
{
    $_log = $connection->getQueryLog();
    assertType('list<array{bindings: array<array-key, mixed>, query: string, readWriteType?: null|string, time: float|null}>', $_log);
}
?>
