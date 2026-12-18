<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Support;

use Illuminate\Support\Arr;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\LaravelPlugin\Internal\PossibleClosure;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Narrows `Arr::get($array, $key, $default = null)` and `Arr::pull(&$array, $key, $default = null)`
 * when `$array` is a single known, sealed array shape and `$key` is a string literal, through
 * {@see ArrKeyLookup}. `Arr::pull()` is `get()` followed by `forget()`, so it shares the lookup.
 *
 * `Arr::get()` and `Arr::pull()` are not stubbed (no `Arr.phpstub` under `stubs/` declares them),
 * so without this handler Psalm falls back to reflection's plain `@return mixed`.
 *
 * Only a call on `Arr` itself is narrowed: Psalm also asks this provider for a subclass that inherits the
 * method (passing the subclass as the called class), and `pull()` resolves through `static::get()`, which
 * that subclass may override.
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

        $calledClass = $event->getCalledFqClasslikeName();
        if ($calledClass !== null && \strcasecmp($calledClass, Arr::class) !== 0) {
            return null;
        }

        $args = $event->getCallArgs();
        $bound = ArrKeyLookup::bindArgs($args, $methodName === 'pull');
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

        // A key that is always present is returned before Laravel ever looks at the default.
        if (!$lookup->maybeAbsent) {
            return $lookup->value;
        }

        $defaultType = null;
        $defaultArg = ArgUtil::boundTo($args, 'default', 2);
        if ($defaultArg instanceof \PhpParser\Node\Arg) {
            $defaultType = $nodeTypeProvider->getType($defaultArg->value);
            // Laravel's value() helper invokes a Closure default, whose result isn't reliably known here.
            if (!$defaultType instanceof Union || PossibleClosure::union($defaultType)) {
                return null;
            }
        }

        $default = $defaultType ?? Type::getNull();

        if ($lookup->isDefinitelyAbsent()) {
            return $default;
        }

        return Type::combineUnionTypes($lookup->value, $default, $source->getCodebase());
    }
}
