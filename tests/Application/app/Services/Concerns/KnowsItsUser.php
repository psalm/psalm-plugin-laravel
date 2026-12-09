<?php

declare(strict_types=1);

namespace App\Services\Concerns;

/**
 * Test fixture: `self` means the class importing the trait; `static` means the object the call lands on.
 */
trait KnowsItsUser
{
    public function makeSelf(): self
    {
        return new self();
    }

    public function fluent(): static
    {
        return $this;
    }

    /** @param-closure-this static $callback */
    public function extend(\Closure $callback): void {}
}
