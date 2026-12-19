<?php

declare(strict_types=1);

namespace RelationDefaultsFixture\Models;

/** `parentResolver` is registered on the parent, and Laravel's lookup walks up to it. */
final class ResolverChildModel extends ResolverParentModel
{
    protected $with = ['parentResolver'];
}
