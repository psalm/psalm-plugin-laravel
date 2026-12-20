<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicScope;
use Illuminate\Database\Eloquent\Model;

final class PrivatizedScopeModel extends Model
{
    use HasPublicScope {
        published as private;
        published as protected visible;
    }
}
