--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionInterface;

/**
 * Code typed against the ConnectionInterface contract (injected `ConnectionInterface`,
 * `Builder::getConnection()`) read every row as mixed, because the contract declares a bare
 * `array` / `mixed` / `\Generator`. Rows are stdClass under PDO's default fetch mode, like on
 * the DB facade and the concrete Connection.
 */
function connection_interface_select_rows(ConnectionInterface $connection): void
{
    foreach ($connection->select('SHOW STATUS LIKE "Threads_connected"') as $row) {
        /** @psalm-check-type-exact $row = stdClass */
        $_value = $row->Value;
    }

    $_rows = $connection->select('select 1');
    /** @psalm-check-type-exact $_rows = list<stdClass> */

    $_one = $connection->selectOne('select 1');
    /** @psalm-check-type-exact $_one = stdClass|null */

    $_cursor = $connection->cursor('select 1');
    /** @psalm-check-type-exact $_cursor = Generator<int, stdClass> */
}

function connection_select_one_rows(Connection $connection): void
{
    $_one = $connection->selectOne('select 1');
    /** @psalm-check-type-exact $_one = stdClass|null */
}
?>
--EXPECTF--
