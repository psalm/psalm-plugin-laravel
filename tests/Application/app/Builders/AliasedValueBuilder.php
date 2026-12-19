<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\AliasedValueModel;
use Illuminate\Database\Concerns\BuildsQueries;
use Illuminate\Database\Eloquent\Builder;

/**
 * `value()` is `first()` under another name: Psalm records `BuildsQueries::first` as its declaration.
 *
 * @extends Builder<AliasedValueModel>
 */
final class AliasedValueBuilder extends Builder
{
    use BuildsQueries {
        first as value;
    }
}
