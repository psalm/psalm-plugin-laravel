<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BuilderShadowingModel extends Model
{
    public static function orderBy(): string
    {
        return 'model method';
    }

    public function orderByDesc(): int
    {
        return 42;
    }
}
