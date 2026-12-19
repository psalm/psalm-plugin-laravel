<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Model;

class CustomDirtyModel extends Model
{
    protected $table = 'tags';

    /** @return array<string, mixed> */
    #[\Override]
    public function getDirty()
    {
        return ['virtual' => true];
    }
}
