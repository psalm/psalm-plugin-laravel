<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Model;

class ValueOverrideModel extends Model
{
    protected $table = 'tags';

    #[\Override]
    public function getAttributeValue($key)
    {
        return parent::getAttributeValue($key);
    }
}
