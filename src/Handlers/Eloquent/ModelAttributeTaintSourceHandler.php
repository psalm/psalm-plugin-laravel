<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterClassLikeVisitInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeVisitEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * A class-level `@psalm-taint-source <kind> $attribute` on an Eloquent model makes every read of that
 * attribute a taint source: `@psalm-taint-source pii $email` reports `$user->email` reaching a log as
 * `TaintedPii`. Psalm reads the tag only on functions, parameters, properties and constants, and an
 * Eloquent attribute is none of those.
 *
 * - Scan: the class docblock is parsed once into the class storage (`custom_metadata`), which Psalm
 *   caches, restores and ships from scan workers with every other docblock fact.
 * - Analysis: after a property read on a model, the nearest class in the receiver's hierarchy that
 *   names the attribute decides, so a child inherits its parent's marks and a sole `none` opts it out.
 *
 * Holds no static state, so it needs no `reset()`.
 *
 * Not sources (pinned by `TaintedPiiModelAttributeKnownLimitation.phpt`): `getAttribute('email')`,
 * `$user['email']`, the whole model (`toArray()`, `toJson()`, `(string) $user`) and values read
 * without the model (`pluck('email')`, query builder rows).
 *
 * Sources are added after the read, not through `AddTaintsInterface`: Psalm does not dispatch that
 * hook for a property read it answers from the scope, so a second `$user->email` in one scope would
 * not be a source.
 * @todo-by https://github.com/vimeo/psalm/issues/17438 switch to AddTaintsInterface once scoped property reads dispatch it
 */
final class ModelAttributeTaintSourceHandler implements AfterClassLikeVisitInterface, AfterExpressionAnalysisInterface
{
    private const METADATA_KEY = 'laravel_attribute_taint_sources';

    private const MODEL = 'illuminate\database\eloquent\model';

    /** A tag line of the docblock, not prose naming it; kinds are spelled as Psalm's custom taint names. */
    private const TAG = '~^\h*(?:/\*\*|\*)?\h*@psalm-taint-source\h+([A-Za-z_][\w-]*)\h+\$(\w+)(?=\s|\*/|$)~m';

    #[\Override]
    public static function afterClassLikeVisit(AfterClassLikeVisitEvent $event): void
    {
        // Only a class with a parent can be a model; nothing else may register custom taints.
        $stmt = $event->getStmt();
        if (!$stmt instanceof Class_ || !$stmt->extends instanceof Name) {
            return;
        }

        $docblock = $stmt->getDocComment()?->getText();
        if ($docblock === null || !\str_contains($docblock, '@psalm-taint-source')) {
            return;
        }

        if (\preg_match_all(self::TAG, $docblock, $matches, \PREG_SET_ORDER) === 0) {
            return;
        }

        $codebase = $event->getCodebase();
        $location = new CodeLocation($event->getStatementsSource(), $stmt);
        $sources = [];
        foreach ($matches as [, $kind, $attribute]) {
            // `none` adds nothing, so it opts out (0) only when no kind marks the attribute too.
            $sources[$attribute] = ($sources[$attribute] ?? 0)
                | ($kind === 'none' ? 0 : $codebase->getOrRegisterTaint($kind, $location) ?? 0);
        }

        $event->getStorage()->custom_metadata[self::METADATA_KEY] = $sources;
    }

    /** @inheritDoc */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if (!$expr instanceof PropertyFetch) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if (!$codebase->tracksTaintFlow($source)) {
            return null;
        }

        $types = $source->getNodeTypeProvider();
        if ($expr->name instanceof Identifier) {
            $attribute = $expr->name->name;
        } else {
            // `$user->{'email'}`, `$user->$key` with a literal `$key`
            $name = $types->getType($expr->name);
            if (!$name instanceof Union || !$name->isSingleStringLiteral()) {
                return null;
            }

            $attribute = $name->getSingleStringLiteral()->value;
        }

        $type = $types->getType($expr);
        $receiver = $types->getType($expr->var);
        if (!$type instanceof Union || !$receiver instanceof Union) {
            return null;
        }

        $classes = [];
        foreach ($receiver->getAtomicTypes() as $atomic) {
            foreach (self::alternativesOf($atomic) as $members) {
                $classes += self::mostSpecific($codebase, $members);
            }
        }

        $sourced = $type;
        foreach ($classes as $class => $_) {
            $taints = self::sourcesOf($codebase, $class, $attribute);
            if ($taints !== 0) {
                // Not `Class::$attribute`: Psalm's own source of a declared property has that id at the same
                // location, and the graph keeps one source per id.
                $sourced = $codebase->addTaintSource(
                    $sourced,
                    'eloquent-attribute ' . $class . '::$' . $attribute,
                    new CodeLocation($source, $expr),
                    $taints,
                );
            }
        }

        if ($sourced !== $type) {
            $types->setType($expr, $sourced);
        }

        return null;
    }

    /**
     * What a receiver atomic can be, one list of intersected classes per alternative: a template param
     * by each atomic of its bound, plus every intersection member (an intersected template param by all
     * classes of its bound, which over-approximates a union bound).
     *
     * @return list<list<string>>
     * @psalm-pure
     */
    private static function alternativesOf(Atomic $atomic): array
    {
        if (!$atomic instanceof TTemplateParam && !$atomic instanceof TNamedObject) {
            return [];
        }

        $intersected = [];
        foreach ($atomic->getIntersectionTypes() as $member) {
            foreach ($member instanceof TTemplateParam ? $member->as->getAtomicTypes() : [$member] as $type) {
                if ($type instanceof TNamedObject) {
                    $intersected[] = $type->value;
                }
            }
        }

        if ($atomic instanceof TNamedObject) {
            return [[$atomic->value, ...$intersected]];
        }

        $alternatives = \array_merge(...\array_map(self::alternativesOf(...), \array_values($atomic->as->getAtomicTypes())));

        return \array_map(static fn(array $members): array => [...$members, ...$intersected], $alternatives);
    }

    /**
     * The members of one intersection without those another member extends: `Parent&Child` is a
     * `Child`, so a `none` on `Child` is not undone by the mark on `Parent`.
     *
     * @param list<string> $members
     * @return array<string, true>
     * @psalm-capabilities read-props
     */
    private static function mostSpecific(Codebase $codebase, array $members): array
    {
        $kept = [];
        foreach ($members as $member) {
            $kept[$member] = true;
        }

        if (\count($kept) < 2) {
            return $kept;
        }

        foreach (\array_keys($kept) as $member) {
            try {
                $parents = $codebase->classlike_storage_provider->get($member)->parent_classes;
            } catch (\InvalidArgumentException) {
                continue;
            }

            foreach ($kept as $other => $_) {
                if (isset($parents[\strtolower($other)])) {
                    unset($kept[$other]);
                }
            }
        }

        return $kept;
    }

    /** @psalm-capabilities read-props */
    private static function sourcesOf(Codebase $codebase, string $class, string $attribute): int
    {
        $provider = $codebase->classlike_storage_provider;

        try {
            $storage = $provider->get($class);
            if (!isset($storage->parent_classes[self::MODEL])) {
                return 0;
            }

            // parent_classes runs from the direct parent to the root (Populator::populateDataFromParentClass).
            foreach ([$class, ...$storage->parent_classes] as $ancestor) {
                $taints = $provider->get($ancestor)->custom_metadata[self::METADATA_KEY][$attribute] ?? null;
                if (\is_int($taints)) {
                    return $taints;
                }
            }
        } catch (\InvalidArgumentException) {
            // storage not available: not proven
        }

        return 0;
    }
}
