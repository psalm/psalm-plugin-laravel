<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Container;

final class FacadeBoundConcrete implements FacadeBoundContract
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}
