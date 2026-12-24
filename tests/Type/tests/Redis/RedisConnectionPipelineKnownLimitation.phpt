--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('13.47.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Redis\Connections\Connection;

/**
 * Laravel 13.47+ tags pipeline() and transaction() as `@method mixed` (laravel/framework#62875), and the tag
 * outranks the methods the stub declares. Psalm 6 cannot replace it with a conditional `@psalm-method`: the call
 * always takes the null branch, or falls through to `@mixin \Redis`.
 */
function redis_connection_pipeline_is_mixed(Connection $connection): void
{
    $_pipeline = $connection->pipeline(static fn(mixed $pipe): mixed => $pipe);
    /** @psalm-check-type-exact $_pipeline = mixed */

    $_transaction = $connection->transaction();
    /** @psalm-check-type-exact $_transaction = mixed */
}
?>
--EXPECTF--
