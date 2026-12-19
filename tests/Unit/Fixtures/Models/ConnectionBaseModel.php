<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An app base model that moves its subclasses to their own connection (larastan/larastan#2550).
 *
 * @internal fixture used by ModelMetadataRegistryTest
 */
abstract class ConnectionBaseModel extends Model
{
    protected $connection = 'subcontract_agreements';
}
