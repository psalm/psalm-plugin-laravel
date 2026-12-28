<?php

declare(strict_types=1);

// Minimal stand-ins of first-party packages: scanned through <extraFiles>, never checked.

namespace Laravel\Fortify\Contracts {
    interface CreatesNewUsers {}
    interface ResetsUserPasswords {}
    interface UpdatesUserPasswords {}
    interface UpdatesUserProfileInformation {}
}

namespace Laravel\Jetstream\Contracts {
    interface DeletesUsers {}
}

namespace Laravel\Scout {
    trait Searchable {}
}

namespace Laravel\Mcp\Server {
    abstract class Primitive {}
    abstract class Tool extends Primitive {}
    abstract class Resource extends Primitive {}
    abstract class Prompt extends Primitive {}
}

namespace Laravel\Ai\Contracts {
    interface Tool {}
}
