<?php

declare(strict_types=1);

namespace ColumnListFixture\Models;

use Illuminate\Database\Eloquent\Model;

class SettingPost extends Model
{
    protected $table = 'posts';

    /**
     * A userland static `get()`: the argument is a list of setting keys, not of columns.
     *
     * @param list<string> $keys
     */
    public static function get(array $keys): int
    {
        return \count($keys);
    }
}
