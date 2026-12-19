<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @template T of Model
 *
 * @property-read class-string<T> $reference
 */
final class GenericReferenceModel extends Model
{
    protected $table = 'generic_reference_models';
}
