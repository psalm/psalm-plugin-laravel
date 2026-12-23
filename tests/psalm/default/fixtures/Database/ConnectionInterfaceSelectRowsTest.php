<?php declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;
use function Psalm\Testing\assertType;

/**
 * Code typed against the ConnectionInterface contract (injected `ConnectionInterface`,
 * `Builder::getConnection()`) read every row as mixed, because the contract declares a bare
 * `array` / `mixed` / `\Generator`. Rows are stdClass under PDO's default fetch mode, like on
 * the DB facade and the concrete Connection.
 */
function connection_interface_select_rows(ConnectionInterface $connection): void
{
    foreach ($connection->select('SHOW STATUS LIKE "Threads_connected"') as $row) {
        $_value = $row->Value;
        assertType('stdClass', $row);
    }

    $_rows = $connection->select('select 1');

    $_one = $connection->selectOne('select 1');
    assertType('list<stdClass>', $_rows);

    $_cursor = $connection->cursor('select 1');
    assertType('stdClass|null', $_one);
    assertType('Generator<int, stdClass>', $_cursor);
}

function connection_select_one_rows(Connection $connection): void
{
    $_one = $connection->selectOne('select 1');
    assertType('stdClass|null', $_one);
}
?>
