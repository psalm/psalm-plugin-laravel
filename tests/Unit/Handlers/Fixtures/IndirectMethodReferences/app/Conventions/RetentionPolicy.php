<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

/** Not in a `Policies` namespace, so the Gate has nothing to do with it. */
final class RetentionPolicy
{
    public function unusedRetention(): void {}
}
