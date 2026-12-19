<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Table with an alias: `aliased_models as src.label` selects the key `src.label`, which Laravel does not read as `label`.
 *
 * @property string $label
 */
final class AliasedTableModel extends Model
{
    protected $table = 'aliased_models as src';
}
