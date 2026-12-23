<?php declare(strict_types=1);

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;
use function Psalm\Testing\assertType;

function redis_pipeline_callback_results_are_lists(Connection $connection): void
{
    $_facadePipeline = Redis::pipeline(static fn(mixed $pipe): mixed => $pipe);
    if (is_array($_facadePipeline)) {
        assertType('list<mixed>', $_facadePipeline);
    }

    $_facadeTransaction = Redis::transaction(static fn(mixed $transaction): mixed => $transaction);
    if (is_array($_facadeTransaction)) {
        assertType('list<mixed>', $_facadeTransaction);
    }

    $_connectionPipeline = $connection->pipeline(static fn(mixed $pipe): mixed => $pipe);
    if (is_array($_connectionPipeline)) {
        assertType('list<mixed>', $_connectionPipeline);
    }

    $_connectionTransaction = $connection->transaction(
        static fn(mixed $transaction): mixed => $transaction,
    );
    if (is_array($_connectionTransaction)) {
        assertType('list<mixed>', $_connectionTransaction);
    }

    $_facadePipelineContext = Redis::pipeline();

    $_connectionTransactionContext = $connection->transaction();
    assertType('false|object', $_facadePipelineContext);
    assertType('false|object', $_connectionTransactionContext);
}
?>
