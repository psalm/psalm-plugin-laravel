<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use PhpParser\Node;
use Psalm\Aliases;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\CodeLocation\DocblockTypeLocation;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Internal\Ast\ClassMethodResolver;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\MethodStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Drops MissingTypeArguments only when the relation provider can fill in a bare relation return.
 *
 * @internal
 */
final class ModelRelationMissingTypeArgumentsHandler implements BeforeAddIssueInterface
{
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        // Psalm 7.45 does not have this issue class.
        if (\get_debug_type($issue) !== 'Psalm\Issue\MissingTypeArguments' || \preg_match(
            '/\AThe type of what ([^\s:]+)::([^\s:]+) returns names ([^\s]+) without its type arguments /',
            $issue->message,
            $match,
        ) !== 1) {
            return null;
        }

        [, $class, $method, $relation] = $match;
        if (!\str_starts_with($relation, 'Illuminate\Database\Eloquent\Relations\\')) {
            return null;
        }

        $codebase = $event->getCodebase();
        if (!$codebase->classlike_storage_provider->has($class)) {
            return null;
        }

        $method = \strtolower($method);
        $owner = $codebase->classlike_storage_provider->get($class);
        $storage = $owner->methods[$method] ?? null;
        if ($storage?->defining_fqcln !== $class || $storage->is_static) {
            return null;
        }

        $native = $storage->signature_return_type;
        if ($native === null || !self::isBareRelation($native, $relation)
            || !self::matchesDeclaration($owner, $storage, $native, $relation, $issue->code_location)
        ) {
            return null;
        }

        $proven = $owner->is_trait
            ? self::allTraitHostsProve($codebase, $owner, $method, $relation, $native)
            : \class_exists($class, false) && ModelMetadataRegistry::for($class) instanceof ModelMetadata
                && self::canInfer($codebase, $class, $method, $relation, $native, allowStockForwarding: true);

