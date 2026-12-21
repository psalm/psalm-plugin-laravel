<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Drops MissingTypeArguments only when the relation provider can fill in an own native return.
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
        if (!\str_starts_with($relation, 'Illuminate\Database\Eloquent\Relations\\')
            || !\class_exists($class, false)
            || !ModelMetadataRegistry::for($class) instanceof ModelMetadata
        ) {
            return null;
        }

        $codebase = $event->getCodebase();
        $method = \strtolower($method);
        $storage = $codebase->classlike_storage_provider->get($class)->methods[$method] ?? null;
        if ($storage?->defining_fqcln !== $class || $storage->is_static) {
            return null;
        }

        $native = $storage->signature_return_type;
        $location = $storage->signature_return_type_location;
        $reported = $issue->code_location;
        if ($native === null || $location === null
            || $location->file_path !== $reported->file_path
            || $location->raw_file_start !== $reported->raw_file_start
            || $location->raw_file_end !== $reported->raw_file_end
        ) {
            return null;
        }

        $bare = self::singleObjectOrNull($native);
        if (!$bare instanceof TNamedObject || $bare instanceof TGenericObject || \strcasecmp($bare->value, $relation) !== 0) {
            return null;
        }

        // Psalm reports this before analyzing the body; reuse the same AST inference as callers.
        $inferred = ModelRelationReturnTypeHandler::relationType($codebase, $class, $class, $method, false);
        if (!$inferred instanceof Union || ($inferred->isNullable() && !$native->isNullable())) {
            return null;
        }

        $result = self::singleObjectOrNull($inferred);
        if (!$result instanceof TGenericObject || $result->value !== $relation) {
            return null;
        }

        $proof = RelationMethodParser::parse($codebase, $class, $method)['proof'] ?? null;
        if ($proof === null || !$proof['receiver']
            || (($relation === BelongsToMany::class || $relation === MorphToMany::class)
                && (!$proof['pivot'] || !$proof['accessor']))
        ) {
            return null;
        }

        $templates = $codebase->classlikes->getStorageFor($relation)?->template_types;

        return $templates !== null && \count($result->type_params) === \count($templates) ? false : null;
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
