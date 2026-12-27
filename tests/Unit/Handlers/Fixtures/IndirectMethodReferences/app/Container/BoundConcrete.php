<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Container;

final class BoundConcrete implements BoundContract
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}
