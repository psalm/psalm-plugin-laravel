--FILE--
<?php declare(strict_types=1);

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;

/**
 * Commands neither the stub nor \Redis declares (Redis module commands, Predis-only commands)
 * still reach the client through Connection::__call.
 */
function redis_unlisted_commands_are_not_sealed(Connection $connection): void
{
    $_json = $connection->jsonGet('document');
    /** @psalm-check-type-exact $_json = mixed */

    $_facadeJson = Redis::connection()->jsonGet('document');
    /** @psalm-check-type-exact $_facadeJson = mixed */
}
?>
--EXPECTF--
