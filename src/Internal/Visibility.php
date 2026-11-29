<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Internal;

use Psalm\Type\Atomic\TPropertiesOf;

/**
 * The values of `MethodStorage::$visibility` and `PropertyStorage::$visibility`.
 *
 * Psalm declares them on the internal `ClassLikeAnalyzer`; `TPropertiesOf` repeats them as public API
 * because it compares them against property storages, so they are taken from there.
 *
 * @psalm-immutable
 */
final class Visibility
{
    public const PUBLIC = TPropertiesOf::VISIBILITY_PUBLIC;

    public const PROTECTED = TPropertiesOf::VISIBILITY_PROTECTED;

    public const PRIVATE = TPropertiesOf::VISIBILITY_PRIVATE;
}
