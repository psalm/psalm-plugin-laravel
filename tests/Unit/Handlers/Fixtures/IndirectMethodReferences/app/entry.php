<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture;

use IndirectMethodReferencesFixture\Commands\ReferenceCommand;
use IndirectMethodReferencesFixture\Controllers\ConcreteController;
use IndirectMethodReferencesFixture\Controllers\DriverController;
use IndirectMethodReferencesFixture\Controllers\InvocableController;
use IndirectMethodReferencesFixture\Conventions\AddHeaderMiddleware;
use IndirectMethodReferencesFixture\Conventions\BroadcastedEvent;
use IndirectMethodReferencesFixture\Conventions\DeadCodeRegisteredListener;
use IndirectMethodReferencesFixture\Conventions\DemotedPipe;
use IndirectMethodReferencesFixture\Conventions\HookedCommandBase;
use IndirectMethodReferencesFixture\Conventions\HookedJob;
use IndirectMethodReferencesFixture\Conventions\HookedMail;
use IndirectMethodReferencesFixture\Conventions\HookedMigrationBase;
use IndirectMethodReferencesFixture\Conventions\HookedModel;
use IndirectMethodReferencesFixture\Conventions\HookedNotification;
use IndirectMethodReferencesFixture\Conventions\HookedProvider;
use IndirectMethodReferencesFixture\Conventions\HookedQueuedNotification;
use IndirectMethodReferencesFixture\Conventions\HookedRequest;
use IndirectMethodReferencesFixture\Conventions\HookedRouteProvider;
use IndirectMethodReferencesFixture\Conventions\HookedSeeder;
use IndirectMethodReferencesFixture\Conventions\ImmediateEvent;
use IndirectMethodReferencesFixture\Conventions\NonUniqueQueuedJob;
use IndirectMethodReferencesFixture\Conventions\NotAPipe;
use IndirectMethodReferencesFixture\Conventions\PlainInvokable;
use IndirectMethodReferencesFixture\Conventions\PlainListener;
use IndirectMethodReferencesFixture\Conventions\PrivateConstructorEvent;
use IndirectMethodReferencesFixture\Conventions\PrivateConstructorJob;
use IndirectMethodReferencesFixture\Conventions\ProtectedBuildMail;
use IndirectMethodReferencesFixture\Conventions\QueuedListener;
use IndirectMethodReferencesFixture\Conventions\SendReportJob;
use IndirectMethodReferencesFixture\Dependencies\AbstractDependency;
use IndirectMethodReferencesFixture\Dependencies\ContractImplementation;
use IndirectMethodReferencesFixture\Dependencies\DocblockOnlyDependency;
use IndirectMethodReferencesFixture\Dependencies\ProtectedDependency;
use IndirectMethodReferencesFixture\Dependencies\PublicControl;
use IndirectMethodReferencesFixture\Dependencies\UnusedDependency;
use IndirectMethodReferencesFixture\Models\Product;
use IndirectMethodReferencesFixture\Models\User;
use IndirectMethodReferencesFixture\Models\UserBuilder;
use IndirectMethodReferencesFixture\Models\Variant;

/** Custom builders are mutable: discarding what a builder-returning method gives back is the idiom (#1448). */
function restrictUsers(UserBuilder $query): void
{
    $query->fluentSelf();
    $query->fluentStatic();
    $query->fluentThis();
    $query->builderOrCollection(true);
}

/** Keep fixture classes reachable while leaving their constructors/methods uncalled. */
function consume(): array
{
    // Discards a public, non-entrypoint method's return: must stay reportable after the fix.
    (new PublicControl())->discarded();

    return [
        DriverController::class,
        ConcreteController::class,
        InvocableController::class,
        ReferenceCommand::class,
        ContractImplementation::class,
        ProtectedDependency::class,
        UnusedDependency::class,
        AbstractDependency::class,
        DocblockOnlyDependency::class,
        User::class,
        PlainInvokable::class,
        AddHeaderMiddleware::class,
        NotAPipe::class,
        new NonUniqueQueuedJob(),
        new QueuedListener(),
        DeadCodeRegisteredListener::class,
        PlainListener::class,
        DemotedPipe::class,
        SendReportJob::dispatch('report', 'note'),
        PrivateConstructorJob::dispatch('payload'),
        PrivateConstructorEvent::dispatch('payload'),
        BroadcastedEvent::dispatch('payload'),
        event(new ImmediateEvent()),
        HookedMail::class,
        ProtectedBuildMail::class,
        HookedNotification::class,
        HookedQueuedNotification::class,
        HookedProvider::class,
        HookedRouteProvider::class,
        HookedRequest::class,
        HookedModel::class,
        HookedJob::class,
        HookedCommandBase::class,
        HookedMigrationBase::class,
        HookedSeeder::class,
        Product::class,
        Variant::class,
    ];
}
