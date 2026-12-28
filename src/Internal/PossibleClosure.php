<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Internal;

use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TCallable;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TObject;
use Psalm\Type\Atomic\TTemplateIndexedAccess;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Atomic\TTemplateValueOf;
use Psalm\Type\Union;

/**
 * Whether a value may be a `Closure`, which Laravel's `value()` / `data_get()` defaults invoke instead of returning.
 *
 * `Closure` is final and implements no interface, so among named objects only `Closure` itself (a `TClosure` included)
 * can be one; a wider type (`callable`, `object` and its `callable-object` narrowing, a template) may hide one.
 *
 * @internal
 * @psalm-immutable
 */
final class PossibleClosure
{
    /** @psalm-pure */
    public static function atomic(Atomic $atomic): bool
    {
        return $atomic instanceof TCallable
            || $atomic instanceof TObject
            || $atomic instanceof TTemplateParam
            || $atomic instanceof TTemplateIndexedAccess
            || $atomic instanceof TTemplateValueOf
            || ($atomic instanceof TNamedObject && \strtolower($atomic->value) === 'closure');
    }

    /** @psalm-pure */
    public static function union(Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (self::atomic($atomic)) {
                return true;
            }
        }

        return false;
    }
}
