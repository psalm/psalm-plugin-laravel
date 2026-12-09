<?php

declare(strict_types=1);

namespace App\Services\Concerns;

/**
 * Test fixture: `self` and `parent` here mean the class that imports the trait, wherever it sits
 * in the root's ancestry; `static` means the object the call lands on.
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

    /** @return list<self> */
    public function nestedSelf(): array
    {
        return [$this];
    }

    public function parentOf(): parent
    {
        return new parent();
    }

    public function accepts(self $candidate): bool
    {
        return $candidate === $this;
    }
}
