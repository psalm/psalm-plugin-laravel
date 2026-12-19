<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasSelfOrigin;
use Illuminate\Database\Eloquent\Model;

/** Uses a trait accessor returning `self`. */
class ScopedAccessorBase extends Model
{
    use HasSelfOrigin;

    protected $table = 'scoped_accessor_models';
}
