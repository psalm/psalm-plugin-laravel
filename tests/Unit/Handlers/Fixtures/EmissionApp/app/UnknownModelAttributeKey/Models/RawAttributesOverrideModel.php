<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Model;

class RawAttributesOverrideModel extends Model
{
    protected $table = 'tags';

    #[\Override]
    public function setRawAttributes(array $attributes, $sync = false)
    {
        return parent::setRawAttributes($attributes, $sync);
    }
}
