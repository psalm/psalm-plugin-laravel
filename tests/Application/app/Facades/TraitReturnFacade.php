<?php

declare(strict_types=1);

namespace App\Facades;

use App\Services\TraitReturnService;
use Illuminate\Support\Facades\Facade;

/**
 * Test fixture: no `@method` seal, so every call forwards to {@see TraitReturnService} through the plugin.
 */
class TraitReturnFacade extends Facade
{
    #[\Override]
    protected static function getFacadeAccessor(): string
    {
        return TraitReturnService::class;
    }
}
