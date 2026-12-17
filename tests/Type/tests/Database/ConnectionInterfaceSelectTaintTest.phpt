--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;

/** @psalm-taint-source input */
function user_input(): string
{
    return '';
}

/**
 * The contract carries the `sql` sink like the concrete Connection, so a query built from
 * request input and run through a ConnectionInterface-typed dependency is reported.
 */
function contract_select(ConnectionInterface $connection): void
{
    $connection->select('SELECT * FROM users WHERE name = ' . user_input());
}

function contract_select_one(ConnectionInterface $connection): void
{
    $connection->selectOne('SELECT * FROM users WHERE name = ' . user_input());
}

function contract_cursor(ConnectionInterface $connection): void
{
    foreach ($connection->cursor('SELECT * FROM users WHERE name = ' . user_input()) as $_row) {
    }
}

function contract_bound_query(ConnectionInterface $connection): void
{
    $connection->select('SELECT * FROM users WHERE name = ?', [user_input()]);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
