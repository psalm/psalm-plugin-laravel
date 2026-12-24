<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Model;

class TransformOverrideModel extends Model
{
    protected $table = 'tags';

    #[\Override]
    protected function transformModelValue($key, $value)
    {
        return parent::transformModelValue($key, $value);
    }
}
