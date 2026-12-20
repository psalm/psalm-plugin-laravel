<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models;

use Illuminate\Database\Eloquent\Model;

class DeclaredPropertyModel extends Model
{
    protected $table = 'tags';

    /** @var string */
    public $label = '';
}
