<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\KnowsItsUser;

/**
 * Test fixture: imports {@see KnowsItsUser}, so that trait's `self` is this class, not the root below.
 * Its `@method` tags are inherited by the root and keep this class as their `self` context.
 *
 * @method $this pseudoFluent()
 * @method bool pseudoAccepts(self $candidate)
 */
class LexicalBase extends LexicalGrandparent
{
    use KnowsItsUser;

    /** @param list<mixed> $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return null;
    }

    /** @param-closure-this static $callback */
    public function extend(string $name, \Closure $callback): void {}
}
