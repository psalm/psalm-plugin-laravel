<?php

declare(strict_types=1);

namespace App\Services\Concerns;

/**
 * Test fixture: a trait whose methods return the using object in each spelling PHP and Psalm accept.
 */
trait ReturnsOwner
{
    public function nativeSelf(): self
    {
        return $this;
    }

    /** @return self */
    public function docblockSelf()
    {
        return $this;
    }

    public function nativeStatic(): static
    {
        return $this;
    }

    /** @return $this */
    public function docblockThis()
    {
        return $this;
    }

    /** @return list<self> */
    public function nestedSelf(): array
    {
        return [$this];
    }
}
