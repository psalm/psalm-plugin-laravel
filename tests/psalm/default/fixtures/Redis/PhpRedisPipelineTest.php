<?php
// psalm-tester: requires ext-redis
declare(strict_types=1);

use Illuminate\Redis\Connections\PhpRedisConnection;
use function Psalm\Testing\assertType;

function php_redis_pipeline_callback_results_are_lists(PhpRedisConnection $connection): void
{
    $_pipeline = $connection->pipeline(static function ($pipeline): void {
        $pipeline->get('key');
    });
    if (is_array($_pipeline)) {
        assertType('list<mixed>', $_pipeline);
    }

    $_transaction = $connection->transaction(static function ($transaction): void {
        $transaction->set('key', 'value');
    });
    if (is_array($_transaction)) {
        assertType('list<mixed>', $_transaction);
    }

    $_pipelineContext = $connection->pipeline();
    assertType('Redis|false', $_pipelineContext);
}
?>
