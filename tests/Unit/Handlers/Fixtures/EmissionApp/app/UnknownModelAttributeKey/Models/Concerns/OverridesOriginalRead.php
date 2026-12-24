<?php

declare(strict_types=1);

namespace AttributeKeyFixture\Models\Concerns;

/** Mirrors a package trait that rewrites the original snapshot read. */
trait OverridesOriginalRead
{
    /** @param string|null $key */
    #[\Override]
    protected function getOriginalWithoutRewindingModel($key = null, $default = null)
    {
        return $key === 'virtual' ? 'virtual' : parent::getOriginalWithoutRewindingModel($key, $default);
    }
}
