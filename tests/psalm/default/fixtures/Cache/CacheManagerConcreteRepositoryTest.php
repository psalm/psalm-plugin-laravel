<?php declare(strict_types=1);

namespace App;

use Illuminate\Cache\CacheManager;
use Illuminate\Support\Facades\Cache;

/**
 * store()/driver()/memo() declare the Repository interface but always return the
 * concrete \Illuminate\Cache\Repository, so its concrete-only surface (flexible(),
 * tags(), Macroable helpers) must resolve on every access path. See issue #1230.
 */
class CustomCacheManager extends CacheManager
{
}

function issue_repro(): array
{
    return Cache::driver('file')->flexible('things', [300, 3600], static function (): array {
        return ['a', 'b'];
    });
}

function facade(): void
{
    $_store = Cache::store();
                                                                         

    $_driver = Cache::driver(); \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_store);
                                                                          

    $_memo = Cache::memo(); \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_driver);
                                                                         \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_memo);
}

function alias(): void
{
    $_driver = \Cache::driver();
                                                                           \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_driver);
}

function injected(CacheManager $manager): void
{
    $_store = $manager->store();
                                                                         

    $_flexible = $manager->driver()->flexible('things', [300, 3600], static fn (): int => 1); \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_store);
                                                  \Psalm\Testing\assertType('1', $_flexible);
}

function subclass(CustomCacheManager $manager): void
{
    $_driver = $manager->driver();
                                                                           \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_driver);
}

function helper(): void
{
    $_driver = cache()->driver();
                                                                           \Psalm\Testing\assertType('\\Illuminate\\Cache\\Repository', $_driver);
}
?>
