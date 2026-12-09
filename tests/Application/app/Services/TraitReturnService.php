<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Concerns\ReturnsOwner;

/**
 * Test fixture for {@see \App\Facades\TraitReturnFacade}: a root whose fluent methods come from a trait,
 * plus a class-level `@method` tag the facade forwards.
 *
 * @method static pseudoStatic()
 */
class TraitReturnService
{
    use ReturnsOwner;

    public function log(): string
    {
        return 'logged';
    }
}
