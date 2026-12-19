<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registered with the plain builder; {@see \App\Builders\SeparateOverridingBuilder} is only constructed by hand.
 *
 * @property string $id
 */
final class SeparateBuilderModel extends Model
{
    protected $table = 'separate_builder_models';
}
