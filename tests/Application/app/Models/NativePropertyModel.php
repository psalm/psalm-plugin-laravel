<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Attributes named like model properties: `$result->exists` and `$result->tag` read the PUBLIC properties,
 * while a protected one (`secret`) goes through `__get()` to the attribute.
 *
 * @property string $exists
 * @property string $tag
 * @property string $secret
 */
final class NativePropertyModel extends Model
{
    protected $table = 'native_property_models';

    public string $tag = '';

    protected string $secret = '';
}
