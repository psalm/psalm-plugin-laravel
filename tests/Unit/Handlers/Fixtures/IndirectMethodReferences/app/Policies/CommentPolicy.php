<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Policies;

/** Shadowed: for `Models\Blog\Comment` Laravel finds `Policies\Blog\CommentPolicy` first. */
final class CommentPolicy {}
