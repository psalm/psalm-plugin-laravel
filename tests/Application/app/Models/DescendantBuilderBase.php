<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Plain model whose subclass has a builder overriding `value()`: a `Builder<DescendantBuilderBase>` may be that one.
 *
 * @property string $label
 */
class DescendantBuilderBase extends Model
{
    protected $table = 'descendant_builder_models';
}
