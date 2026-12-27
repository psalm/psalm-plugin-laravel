<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture;

use Illuminate\Support\Facades\Gate;
use IndirectMethodReferencesFixture\Conventions\RetentionPolicy;
use IndirectMethodReferencesFixture\Models\Blog\Comment;
use IndirectMethodReferencesFixture\Models\Post;
use IndirectMethodReferencesFixture\Models\Team;
use IndirectMethodReferencesFixture\Policies\ServerPolicy;

Gate::policy(Team::class, ServerPolicy::class);

/** Only the models are named: Laravel guesses their policies. */
function modelsWithPolicies(): array
{
    return [Post::class, Comment::class, RetentionPolicy::class];
}
