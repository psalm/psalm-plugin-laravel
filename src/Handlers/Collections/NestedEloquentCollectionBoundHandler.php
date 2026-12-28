<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Psalm\Issue\InvalidTemplateParam;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;

/**
 * Drops the `InvalidTemplateParam` that Psalm reports for an Eloquent collection of Eloquent collections (#1699).
 *
 * `groupBy()` builds both levels with `new static`, so at runtime `Eloquent\Collection<K, Eloquent\Collection<int, Post>>`
 * is what it returns, although the outer level does not fit Laravel's own `TModel of Model`. Psalm checks the bound on
 * the next call that returns `static` (`sortKeys()`, `each()`) and where the type is written in a docblock.
 *
 * Probed dead ends: a `Support\Collection` outer level is rejected where `Eloquent\Collection` is declared. A bound
 * of `Model|Collection` types the items of a collection without type arguments as that union.
 *
 * Accepted gap: Psalm rejects the groups for a parameter declared as a bare `Eloquent\Collection`
 * (`InvalidArgument`), because it fills the omitted `TModel` with `Model`.
 *
 * @internal
 */
final class NestedEloquentCollectionBoundHandler implements BeforeAddIssueInterface
{
    /** @psalm-capabilities read-props */
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        // A union as the given type does not match, and keeps the issue.
        if (!$issue instanceof InvalidTemplateParam || \preg_match(
            '/^Extended template param \w+ of ([\w\\\\]+)<.+ expects type ([\w\\\\]+), type ([\w\\\\]+)(?:<(?:(?!>(?:&static)?\|).)+>)?(?:&static)? given$/s',
            $issue->message,
            $match,
        ) !== 1) {
            return null;
        }

        $codebase = $event->getCodebase();

        return ClassLineage::isA($codebase, $match[1], Collection::class)
            && ClassLineage::isA($codebase, $match[2], Model::class)
            && ClassLineage::isA($codebase, $match[3], Collection::class)
            ? false
            : null;
    }
}