        return $proven ? false : null;
    }

    private static function allTraitHostsProve(Codebase $codebase, ClassLikeStorage $trait, string $method, string $relation, Union $native): bool
    {
        if (!$trait->populated || $trait->has_visitor_issues || $trait->invalid_dependencies !== []) {
            return false;
        }

        $found = false;
        $traitName = \strtolower($trait->name);
        // Every analysis of the trait body reports the same span. A later host cannot restore a dropped issue.
        foreach ($codebase->classlike_storage_provider::getAll() as $host) {
            $incomplete = !$host->populated || $host->has_visitor_issues || $host->invalid_dependencies !== [];
            if ($incomplete) {
                $seen = [];
                if (self::canReachTrait($codebase, $host, $traitName, $seen)) {
                    return false;
                }
            }

            if ($host->is_trait || $host->is_interface) {
                continue;
            }

            foreach ($host->declaring_method_ids as $effectiveName => $declaration) {
                if ($declaration->method_name !== $method || \strtolower($declaration->fq_class_name) !== $traitName) {
                    continue;
                }

                /** @var class-string $class The populated class or enum, not its declaring trait. */
                $class = $host->name;
                if ($incomplete || !isset($host->appearing_method_ids[$effectiveName])
                    || !ModelMetadataRegistry::for($class) instanceof ModelMetadata
                    || !self::canInfer($codebase, $class, $effectiveName, $relation, $native)
                ) {
                    return false;
                }

                $found = true;
            }
        }

        return $found;
    }

    /**
     * @param array<string, true> $seen
     * @psalm-capabilities read-props|write-refs
     */
    private static function canReachTrait(Codebase $codebase, ClassLikeStorage $host, string $trait, array &$seen): bool
    {
        $name = \strtolower($host->name);
        if ($name === $trait) {
            return true;
        }

        if (isset($seen[$name])) {
            return false;
        }

        $seen[$name] = true;
        foreach ($host->used_traits + $host->parent_classes as $dependency) {
            $storage = $codebase->classlikes->getStorageFor($dependency);
            if ($storage instanceof ClassLikeStorage && self::canReachTrait($codebase, $storage, $trait, $seen)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param class-string $class
     * @param lowercase-string $method
     */
    private static function canInfer(
        Codebase $codebase,
        string $class,
        string $method,
        string $relation,
        Union $native,
        bool $allowStockForwarding = false,
    ): bool {
        // Psalm reports this before analyzing the body; reuse the same AST inference as callers.
        $inferred = ModelRelationReturnTypeHandler::relationType($codebase, $class, $class, $method, false);
        if (!$inferred instanceof Union || ($inferred->isNullable() && !$native->isNullable())) {
            return false;
        }

        $result = self::singleObjectOrNull($inferred);
        if (!$result instanceof TGenericObject || $result->value !== $relation) {
            return false;
        }

        $proof = RelationMethodParser::parse($codebase, $class, $method)['proof'] ?? null;
        if ($proof === null
            || (($relation === BelongsToMany::class || $relation === MorphToMany::class)
                && (!$proof['pivot'] || !$proof['accessor']))
        ) {
            return false;
        }

        $templates = $codebase->classlikes->getStorageFor($relation)?->template_types;

        return $templates !== null && \count($result->type_params) === \count($templates)
            && ($proof['receiver'] || ($allowStockForwarding && $relation === BelongsTo::class && !$native->isNullable()
                && self::provesStockForwarding($codebase, $class, $method, $result->type_params[0])));
    }

    /**
     * @param class-string $class
     * @param lowercase-string $method
     */
    private static function provesStockForwarding(Codebase $codebase, string $class, string $method, Union $relatedType): bool
    {
        $owner = new \ReflectionClass($class);
        if (!$owner->isFinal() || !$relatedType->isSingleAtomic()) {
            return false;
        }

        $related = $relatedType->getSingleAtomic();
        if (!$related instanceof TNamedObject || $related instanceof TGenericObject || $related->extra_types !== []
            || !\class_exists($related->value, false)
        ) {
            return false;
        }

        // Do not widen the cached receiver proof: property delegation also uses it to drive inference.
        $declaration = ClassMethodResolver::resolve($codebase, new MethodIdentifier($class, $method));
        $statements = $declaration['classMethod']->stmts ?? [];
        if (\count($statements) !== 1 || !$statements[0] instanceof Node\Stmt\Return_) {
            return false;
        }

        $call = $statements[0]->expr;
        if (!$call instanceof Node\Expr\MethodCall || !$call->name instanceof Node\Identifier
            || \strcasecmp($call->name->name, 'withoutGlobalScopes') !== 0 || $call->args !== []
        ) {
            return false;
        }

        $factory = $call->var;
        if (!$factory instanceof Node\Expr\MethodCall || !$factory->name instanceof Node\Identifier
            || \strcasecmp($factory->name->name, 'belongsTo') !== 0
            || !$factory->var instanceof Node\Expr\Variable || $factory->var->name !== 'this'
            || \count($factory->args) !== 1
        ) {
            return false;
        }

        $arg = $factory->args[0];
        if (!$arg instanceof Node\Arg || $arg->name instanceof Node\Identifier || $arg->unpack || !$arg->value instanceof Node\Expr\ClassConstFetch
            || !$arg->value->class instanceof Node\Name || $arg->value->class->isSpecialClassName()
            || !$arg->value->name instanceof Node\Identifier || $arg->value->name->name !== 'class'
        ) {
            return false;
        }

        $literal = $arg->value->class->getAttribute('resolvedName') ?? $arg->value->class->toString();
        $target = new \ReflectionClass($related->value);
        // Decline aliases as well as an inferred related type that disagrees with the literal.
        if (!\is_string($literal) || \strcasecmp($target->getName(), $literal) !== 0
            || !self::hasStockConstruction($codebase, $owner, ['belongsTo', 'newRelatedInstance', 'newBelongsTo', 'guessBelongsToRelation'])
            || !self::hasStockConstruction($codebase, $target, [
                'newQuery', 'newQueryWithoutScopes', 'registerGlobalScopes', 'newModelQuery', 'newBaseQueryBuilder',
                'newEloquentBuilder', 'resolveCustomBuilderClass',
            ])
            || ($target->hasMethod('resolveClassAttribute') && $target->getMethod('resolveClassAttribute')->getDeclaringClass()->getName() !== Model::class)
        ) {
            return false;
        }

        $builder = $target->getProperty('builder');
        if ($builder->getDeclaringClass()->getName() !== Model::class || $builder->getDefaultValue() !== Builder::class
            || !$builder->isInitialized() || $builder->getValue() !== Builder::class
        ) {
            return false;
        }

        // Laravel decorates only the identical builder. Its real public method returns $this, but
        // Relation::__call checks the exact macro name first. Only the analyzer's booted app is visible.
        return !\method_exists(BelongsTo::class, $call->name->name)
            && (new \ReflectionMethod(BelongsTo::class, '__call'))->getDeclaringClass()->getName() === Relation::class
            && \method_exists(Builder::class, 'withoutGlobalScopes')
            && (new \ReflectionMethod(Builder::class, 'withoutGlobalScopes'))->isPublic()
            && !BelongsTo::hasMacro($call->name->name);
    }

    /**
     * @param \ReflectionClass<object> $model
     * @param list<string> $methods
     * @psalm-capabilities read-props
     */
    private static function hasStockConstruction(Codebase $codebase, \ReflectionClass $model, array $methods): bool
    {
        $parent = $model->getParentClass();
        $storage = $codebase->classlikes->getStorageFor($model->getName());
        if (!$parent instanceof \ReflectionClass || $parent->getName() !== Model::class || $model->isAbstract()
            || $model->getTraitNames() !== [] || $model->getAttributes() !== []
            || !$storage instanceof ClassLikeStorage || !$storage->populated || $storage->has_visitor_issues
            || $storage->invalid_dependencies !== [] || $storage->template_types !== null
        ) {
            return false;
        }

        foreach (['__construct', 'boot', 'booting', 'booted', ...$methods] as $method) {
            if ($model->getMethod($method)->getDeclaringClass()->getName() !== Model::class) {
                return false;
            }
        }

        return true;
    }

    /** @psalm-capabilities read-props */
    private static function matchesDeclaration(
        ClassLikeStorage $owner,
        MethodStorage $storage,
        Union $native,
        string $relation,
        CodeLocation $reported,
    ): bool {
        if (self::sameSpan($storage->signature_return_type_location, $reported)) {
            return true;
        }

        $effective = $storage->return_type;
        $location = $storage->return_type_location;
        $aliases = $owner->aliases;
        if (!$storage->has_docblock_return_type || !$location instanceof DocblockTypeLocation
            || !self::sameSpan($location, $reported) || !$aliases instanceof Aliases || !$effective instanceof Union
            || !self::isBareRelation($effective, $relation) || $effective->isNullable() !== $native->isNullable()
        ) {
            return false;
        }

        // Psalm widens the effective return with native null. Read the selected annotation itself.
        if (\preg_match(
            '~\A(\?|null\h*\|\h*)?(\\\\?(?:[a-z_\x80-\xff][\w\x80-\xff]*\\\\)*[a-z_\x80-\xff][\w\x80-\xff]*)(\h*\|\h*null)?\z~i',
            $location->getSelectedText(),
            $parts,
        ) !== 1) {
            return false;
        }

        [, $prefix, $written] = $parts;
        $hasPrefix = $prefix !== '';
        $hasSuffix = isset($parts[3]);

        return (!$hasPrefix || !$hasSuffix)
            && ($hasPrefix || $hasSuffix) === $native->isNullable()
            && !isset($owner->type_aliases[$written])
            && \strcasecmp(Type::getFQCLNFromString($written, $aliases), $relation) === 0;
    }

    /** @psalm-pure */
    private static function sameSpan(?CodeLocation $location, CodeLocation $reported): bool
    {
        return $location instanceof CodeLocation && $location->file_path === $reported->file_path
            && $location->raw_file_start === $reported->raw_file_start
            && $location->raw_file_end === $reported->raw_file_end;
    }

    /** @psalm-pure */
    private static function isBareRelation(Union $type, string $relation): bool
    {
        $bare = self::singleObjectOrNull($type);

        return $bare instanceof TNamedObject && !$bare instanceof TGenericObject && \strcasecmp($bare->value, $relation) === 0;
    }

    /** @psalm-pure */
    private static function singleObjectOrNull(Union $type): ?TNamedObject
    {
        $object = null;
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            if ($object instanceof TNamedObject || !$atomic instanceof TNamedObject || $atomic->extra_types !== []) {
                return null;
            }

            $object = $atomic;
        }

        return $object;
    }
}
