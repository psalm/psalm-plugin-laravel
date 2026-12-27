<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin;

use Psalm\LaravelPlugin\Config\PluginConfig;
use Psalm\Plugin\RegistrationInterface;

/**
 * Handlers that need only `illuminate/collections` (which ships `Arr`) or `illuminate/conditionable`.
 *
 * Two methods for the same reason as in {@see EloquentModule}.
 *
 * @internal
 */
final class CollectionsModule
{
    public static function registerTypes(RegistrationInterface $registration): void
    {
        require_once __DIR__ . '/Handlers/Collections/CollectHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectHandler::class);
        require_once __DIR__ . '/Handlers/Collections/CollectionFilterHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionFilterHandler::class);
        require_once __DIR__ . '/Handlers/Collections/CollectionFlattenHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionFlattenHandler::class);
        // CollectionInputTypeResolver is a plain collaborator (no hooks) shared by
        // CollectHandler and CollectionMakeHandler, so it is require_once'd but not registered.
        require_once __DIR__ . '/Handlers/Collections/CollectionInputTypeResolver.php';
        require_once __DIR__ . '/Handlers/Collections/CollectionMakeHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionMakeHandler::class);
        require_once __DIR__ . '/Handlers/Collections/CollectionPluckHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionPluckHandler::class);
        require_once __DIR__ . '/Handlers/Collections/CollectionGroupByKeyByHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionGroupByKeyByHandler::class);
        require_once __DIR__ . '/Handlers/Collections/CollectionReindexAllHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\CollectionReindexAllHandler::class);
        require_once __DIR__ . '/Handlers/Collections/HigherOrderCollectionProxyHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\HigherOrderCollectionProxyHandler::class);

        require_once __DIR__ . '/Handlers/Support/ConditionableWhenHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ConditionableWhenHandler::class);

        require_once __DIR__ . '/Handlers/Support/ConditionableCallbackParamsHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ConditionableCallbackParamsHandler::class);

        require_once __DIR__ . '/Handlers/Support/ArrPluckHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ArrPluckHandler::class);
        require_once __DIR__ . '/Handlers/Support/ArrGetHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ArrGetHandler::class);
        require_once __DIR__ . '/Handlers/Support/ArrSubsetHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ArrSubsetHandler::class);
    }

    public static function registerRules(RegistrationInterface $registration, PluginConfig $pluginConfig): void
    {
        // Flag Arr::get() / Arr::pull() with a literal key that a sealed array shape cannot hold.
        if ($pluginConfig->findArrKeyNotFound) {
            require_once __DIR__ . '/Handlers/Rules/ArrKeyNotFoundHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\ArrKeyNotFoundHandler::class);
        }

        // Drops the `expects never` argument issues of read-only lookups on an empty collection (#1814).
        // Registered BEFORE the Blade remap on purpose: Psalm's dispatcher stops at the first handler
        // that returns a bool, so a drop here spares the remap the cost of rebuilding the issue.
        require_once __DIR__ . '/Handlers/Collections/EmptyCollectionLookupIssueHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\EmptyCollectionLookupIssueHandler::class);
    }
}
