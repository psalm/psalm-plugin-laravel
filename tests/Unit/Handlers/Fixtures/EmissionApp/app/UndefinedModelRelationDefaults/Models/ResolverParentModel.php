<?php

declare(strict_types=1);

namespace RelationDefaultsFixture\Models;

use Illuminate\Database\Eloquent\Model;

/** `$with` is checked against this model alone: `childOnlyResolver` is registered on the child. */
class ResolverParentModel extends Model
{
    protected $with = ['childOnlyResolver'];
}
