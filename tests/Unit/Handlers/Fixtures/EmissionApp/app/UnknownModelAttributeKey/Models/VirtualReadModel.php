<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use AttributeKeyFixture\Models\Concerns\OverridesOriginalRead;
use Illuminate\Database\Eloquent\Model;

class VirtualReadModel extends Model
{
    use OverridesOriginalRead;

    protected $table = 'tags';
}
