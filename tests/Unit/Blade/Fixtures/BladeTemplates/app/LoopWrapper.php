<?php

declare(strict_types=1);

namespace Fx;

use Illuminate\View\Factory;

final class LoopWrapper
{
    // The real getLastLoop() returns `(object) $last`, which IS a \stdClass instance, not just something
    // shaped like one. A userland caller relying on that class identity (e.g. a ?\stdClass-typed
    // wrapper) must stay clean.
    // The `null` branch keeps the inferred type nullable: on a final class Psalm reports a `?\stdClass`
    // declaration over a never-null return as LessSpecificReturnType.
    public function loopAsStdClass(Factory $factory, bool $enabled = true): ?\stdClass
    {
        return $enabled ? $factory->getLastLoop() : null;
    }
}
