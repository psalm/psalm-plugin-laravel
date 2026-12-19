<?php

declare(strict_types=1);

namespace App\Models;

/** A model that overrides its instance magic forwarding, which a `resolveRelationUsing()` relation goes through. */
final class MagicCallModel extends ResolverHostModel
{
    /** @inheritDoc */
    #[\Override]
    public function __call($method, $parameters)
    {
        return parent::__call($method, $parameters);
    }
}
