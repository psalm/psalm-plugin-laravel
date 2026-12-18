<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TClosure;
use Psalm\Type\Union;

/**
 * Narrows `Arr::get($array, $key, $default = null)` and `Arr::pull(&$array, $key, $default = null)`
 * when `$array` is a single known, sealed array shape and `$key` is a string literal, through
 * {@see ArrKeyLookup}. `Arr::pull()` is `get()` followed by `forget()`, so it shares the lookup.
 *
 * `Arr::get()` and `Arr::pull()` are not stubbed (no `Arr.phpstub` under `stubs/` declares them),
 * so without this handler Psalm falls back to reflection's plain `@return mixed`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1387
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2345
 * @internal
 */
final class ArrGetHandler implements MethodReturnTypeProviderInterface
{
    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Arr::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $methodName = $event->getMethodNameLowercase();
        if ($methodName !== 'get' && $methodName !== 'pull') {
            return null;
        }

        $args = $event->getCallArgs();
        $bound = ArrKeyLookup::bindArgs($args);
        if ($bound === null) {
            return null;
        }

        $source = $event->getSource();
        $nodeTypeProvider = $source->getNodeTypeProvider();

        $lookup = ArrKeyLookup::resolve(
            $nodeTypeProvider->getType($bound[0]->value),
            $nodeTypeProvider->getType($bound[1]->value),
        );
        if (!$lookup instanceof ArrKeyLookup) {
            return null;
        }

        $defaultType = null;
        $defaultArg = ArgUtil::boundTo($args, 'default', 2);
        if ($defaultArg instanceof \PhpParser\Node\Arg) {
            $defaultType = $nodeTypeProvider->getType($defaultArg->value);
            if (!$defaultType instanceof Union) {
                return null;
            }

            foreach ($defaultType->getAtomicTypes() as $defaultAtomic) {
                if ($defaultAtomic instanceof TClosure || $defaultAtomic instanceof TCallable) {
                    // Laravel's value() helper invokes a Closure default (and a plain
                    // `callable` type may resolve to one at runtime) — its return type
                    // isn't reliably known here, so defer to the stub's default.
                    return null;
                }
            }
        }

        $default = $defaultType ?? Type::getNull();

        if ($lookup->isDefinitelyAbsent()) {
            return $default;
        }

        if ($lookup->maybeAbsent) {
            return Type::combineUnionTypes($lookup->value, $default, $source->getCodebase());
        }

        return $lookup->value;
    }
}
