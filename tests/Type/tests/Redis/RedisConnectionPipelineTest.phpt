--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipFrom('13.47.0');
--FILE--
<?php declare(strict_types=1);

use Illuminate\Redis\Connections\Connection;

/** Laravel 13.47+ is covered by RedisConnectionPipelineKnownLimitation.phpt. */
function redis_connection_pipeline_callback_results_are_lists(Connection $connection): void
{
    $_connectionPipeline = $connection->pipeline(static fn(mixed $pipe): mixed => $pipe);
    if (is_array($_connectionPipeline)) {
        /** @psalm-check-type-exact $_connectionPipeline = list<mixed> */
    }

    $_connectionTransaction = $connection->transaction(
        static fn(mixed $transaction): mixed => $transaction,
    );
    if (is_array($_connectionTransaction)) {
        /** @psalm-check-type-exact $_connectionTransaction = list<mixed> */
    }

    $_connectionTransactionContext = $connection->transaction();
    /** @psalm-check-type-exact $_connectionTransactionContext = false|object */
}
?>
--EXPECTF--
