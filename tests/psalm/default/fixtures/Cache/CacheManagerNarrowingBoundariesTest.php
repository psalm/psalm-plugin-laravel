<?php declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

/**
 * The narrowing targets CacheManager and the Cache facade only. It must not leak
 * onto the Repository contract, the Factory contract, or untargeted facade methods.
 */
function contract_repository_has_no_flexible(Repository $repository): void
{
    $repository->flexible('things', [300, 3600], static fn (): int => 1); // error: UndefinedInterfaceMethod "Method Illuminate\Contracts\Cache\Repository::flexible does not exist"
}

function factory_store_stays_contract(Factory $factory): void
{
    $_store = $factory->store();
                                                                                    \Psalm\Testing\assertType('\\Illuminate\\Contracts\\Cache\\Repository', $_store);
}

function exact_int(int $value): int
{
    return $value;
}

function exact_string(string $value): string
{
    return $value;
}

function cache_facade_stub_methods_override_pseudo_returns(): void
{
    $_remember = Cache::remember('k', 60, static fn (): int => exact_int(1));
                                                   

    $_rememberForever = Cache::rememberForever('k', static fn (): string => exact_string('x')); \Psalm\Testing\assertType('int', $_remember);
                                                              \Psalm\Testing\assertType('string', $_rememberForever);
}

function unstubbed_cache_facade_method_keeps_pseudo_return(): void
{
    $_get = Cache::get('k');
                                                 \Psalm\Testing\assertType('mixed', $_get);
}
?>
