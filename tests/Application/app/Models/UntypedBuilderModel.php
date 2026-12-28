<?php

declare(strict_types=1);

namespace App\Models;

use App\Builders\UntypedBuilder;
use Illuminate\Database\Eloquent\Model;

final class UntypedBuilderModel extends Model
{
    protected $table = 'untyped_builder_models';

    #[\Override]
    public function newEloquentBuilder($query): UntypedBuilder
    {
        return new UntypedBuilder($query);
    }
}
