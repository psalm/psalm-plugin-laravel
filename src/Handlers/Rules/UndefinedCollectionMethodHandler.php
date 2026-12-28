<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Rules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\BinaryOp\GuardedClasses;
use Psalm\Issue\UndefinedMagicMethod;
use Psalm\IssueBuffer;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\RelationResolver;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Reports a query, relation or model method called on the collection of results, such as `User::all()->delete()`:
 * `Collection::__call()` serves macros only and throws for any other name.
 *
 * - Not a seal ({@see \Psalm\LaravelPlugin\Handlers\Magic\RedeclaredClassSealHandler}): Psalm then also reports a
 *   union in which another type has the method, and `find($id)` with an untyped id is `Collection|TModel`.
 * - Only names of the query side: another unknown name may be a macro registered after the boot (Scout does so when
 *   a searchable model boots) or a method of a package's own collection behind the base type.
 * - Only a known element type, without `mixed` or the bare `Model` bound at any depth: a collection of unknown
 *   elements is often a wrong type, such as a relation or a paginator behind `@return Collection`, or a model with
 *   `@mixin Collection`.
 */
final class UndefinedCollectionMethodHandler implements AfterExpressionAnalysisInterface
{
    /** The first class with the method is named in the message. */
    private const QUERY_SIDE = [
        Builder::class,
        QueryBuilder::class,
        Model::class,
        SoftDeletes::class,
        BelongsToMany::class,
    ];

    /** @inheritDoc */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
            return null;
        }

        // The gates of Psalm's own report, which the stubs of the collections switch off.
        $codebase = $event->getCodebase();
        $context = $event->getContext();
        if (!$codebase->config->seal_all_methods
            || !$context->check_methods
            || GuardedClasses::isMethodChecked($context, $expr->name)
        ) {
            return null;
        }

        $source = $event->getStatementsSource();
        $collection = self::collectionClass($source->getNodeTypeProvider()->getType($expr->var));
        if ($collection === null) {
            return null;
        }

        $method = $expr->name->toLowerString();
        $storage = ClassLineage::storage($codebase, $collection);

        // An explicit seal, also the one an `@method` in a project stub implies, leaves the report to Psalm.
        if (!$storage instanceof ClassLikeStorage
            || $storage->sealed_methods !== null
            || isset($storage->declaring_method_ids[$method])
            || isset($storage->pseudo_methods[$method])
        ) {
            return null;
        }

        $owner = self::querySideOwner($codebase, $method);

        // Asks the booted class: MacroHandler declares no pseudo-method for a macro whose callable has no signature.
        if ($owner === null || $collection::hasMacro($expr->name->name)) {
            return null;
        }

        // The base type may hold a subclass that has the method: `load()` on an `Eloquent\Collection` typed as
        // `Support\Collection`, or the custom collection of a model.
        if (RelationResolver::relationMethodExistsOnDescendant($codebase, $collection, $method)) {
            return null;
        }

        IssueBuffer::accepts(
            new UndefinedMagicMethod(
                "Magic method {$collection}::{$method} does not exist, it is a method of {$owner}",
                new CodeLocation($source, $expr->name),
                "{$collection}::{$method}",
            ),
            $source->getSuppressedIssues(),
        );

        return null;
    }

    /**
     * The base collection that every non-null type of the receiver is, the wider one of a union of both.
     *
     * @return class-string<Collection>|null
     * @psalm-pure
     */
    private static function collectionClass(?Union $type): ?string
    {
        $class = null;

        foreach ($type?->getAtomicTypes() ?? [] as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if (!$atomic instanceof TGenericObject
                || ($atomic->value !== Collection::class && $atomic->value !== EloquentCollection::class)
                || $atomic->extra_types !== []
                || !isset($atomic->type_params[1])
            ) {
                return null;
            }

            $elements = $atomic->type_params[1]->getId();
            if (\str_contains($elements, 'mixed') || \str_contains($elements, Model::class)) {
                return null;
            }

            $class = $class === Collection::class ? $class : $atomic->value;
        }

        return $class;
    }

    /**
     * @param lowercase-string $method
     * @return class-string|null
     * @psalm-capabilities read-props
     */
    private static function querySideOwner(Codebase $codebase, string $method): ?string
    {
        foreach (self::QUERY_SIDE as $owner) {
            $declaringId = ClassLineage::storage($codebase, $owner)->declaring_method_ids[$method] ?? null;

            if ($declaringId !== null
                && $codebase->methods->getStorage($declaringId)->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC
            ) {
                return $owner;
            }
        }

        return null;
    }
}
