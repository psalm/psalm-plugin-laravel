<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Resolves its connection at runtime (a tenancy pattern) and cannot answer on a constructorless instance.
 *
 * @internal fixture used by ConnectionScopeTest
 */
final class ThrowingConnectionModel extends Model
{
    /** @return string|null */
    public function getConnectionName()
    {
        throw new \RuntimeException('no current tenant');
    }
}
