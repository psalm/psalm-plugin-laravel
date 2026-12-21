<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Boot;
use Illuminate\Database\Eloquent\Attributes\Initialize;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasRelationships;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Psalm\Aliases;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\CodeLocation\DocblockTypeLocation;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Internal\ClassLineage;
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
                && self::canInfer($codebase, $class, $method, $relation, $native);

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

    private static function canInfer(Codebase $codebase, string $class, string $method, string $relation, Union $native): bool
    {
        // Psalm reports this before analyzing the body; reuse the same AST inference as callers.
        $inferred = ModelRelationReturnTypeHandler::relationType($codebase, $class, $class, $method, false);
        if (!$inferred instanceof Union || ($inferred->isNullable() && !$native->isNullable())) {
            return false;
        }

        $result = self::singleObjectOrNull($inferred);
        if (!$result instanceof TGenericObject || $result->value !== $relation) {
            return false;
        }

        $parsed = RelationMethodParser::parse($codebase, $class, $method);
        if ($parsed === null) {
            return false;
        }

        $proof = $parsed['proof'];
        if ((!$proof['receiver'] && !self::hasStockForwarding($codebase, $class, $parsed['relatedModel'], $proof['forwardedMethod'] ?? null))
            || (($relation === BelongsToMany::class || $relation === MorphToMany::class)
                && (!$proof['pivot'] || !$proof['accessor']))
        ) {
            return false;
        }

        $templates = $codebase->classlikes->getStorageFor($relation)?->template_types;

        return $templates !== null && \count($result->type_params) === \count($templates);
    }

    private static function hasStockForwarding(Codebase $codebase, string $owner, ?string $related, ?string $method): bool
    {
        // Only macros visible at issue time are known. The cached AST proof holds spelling, not macro state.
        if ($method === null || \method_exists(BelongsTo::class, $method) || BelongsTo::hasMacro($method)
            || $related === null || !\class_exists($related, false)
            || (ClassLineage::storage($codebase, BelongsTo::class)->declaring_method_ids['__call']->fq_class_name ?? null) !== Relation::class
        ) {
            return false;
        }

        $metadata = ModelMetadataRegistry::for($related);
        if (!$metadata instanceof ModelMetadata || $metadata->customBuilder !== null) {
            return false;
        }

        // newEloquentBuilder() reads the live fallback, even when the property is inherited from Model.
        $builder = new \ReflectionProperty($related, 'builder');
        if (!$builder->isInitialized() || $builder->getValue() !== Builder::class) {
            return false;
        }

        // An inherited declaration can dispatch the factory and its hooks on a different class.
        $ownerStorage = ClassLineage::storage($codebase, $owner);
        if (!$ownerStorage instanceof ClassLikeStorage || !$ownerStorage->final
            || ($ownerStorage->declaring_method_ids['getconnectionname']->fq_class_name ?? null) !== Model::class
        ) {
            return false;
        }

        foreach (['belongsto', 'newbelongsto', 'newrelatedinstance'] as $name) {
            if (!\in_array($ownerStorage->declaring_method_ids[$name]->fq_class_name ?? null, [HasRelationships::class, Model::class], true)) {
                return false;
            }
        }

        $query = ClassLineage::storage($codebase, $related)->declaring_method_ids ?? [];
        // belongsTo() copies the connection and resolves default keys before forwarding.
        foreach ([
            '__construct', 'getconnectionname', 'getkeyname', 'newquery', 'newquerywithoutscopes', 'newmodelquery',
            'newbasequerybuilder', 'neweloquentbuilder', 'registerglobalscopes', 'resolvecustombuilderclass',
        ] as $name) {
            if (($query[$name]->fq_class_name ?? null) !== Model::class) {
                return false;
            }
        }

        // Newer Laravel releases route the stock builder selector through this hook.
        return ($query['resolveclassattribute']->fq_class_name ?? Model::class) === Model::class
            && !self::hasCustomConstruction($codebase, $related);
    }

    /** @psalm-capabilities read-props */
    private static function hasCustomConstruction(Codebase $codebase, string $class): bool
    {
        // The stock soft-delete scope only extends the builder, not the relation.
        if ($class === Model::class || $class === SoftDeletes::class) {
            return false;
        }

        $storage = ClassLineage::storage($codebase, $class);
        if (!$storage instanceof ClassLikeStorage) {
            return true;
        }

        foreach ($storage->attributes as $attribute) {
            if (ClassLineage::isA($codebase, $attribute->fq_class_name, ScopedBy::class)) {
                return true;
            }
        }

        // Do not simulate construction: a visible hook or scope extender can change dispatch before forwarding.
        foreach ($storage->methods as $name => $method) {
            if (self::isConstructionHookName($name)) {
                return true;
            }

            foreach ($method->attributes as $attribute) {
                if ($attribute->fq_class_name === Boot::class || $attribute->fq_class_name === Initialize::class) {
                    return true;
                }
            }
        }

        foreach ($storage->trait_alias_map as $name => $_) {
            if (self::isConstructionHookName($name)) {
                return true;
            }
        }

        foreach ($storage->used_traits as $trait) {
            if (self::hasCustomConstruction($codebase, $trait)) {
                return true;
            }
        }

        return $storage->parent_class !== null && self::hasCustomConstruction($codebase, $storage->parent_class);
    }

    /** @psalm-pure */
    private static function isConstructionHookName(string $name): bool
    {
        return \str_starts_with($name, 'boot') || \str_starts_with($name, 'initialize')
            || \in_array($name, ['addglobalscope', 'addglobalscopes', 'getglobalscopes', 'resolveglobalscopeattributes'], true);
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
