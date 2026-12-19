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
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeVisitEvent;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * A class-level `@psalm-taint-source <kind> $attribute` on an Eloquent model makes every read of that
 * attribute a taint source: `@psalm-taint-source pii $email` reports `$user->email` reaching a log as
 * `TaintedPii`. Psalm reads the tag only on functions, parameters, properties and constants, and an
 * Eloquent attribute is none of those.
 *
 * - Scan: the class docblock is parsed once into the class storage (`custom_metadata`), which Psalm
 *   caches, restores and ships from scan workers with every other docblock fact.
 * - Codebase populated: only now is it known which classes are models, so only their kinds are
 *   registered as taints; a tag on any other class takes none of the 24 custom taint slots.
 * - Analysis: after a property read on a model, the nearest class in the receiver's hierarchy that
 *   names the attribute decides, so a child inherits its parent's marks and a sole `none` opts it out.
 *
 * Holds no static state, so it needs no `reset()`.
 *
 * Not sources (pinned by `TaintedPiiModelAttributeKnownLimitation.phpt`): `getAttribute('email')`,
 * `$user['email']`, the whole model (`toArray()`, `toJson()`, `(string) $user`) and values read
 * without the model (`pluck('email')`, query builder rows).
 *
 * The source is added to the read itself, not through `AddTaintsInterface`: Psalm also dispatches that
 * hook for an assignment target, an argument and a return. For a declared property it puts the
 * target's mask on the shared property node, so a write through a marked parent would taint the later
 * read of a child that opts out with `none`, and the trace would not name the attribute.
 */
final class ModelAttributeTaintSourceHandler implements
    AfterClassLikeVisitInterface,
    AfterCodebasePopulatedInterface,
    AfterExpressionAnalysisInterface
{
    /** Scan: attribute => the kinds its tags name, `none` left out. */
    private const KINDS_KEY = 'laravel_attribute_taint_kinds';

    /** Codebase populated, models only: attribute => taint mask. */
    private const METADATA_KEY = 'laravel_attribute_taint_sources';

    private const MODEL = 'illuminate\database\eloquent\model';

    /** A tag line of the docblock, not prose naming it; kinds are spelled as Psalm's custom taint names. */
    private const TAG = '~^\h*(?:/\*\*|\*)?\h*@psalm-taint-source\h+([A-Za-z_][\w-]*)\h+\$(\w+)(?=\s|\*/|$)~m';

    #[\Override]
    public static function afterClassLikeVisit(AfterClassLikeVisitEvent $event): void
    {
        // Only a class with a parent can be a model.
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

        $kinds = [];
        foreach ($matches as [, $kind, $attribute]) {
            // `none` adds nothing, so it opts out (no kinds) only when no kind marks the attribute too.
            $kinds[$attribute] ??= [];
            if ($kind !== 'none') {
                $kinds[$attribute][] = $kind;
            }
        }

        $event->getStorage()->custom_metadata[self::KINDS_KEY] = $kinds;
    }

    /** Runs in the main process before the analysis workers fork, so every worker sees the same masks. */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            $kinds = $storage->custom_metadata[self::KINDS_KEY] ?? null;
            if (!\is_array($kinds) || !isset($storage->parent_classes[self::MODEL])) {
                continue;
            }

            $sources = [];
            /** @psalm-var array<string, list<string>> $kinds */
            foreach ($kinds as $attribute => $names) {
                $sources[$attribute] = 0;
                foreach ($names as $kind) {
                    $sources[$attribute] |= $codebase->getOrRegisterTaint($kind, $storage->location) ?? 0;
                }
            }

            $storage->custom_metadata[self::METADATA_KEY] = $sources;
        }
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

        $sourced = $type;
        foreach ($receiver->getAtomicTypes() as $atomic) {
            // Plain class receivers only: a template param or an intersection is not resolved.
            if (!$atomic instanceof TNamedObject || $atomic->getIntersectionTypes() !== []) {
                continue;
            }

            $class = $atomic->value;
            $taints = self::sourcesOf($codebase, $class, $attribute);
            if ($taints !== 0) {
                // Labelled apart from Psalm's own `Class::$property` source, so a trace names the mark.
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
