<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Handlers\Eloquent\BuilderFluentReturnHandler;
use Psalm\LaravelPlugin\Handlers\Facades\FacadeMethodHandler;
use Psalm\LaravelPlugin\Handlers\References\IndirectMethodReferenceHandler;
use Symfony\Component\Process\Process;
use Tests\Psalm\LaravelPlugin\Unit\Concerns\CopiesFixtureDirectories;

/**
 * Whole-project regression coverage for Laravel's indirect method references and for fluent custom
 * builder methods. Psalm's dead-code consolidation does not inspect an explicitly passed file, so
 * this deliberately runs a real fixture project with findUnusedCode enabled, matching a consuming
 * application's lifecycle.
 *
 * Markers are matched against the whole dead-code family, never against method findings alone:
 * when a class loses its last live reference Psalm folds all of its members into one UnusedClass
 * finding, so a `Foo::__construct` marker checked against method findings cannot fail. Method
 * markers stay class-unqualified because Psalm reports inherited and trait methods under the
 * using class, not the declaring one.
 */
#[CoversClass(IndirectMethodReferenceHandler::class)]
#[CoversClass(BuilderFluentReturnHandler::class)]
#[CoversClass(FacadeMethodHandler::class)]
#[Group('subprocess')]
final class IndirectMethodReferencesTest extends TestCase
{
    use CopiesFixtureDirectories;

    private const FIXTURE = __DIR__ . '/Fixtures/IndirectMethodReferences';

    /** @var list<string> */
    private const DEAD_CODE = ['PossiblyUnusedMethod', 'UnusedMethod', 'UnusedConstructor', 'UnusedClass', 'UnusedProperty', 'PossiblyUnusedProperty'];

    /** @var list<string> */
    private const DEAD_RETURNS = ['PossiblyUnusedReturnValue', 'UnusedReturnValue'];

    /** @var list<string> */
    private const DEAD_PARAMS = ['PossiblyUnusedParam', 'UnusedParam'];

    /**
     * One cold and one warm run over a private fixture copy cover everything: the cold run asserts the
     * dead-code report, the warm run (after touching some files) asserts the references replay from cache.
     *
     * The config sets `findUnusedCode="false"` and the run passes `--find-dead-code`: the flag turns
     * reference collection on after the config is parsed, so the plugin must gate handler registration on
     * the codebase flag rather than on the config value.
     */
    #[Test]
    public function it_reports_dead_code_only_where_laravel_cannot_dispatch_and_replays_it_from_cache(): void
    {
        // Keep the copy under the repository so Psalm's GitInfoCollector does not emit its
        // "not a git repository" warning, which would hide real subprocess failures on stderr.
        $fixtureDir = self::FIXTURE . '/.incremental-' . (int) \getmypid();
        $this->copyDirectory(self::FIXTURE, $fixtureDir);

        try {
            $this->assertColdReport($this->runPsalm($fixtureDir));

            // Only the file of the resolved classes changes, never that of the calls.
            $services = $fixtureDir . '/app/Container/Services.php';
            $this->assertNotFalse(\file_put_contents($services, \str_replace(
                'final class NestedIntoResolved
{
    public function __construct()',
                'final class AddedDependency
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class NestedIntoResolved
{
    public function __construct(AddedDependency $_dependency)',
                (string) \file_get_contents($services),
            )));

            foreach (['/app/Dependencies/Dependencies.php', '/app/Models/User.php', '/app/Conventions/QueuedJob.php', '/app/Conventions/FrameworkHooks.php', '/app/Conventions/TestHooks.php', '/app/Controllers/PlainResourceController.php', '/app/Policies/PostPolicy.php', '/app/Policies/BasePolicy.php', '/app/Policies/ServerAbilities.php', '/app/Models/Blog/Comment.php', '/app/Seeders/CommandLineSeeders.php', '/app/Models/Mentionable.php', '/app/Events/ArticleEvents.php', '/app/Conventions/NotificationChannels.php', '/app/Controllers/ReviewController.php', '/app/Controllers/ActionTrait.php', '/app/Factories/ProductFactory.php', '/app/Facades/Services.php', '/app/Facades/Facades.php', '/app/facades.php'] as $changed) {
                $this->assertNotFalse(
                    \file_put_contents($fixtureDir . $changed, "\n// incremental change\n", \FILE_APPEND),
                );
            }

            $findings = $this->runPsalm($fixtureDir);
            $deadCode = $this->report($findings, self::DEAD_CODE);
            $this->assertInterfaceScopes($findings);

            $this->assertPolicyParams($findings);
            $this->assertActionParams($findings);
            $this->assertModelFactories($findings);
            $this->assertFacadeCalls($findings);

            $this->assertStringContainsString(
                'Models\User::privateTeam',
                $deadCode,
                'Expected the incremental run to still consolidate dead code.',
            );
            $this->assertStringNotContainsString(
                'Dependencies\UpdateDriver',
                $deadCode,
                'Expected the queued constructor edge to be replayed after its file changed.',
            );
            $this->assertStringNotContainsString(
                '::team',
                $deadCode,
                'Expected the queued relationship edge to be replayed after the model changed.',
            );
            $this->assertStringNotContainsString(
                'Conventions\SendReportJob',
                $deadCode,
                'Expected the class-sourced job edges (method and hook property) to be replayed after the job file changed.',
            );
            $this->assertStringNotContainsString(
                'HookedMail::$readByEnvelope',
                $deadCode,
                'Expected the class-sourced hook edges to be replayed after the mailable file changed.',
            );
            $this->assertStringNotContainsString('Events\ArticleSaved', $deadCode, 'Expected the edge of the unchanged model to survive a change of its event.');
            $this->assertStringNotContainsString('HookedLaravelTest::setUpUsesRows', $deadCode, 'Expected the test hook edges to be replayed after the test file changed.');
            $this->assertStringContainsString('HookedLaravelTest::neverCalledRows', $deadCode, 'Expected the changed test case to stay checked.');
            $this->assertStringNotContainsString(
                'StringRoutedAction::$readByExport',
                $deadCode,
                'Expected the route-string edges of the unchanged routes file to survive a change of the controller file.',
            );
            foreach (['Container\ResolvedByApp', 'Container\ResolvedAtTopLevel', 'Container\AddedDependency'] as $marker) {
                $this->assertStringNotContainsString($marker, $deadCode, "Expected the constructor edge to {$marker} to follow a change of the resolved class.");
            }

            // A lost class edge folds every member into one UnusedClass finding, so the member marker above cannot fail for it.
            $unusedClasses = $this->report($findings, ['UnusedClass']);
            $this->assertStringNotContainsString('Controllers\StringRoutedAction', $unusedClasses, 'Expected the class edge to be replayed.');
            $this->assertStringNotContainsString('Controllers\GroupRouted', $unusedClasses, 'Expected the group controller to stay used.');
            $this->assertStringNotContainsString('GroupRouted::category', $deadCode, 'Expected the group action edge to be replayed.');
            $this->assertStringContainsString('GroupRouted::untouched', $deadCode, 'Expected the changed controller to stay checked.');
            $this->assertStringNotContainsString('Policies\PostPolicy', $unusedClasses, 'Expected the edge of the unchanged model to survive a change of its policy.');
            $this->assertStringNotContainsString('PostPolicy::view', $deadCode, 'Expected the ability edge to be replayed.');
            $this->assertStringNotContainsString('Policies\Blog\CommentPolicy', $unusedClasses, 'Expected the policy edge to be replayed after the model changed.');
            $this->assertStringContainsString('PostPolicy::unusedPolicyHelper', $deadCode, 'Expected the changed policy to stay checked.');
            foreach (['Seeders\DemoSeeder', 'Seeders\InheritingSeeder'] as $marker) {
                $this->assertStringNotContainsString($marker, $unusedClasses, 'Expected the seeder class edge to be replayed.');
            }

            foreach (['Seeders\DemoRows', 'ConstructingSeeder::__construct', 'Seeders\InheritedSeederRows'] as $marker) {
                $this->assertStringNotContainsString($marker, $deadCode, "Expected the seeder constructor edge to {$marker} to be replayed.");
            }

            $this->assertStringContainsString('DemoSeeder::neverCalled', $deadCode, 'Expected the changed seeder to stay checked.');
            foreach (['PushChannel::send', 'PushChannel::__construct', 'InjectedIntoChannel::push'] as $marker) {
                $this->assertStringNotContainsString($marker, $deadCode, "Expected the channel edge to {$marker} to be replayed.");
            }

            $this->assertStringContainsString('PushChannel::neverCalled', $deadCode, 'Expected the changed channel to stay checked.');
            $this->assertStringContainsString(
                'HookedMail::$unusedMailProperty',
                $deadCode,
                'Expected the changed mailable to stay checked on the incremental run.',
            );
            // The relationship edge is anchored to the plugin file (recordFileReference()), which is
            // never re-analyzed, so its "return value used" half must survive the model file's own
            // invalidation too - not just the method-used half asserted above.
            $this->assertStringNotContainsString(
                'function team(',
                $this->report($findings, self::DEAD_RETURNS),
                'Expected the relationship return value to remain used after the model file changed.',
            );

            // The caller and the builder share a file, the template keeps its cached edge.
            $this->assertNotFalse(\file_put_contents($fixtureDir . '/app/Models/Remark.php', "\n// incremental change\n", \FILE_APPEND));
            $this->assertBuilderCallsThroughRelation($this->runPsalm($fixtureDir));
        } finally {
            $this->removeDirectory($fixtureDir);
        }
    }

    /**
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertColdReport(array $findings): void
    {
        $deadCode = $this->report($findings, self::DEAD_CODE);

        foreach ([
            '::update',                         // controller action
            '::inherited',                      // action inherited from an abstract base controller
            '::traitAction',                    // action pulled in from a trait
            'ReferenceCommand::handle',         // console command entrypoint
            '::team',                           // relationship declared on the model itself
            '::baseTeam',                       // relationship inherited from a parent model
            '::traitTeam',                      // relationship pulled in from a trait
            'BaseController::__construct',      // container-constructed, declared on the parent
            'ConcreteController::__construct',  // container-constructed, own declaration
            // Constructors Laravel autowires out of an entrypoint signature. These classes have no
            // other reference, so a lost edge surfaces as UnusedClass rather than as the method.
            'Dependencies\UpdateDriver',        // action parameter
            'Dependencies\InvokeDependency',    // __invoke parameter (Psalm never reports __invoke itself)
            'Dependencies\CommandDependency',   // handle() parameter
            'Dependencies\OwnerDependency',     // controller constructor parameter
            'Dependencies\NestedDependency',    // resolved recursively out of OwnerDependency
            'Dependencies\InheritedActionDependency', // parameter of an inherited action
            'Dependencies\TraitActionDependency',     // parameter of a trait-provided action
            'PlainResourceController::$readByShow',   // resource action of a controller without a base class
            'Controllers\InjectedIntoPlainController', // its constructor parameter
            // `Class@method` route strings (#1788), also in the `['uses' => ...]` form.
            'StringRoutedAction::export',
            'StringRoutedAction::getImage',
            'StringRoutedAction::__construct',
            'StringRoutedAction::$readByExport',
            'StringRoutedAction::calledByExport',
            'Controllers\InjectedIntoStringRouted',
            'Controllers\StringActionParameter',
            'Controllers\IlluminateRoutedAction',    // the entrypoint rule keeps the action, not the class
            // `Route::controller()` group (#1788)
            'GroupRouted::category',
            'GroupRouted::$readByCategory',
            // Convention entry points (#1779): Laravel calls these without a Psalm-visible call, so
            // everything below is reachable only through the class-conditional edges.
            'Conventions\PlainInvokable',             // invokable: promoted dep, __construct, __invoke
            'Conventions\InvokableService',           // collaborator reached only through __invoke
            'Conventions\InvokeParamDependency',      // __invoke parameter
            'Conventions\AddHeaderMiddleware',        // Closure-typed pipe: handle + terminate
            'Conventions\SendReportJob',              // queued bus job: handle, failed, hook members
            'Conventions\JobHandleDependency',        // handle() parameter
            'Conventions\PrivateConstructorJob',      // dispatch() runs `new static` in class scope: a private ctor is fine
            'Conventions\PrivateConstructorEvent::__construct', // events dispatch() runs `new static` in class scope: a private ctor is fine
            'Conventions\QueuedListener::',           // ShouldQueue alone roots handle(), so the private property it reads is alive
            'PlainListener::handle',                  // first parameter named $event
            'PlainListener::$readByHandle',
            'PlainListener::__construct',             // built by the container
            'PlainListener::$afterCommit',
            'Conventions\InjectedIntoListener',
            'ListenerWithQueueName::$queue',
            'ListenerWithoutEventName::handle',       // Event::listen()
            'NamedArgumentListener::handle',          // `listener:` named first
            'Conventions\PropertyRegisteredListener', // `$listen`: handle() and what it calls
            'Conventions\InjectedIntoPropertyListener',
            // Framework base classes: what only a hook uses is alive with the hook.
            'HookedMail::$readByBuild',               // build()
            'HookedMail::$readByEnvelope',            // protected envelope(), called on $this
            'HookedMail::__construct',                // the `new` often sits in code Laravel calls unseen
            'HookedNotification::$readByToMail',      // toMail(), a channel name
            'HookedNotification::calledByVia',        // via()
            'HookedNotification::__construct',
            'HookedQueuedNotification::viaQueues',
            'PrivateConstructorEvent::broadcastOn',
            'BroadcastedEvent::broadcastAs',          // broadcasting hooks, read for ShouldBroadcast
            'BroadcastedEvent::broadcastWith',
            'BroadcastedEvent::$readByPayload',       // read by broadcastWith() only
            'BroadcastedEvent::broadcastQueue',
            'BroadcastedEvent::broadcastWhen',
            'BroadcastedEvent::broadcastConnections',
            'BroadcastedEvent::shouldBroadcastNow',
            'ImmediateEvent::broadcastAs',            // ShouldBroadcastNow, without Dispatchable
            'ImmediateEvent::broadcastWith',
            'HookedProvider::calledByBoot',           // boot()
            'HookedProvider::calledByBootConsole',    // bootConsole()
            'Conventions\\InjectedIntoBootConsole',  // its injected parameter
            'HookedProvider::__construct',
            'HookedRouteProvider::map',               // RouteServiceProvider::loadRoutes()
            'HookedRouteProvider::mapWebRoutes',
            'Conventions\InjectedIntoMap',            // its injected parameter
            'HookedSeeder::calledByRun',              // run()
            'HookedMigrationBase::calledByUp',        // up() on an abstract base
            'Conventions\InjectedIntoAuthorize',      // parameter of a static authorize()
            'Conventions\OnlyFromRules',              // rules()
            'HookedRequest::withValidator',           // protected, called on $this
            'Conventions\OnlyFromScope',              // scopePaid() and #[Scope] overdue()
            'Conventions\OnlyFromAccessor',           // getLabelAttribute()
            'Conventions\OnlyFromTraitBoot',          // bootHasHookedNumber()
            'HookedObserver::created',                // observer registered in boot()
            'HookedObserver::calledByCreated',
            'HookedObserver::__construct',            // built by the container
            'HookedObserver::$afterCommit',
            'Conventions\InjectedIntoObserver',
            // Event subscribers: the dispatcher calls subscribe(), then the handlers that it names.
            'PairListener::subscribe',                // the `$dispatcher` parameter
            'PairListener::__construct',
            'Conventions\InjectedIntoSubscriber',
            'PairListener::onSaved',                  // [self::class, ...]
            'PairListener::touch',
            'SubscribedEvent::$title',
            'MapSubscriber::subscribe',               // the class name
            'MapSubscriber::onMapped',                // returned event => method map
            'BaseListener::subscribe',                // the `$events` parameter, inherited
            'InheritingListener::onInheritedStatic',
            'Conventions\StringRegisteredSubscriber', // named by a string of an EventServiceProvider
            // Policies: the Gate calls an ability by its name, and guesses the class from the model.
            'PostPolicy::view',
            'Policies\Blog\CommentPolicy',            // from a model in a nested namespace
            'ServerPolicy::before',
            'ServerPolicy::manageEnvironment',        // a custom ability
            'ServerPolicy::$access',                  // read by the ability only
            'ServerPolicy::__construct',              // built by the container
            'ServerAccess::__construct',              // its constructor parameter
            'ServerAccess::$allowed',
            'BasePolicy::inheritedAbility',
            'HookedJobBase::handle',                  // abstract hooks: Psalm links an overridden method to its override, not back
            'HookedRequestBase::rules',
            'HookedCommandBase::handle',
            'HookedException::render',                // called by the exception handler
            'HookedException::report',                // through Container::call()
            'HookedException::context',
            'Conventions\InjectedIntoReport',
            'HookedComposer::compose',                // View::composer()
            'HookedComposer::__construct',            // built by the container
            'Conventions\InjectedIntoComposer',
            'BindingProvider::$bindings',             // read by Application::register()
            'BindingProvider::$singletons',
            'CreateNewUser::create',                   // Fortify action, resolved through its contract
            'CreateNewUser::__construct',
            'Conventions\InjectedIntoFortify',
            'ResetUserPassword::reset',
            'UpdateUserPassword::update',
            'UpdateProfile::update',
            'DeleteUser::delete',                      // Jetstream
            'SearchableModel::toSearchableArray',
            'SearchableModel::searchableAs',
            'SearchableModel::shouldBeSearchable',
            'SearchableModel::getScoutKey',
            'SearchableModel::getScoutKeyName',
            'SearchableModel::getScoutKeyType',
            'SearchableModel::searchableUsing',
            'SearchableModel::makeSearchableUsing',
            'SearchableModel::wasSearchableBeforeUpdate',
            'SearchableModel::wasSearchableBeforeDelete',
            'SearchableModel::scoutMetadata',
            'SearchableModel::searchIndexShouldBeUpdated',
            'ModelSearchableThroughTrait::toSearchableArray', // the application's trait composes Scout's
            'ModelSearchableThroughTrait::shouldBeSearchable',
            'HookedMcpTool::handle',                   // MCP: Container::call()
            'HookedMcpTool::shouldRegister',
            'HookedMcpTool::__construct',
            'Conventions\InjectedIntoMcpConstructor',
            'Conventions\InjectedIntoMcpHandle',
            'Conventions\InjectedIntoShouldRegister',
            'HookedMcpResource::handle',
            'HookedMcpPrompt::handle',
            'NamedAiTool::name',                       // ToolNameResolver
            'CdnAdapter::getUrl',                      // FilesystemAdapter::url()
            'CdnAdapter::getTemporaryUrl',
            'CdnAdapter::temporaryUploadUrl',
            'Conventions\NamedMigration is never used', // found by file name
            'NamedMigration::up',
            'NamedMigration::__construct',             // Migrator::resolvePath() runs `new $class`
            'Conventions\OnlyFromMigration',         // used by up() only
            'Database\Seeders\DatabaseSeeder',       // the default class of `db:seed`
            'Database\Seeders\CalledFromDatabaseSeeder',
            // Seeders only `db:seed --class` runs (#2668), built by the container.
            'Seeders\DemoRows',
            'DemoRows::__construct',
            'DemoRows::insert',
            'ConstructingSeeder::__construct',        // inherited by a concrete seeder
            'Seeders\InheritedSeederRows',
            // The class of an `app()`, `resolve()` or `make()` call: the constructor is called by the container.
            'Container\ResolvedByApp',                // app()
            'Container\AutowiredIntoResolved',        // its constructor parameter
            'Container\NestedIntoResolved',           // autowired recursively
            'Container\ResolvedByResolve',            // resolve()
            'Container\ResolvedByMake',               // $app->make()
            'Container\ResolvedByMakeWith',
            'Container\ResolvedByGet',
            'Container\ResolvedByFacadeMake',         // App::make()
            'Container\ResolvedByFacadeMakeWith',
            'Container\ResolvedByFacadeGet',
            'Container\BoundConcrete',                // app() on an interface that bootstrap/app.php binds
            'Container\FacadeBoundConcrete',          // App::make() on one
            'Container\ResolvedInClosure',
            'Container\ResolvedInArrowFunction',
            'Container\ResolvedInFunction',
            'Container\ResolvedAtTopLevel',
            'Container\ResolvedInTopLevelClosure',
            'Container\ResolvedAsStatic',             // app(static::class) in an abstract parent
            // Test hooks (#2657): Laravel's test case calls these on $this, so a protected one works too.
            'HookedLaravelTest::setUpUsesRows',
            'HookedLaravelTest::tearDownUsesRows',
            'HookedLaravelTest::prepareRows',         // #[SetUp]
            'HookedLaravelTest::cleanUpRows',         // #[TearDown]
            'HookedLaravelTest::prepareInLowerCase',
            'HookedLaravelTest::prepareWithResult',
            'HookedLaravelTest::overriddenRows',      // the override runs, without an attribute of its own
            'HookedLaravelTest::promotedRows',        // private in the trait, `as protected` in the class
            'HookedLaravelTest::setUpUsesNestedRows', // the trait of a trait
            'HookedLaravelTest::cleanUpNestedRows',
            'HookedLaravelTest::setUpUsesParentRows', // the trait of a parent
            'Conventions\OnlyFromTestHook',
            'HookedPackageTest::setUpUsesPackageRows', // Testbench
            'HookedPackageTest::tearDownUsesPackageRows',
            'HookedPackageTest::environmentOfParent', // an attribute of the parent class
            'HookedPackageTest::databaseOfClass',
            'HookedPackageTest::usesMySql',
            'HookedPackageTest::createTables',        // named arguments
            'HookedPackageTest::adminRoutes',
            'HookedPackageTest::definedEnvironment',
            'HookedPackageTest::definedRoutes',
            // `$dispatchesEvents` of a model (#2662)
            'Events\ArticleSaved',                    // docblocked property
            'Events\ArticleDeleted',                  // second event of the same map
            'Events\ListedByParent',                  // undocblocked property of an abstract parent
            // Custom notification channels (#2663)
            'PushChannel::send',
            'PushChannel::__construct',
            'Conventions\InjectedIntoChannel',
            'InjectedIntoChannel::__construct',
            'InjectedIntoChannel::push',
            'LooseChannel::send',                      // untyped parameters, `via()` returns a string
            'SmsChannel::send',                        // Notification::extend()
            'RecipientNamedChannel::send',             // named outside via()
        ] as $marker) {
            $this->assertStringNotContainsString($marker, $deadCode, "Expected {$marker} to be referenced indirectly.");
        }

        foreach ([
            'CdnAdapter::neverCalled',
            'Dependencies\UnusedDependency::__construct',        // referenced by nothing
            'Dependencies\UnionDependencyA::__construct',        // union parameter: not autowirable
            'Dependencies\ContractImplementation::__construct',  // only its interface is type-hinted
            'PairListener::neverCalled',
            'Newsletter::subscribe',                             // no event dispatcher
            'Newsletter::onNewsletter',
            'Dependencies\ProtectedDependency::__construct',     // non-public constructor
            'Dependencies\AbstractDependency::__construct',      // abstract type hint
            'Dependencies\DocblockOnlyDependency::__construct',  // docblock-only type: invisible to the container
            'PlainResourceController::export',                   // no resource action
            'ResourceWithoutSuffix::index',                      // only the Controller suffix tells a plain controller
            'StringRoutedAction::privateOnly',                   // Laravel cannot dispatch a private method
            'GroupRouted::untouched',                            // no string in the group names it
            'GroupRouted::hidden',
            'Commands\ReferenceCommand::helper',                 // public command method other than handle()
            'Models\User::privateTeam',                          // non-public relationship
            'Models\User::ordinaryUnused',                       // plain model method
            'Conventions\NotAPipe::handle',                      // $next has no native Closure type: not a pipe
            'NotAPipe::$tries',                                  // hook-named property, but the class is not queued
            'PrivateConstructorEvent::handle',                   // an event is not a bus job: handle() is no entry point
            'PrivateConstructorEvent::broadcastAs',              // read for ShouldBroadcast only
            'NotAPipe::broadcastAs',                             // not an event
            'NonUniqueQueuedJob::uniqueId',                      // uniqueness hooks are read only for ShouldBeUnique
            'QueuedListenerEvent::__construct',                  // ShouldQueue-only handle() parameters are not injected
            'PlainListener::unusedListenerHelper',
            'PlainListener::$queue',                             // read for ShouldQueue only
            'SyncJobWithQueueName::$queue',
            'ListenerOfPlainProperty::handle',                   // `$listen` of no EventServiceProvider
            'ListenerOfOtherListen::handle',                     // `listen()` of no Event facade
            'DeadCodeRegisteredListener::handle',                // Event::listen() that never runs
            'CallableRegisteredListener::handle',                // `[X::class, 'other']` registers other()
            'HookedMail::$unusedMailProperty',
            'PassedToMail::__construct',                         // a typed constructor parameter of a mailable is not injected
            'ProtectedBuildMail::build',                         // the container calls build() from outside
            'ProtectedBuildMail::__construct',
            'HookedNotification::unusedNotificationHelper',
            'HookedNotification::viaQueues',                     // read for ShouldQueue only
            'HookedProvider::unusedProviderHelper',
            'HookedRouteProvider::unusedRouteHelper',
            'HookedObserver::unusedObserverMethod',
            'HookedObserver::$unusedObserverProperty',
            'HookedJob::viaQueues',                              // a notification hook
            'HookedJob::broadcastOn',                            // an event hook
            'HookedRequest::unusedRequestHelper',
            'HookedModel::unusedModelHelper',
            'HookedException::unusedExceptionHelper',
            'NotAnException::render',                            // no Throwable
            'NotAComposer::compose',                             // no parameter named $view
            'BindingProvider::$unusedProviderProperty',
            'CreateNewUser::unusedActionHelper',
            'SearchableModel::unusedSearchHelper',
            'ModelSearchableThroughTrait::unusedSearchHelper',
            'UnindexedModel::toSearchableArray',             // no Searchable trait
            'HookedMcpTool::unusedToolHelper',
            'NamedMigration::unusedMigrationHelper',             // the class is used, so its members are checked
            'HookedMigrationBase::__construct',                  // never built, and no child calls it
            'PostPolicy::unusedPolicyHelper',                    // private: the Gate cannot call it
            'ServerAccess::unusedAccessCheck',                   // in the `Policies` namespace, without the suffix
            'RetentionPolicy::unusedRetention',                  // the suffix, outside a `Policies` namespace
            'Container\OnlyMentioned::__construct',              // `X::class` outside a resolving call
            'Container\OnlyPassedToBound::__construct',          // bound() resolves nothing
            'Container\ResolvedByDeadMethod::__construct',       // the calling method is dead
            'Container\ResolvedInDeadClosure::__construct',      // so is the method around the closure
            'Container\PrivateConstructorService::__construct',  // the container cannot call it
            'Container\ProtectedConstructorService::__construct',
            'HookedLaravelTest::neverCalledRows',
            'HookedLaravelTest::privateRows',                    // the call from the framework's class is an Error
            'HookedLaravelTest::setUpUsesPrivateRows',
            'HookedLaravelTest::setUpGhostRows',                 // no trait of that name
            'HookedLaravelTest::tearDownGhostRows',
            'HookedLaravelTest::prepareOutsideTrait',            // #[SetUp] counts on a method of a trait only
            'HookedLaravelTest::environmentOfLaravelTest',       // a Testbench attribute
            'PlainUnitTest::setUpUsesUnitRows',                  // no test case of Laravel or Testbench
            'PlainUnitTest::tearDownUsesUnitRows',
            'PlainUnitTest::prepareUnitRows',
            'PlainUnitTest::classEnvironmentOfUnitTest',
            'PlainUnitTest::environmentOfUnitTest',
            'PlainUnitTest::databaseOfUnitTest',
            'PlainUnitTest::routesOfUnitTest',
            'PlainUnitTest::definedOfUnitTest',
            'HookedPackageTest::preparePackageRows',             // Testbench does not read #[SetUp]
            'HookedPackageTest::invalidClassTarget',             // DefineDatabase does not target a class
            'HookedPackageTest::definedUnknownGroup',
            'HookedPackageTest::privateEnvironment',
            'HookedPackageTest::neverDefined',
            'DemoSeeder::neverCalled',
            'Events\NeverListed::__construct',            // `X::class` outside a model's map
            'Events\ListedByPlainClass::__construct',     // `$dispatchesEvents` of a class that is no model
            'Events\EventDependency',                     // the model is all Laravel passes
            'PushChannel::neverCalled',
            'MessageSender::send',                       // no parameter named $notification
        ] as $marker) {
            $this->assertStringContainsString($marker, $deadCode, "Expected {$marker} to remain reportable.");
        }

        // A private controller helper is not an entrypoint. Psalm never reports the helper itself
        // (Illuminate's Controller::__call makes private methods possibly-called), so its parameter
        // staying an unused class is the only observable proof.
        $this->assertStringContainsString(
            'Dependencies\HelperDependency',
            $this->report($findings, ['UnusedClass']),
            'Expected HelperDependency to remain an unused class.',
        );

        // A public command method other than handle() is not an entrypoint either; its
        // parameter staying an unused class proves the restriction applies beyond controllers.
        $this->assertStringContainsString(
            'Dependencies\CommandHelperDependency',
            $this->report($findings, ['UnusedClass']),
            'Expected CommandHelperDependency to remain an unused class.',
        );

        $unusedClasses = $this->report($findings, ['UnusedClass']);
        foreach ([
            'Controllers\UnroutedController',     // the suffix alone does not make a class alive
            'Conventions\DeadJob',                // an edge from a dead class never fires
            'Conventions\DemotedPipeDependency',  // `handle as protected` on the parent demotes the inherited pipe handle()
            'Conventions\UnreferencedMail',
            'Seeders\AbandonedSeeder',            // abstract, and no seeder extends it
            'Conventions\UnregisteredListener',
            'Conventions\UnregisteredObserver',
            'Fixture\Policies\CommentPolicy',     // Laravel finds `Policies\Blog\CommentPolicy` first
            'Policies\GhostPolicy',               // there is no such model
            'Container\NeverResolved',
            'Conventions\PlainStringSubscriber',      // a string outside an EventServiceProvider
            'Conventions\UnreferencedSubscriber',
            'Conventions\UnreferencedLaravelTest',
            'Conventions\OnlyFromDeadTestHook',
            'Conventions\UnnamedChannel',
        ] as $marker) {
            $this->assertStringContainsString($marker, $unusedClasses, "Expected {$marker} to remain an unused class.");
        }

        // Checked against classes only: `DemoSeeder` also occurs in the `neverCalled` finding.
        foreach (['Seeders\DemoSeeder', 'Seeders\InheritingSeeder', 'Conventions\UnreferencedSeeder'] as $marker) {
            $this->assertStringNotContainsString($marker, $unusedClasses, "Expected {$marker} to be an entry point of `db:seed --class`.");
        }

        // Laravel consumes what an entrypoint and a relationship return (the router, the console
        // kernel, eager loading), so those edges carry "return value used" - unlike a discarded
        // return of an ordinary public method.
        $deadReturns = $this->report($findings, self::DEAD_RETURNS);
        $this->assertStringNotContainsString('function team(', $deadReturns, 'Expected the relationship return value to read as used.');
        $this->assertStringNotContainsString('function send(object $recipient', $deadReturns, 'Expected the channel response to read as used.');
        $this->assertStringNotContainsString('function show(', $deadReturns, 'Expected the controller action return value to read as used.');
        $this->assertStringNotContainsString('function __invoke(InvokeParamDependency', $deadReturns, 'Expected the invokable return value to read as used.');
        $this->assertStringNotContainsString('function handle(string $request, \Closure $next)', $deadReturns, 'Expected the middleware return value to read as used.');
        $this->assertStringNotContainsString('function uniqueId(): string', $deadReturns, 'Expected a queue hook return value to read as used.');
        $this->assertStringNotContainsString('function handle(ListenedEvent $event): bool', $deadReturns, 'Expected the listener return value to read as used.');
        $this->assertStringNotContainsString('function build(): static', $deadReturns, 'Expected the fluent return value of build() to read as used.');
        $this->assertStringNotContainsString('function getImage(', $deadReturns, 'Expected the return value of a string route action to read as used.');
        $this->assertStringNotContainsString('function manageEnvironment(', $deadReturns, 'Expected the result of an ability to read as used.');
        $this->assertStringContainsString('function discarded(', $deadReturns, 'Expected a discarded return value to remain reportable.');
        $this->assertStringContainsString('function prepareWithResult(', $deadReturns, 'Expected the discarded result of a test hook to remain reportable.');

        // A custom builder is mutable, so its builder-returning methods read as fluent (#1448).
        // Docblock-declared returns are reported at the annotation, so those markers match it.
        foreach (['function fluentSelf(', 'function fluentStatic(', '@return $this'] as $marker) {
            $this->assertStringNotContainsString($marker, $deadReturns, "Expected the builder method behind {$marker} to read as fluent.");
        }

        $this->assertStringContainsString('@return self|Collection', $deadReturns, 'Expected a builder-or-collection union to stay reportable.');

        $this->assertBuilderCallsThroughRelation($findings);
        $this->assertInterfaceScopes($findings);
        $this->assertPolicyParams($findings);
        $this->assertActionParams($findings);
        $this->assertModelFactories($findings);
        $this->assertFacadeCalls($findings);
    }

    /**
     * A call through a facade of the application runs the method on the service (#2756).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertFacadeCalls(array $findings): void
    {
        $deadCode = $this->report($findings, self::DEAD_CODE);
        // First: a reported method proves that its class is not folded into one UnusedClass, which would hide the others.
        foreach ([
            'Facades\Clock::neverCalled',
            'Facades\TaggedClock::neverCalled',
            'Facades\TaggedClock::fromChildFacade',   // the root of the parent facade, only the child is called
            'Facades\ChildClock::neverCalled',
            'Facades\StringClock::neverCalled',
            'Facades\BoundClock::neverCalled',
            'Facades\MagicClock::neverCalled',
            'Facades\Clock::fromDeadMethod',
            'Facades\Clock::declaredByFacade',        // PHP runs the method of the facade
        ] as $marker) {
            $this->assertStringContainsString($marker, $deadCode, "Expected {$marker} to remain reportable.");
        }

        foreach ([
            'Facades\Clock::current',
            'Facades\Clock::fromLiveMethod',
            'Facades\Clock::dropped',                 // and droppedOnce()
            'Facades\Clock::__construct',             // built by the container
            'Facades\ClockDependency',                // its constructor parameter
            'Facades\TaggedClock::current',           // `@method` on the facade
            'Facades\ChildClock::fromChildFacade',    // `@method` on the parent facade
            'Facades\StringClock::current',           // a string accessor
            'Facades\ClockContract::current',         // an interface accessor
            'Facades\BoundClock::__construct',        // the class bound to it
            'Facades\MagicClock::__call',
        ] as $marker) {
            $this->assertStringNotContainsString($marker, $deadCode, "Expected {$marker} to be called through the facade.");
        }

        $deadReturns = $this->report($findings, self::DEAD_RETURNS);
        $this->assertStringContainsString('function dropped(', $deadReturns, 'Expected a result that every facade call discards to remain reportable.');
        $this->assertStringNotContainsString('function droppedOnce(', $deadReturns, 'Expected a result that one facade call uses to read as used.');
    }

    /**
     * Laravel finds the factory of a `HasFactory` model by name, so no code names the class (#2683).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertModelFactories(array $findings): void
    {
        $unusedClasses = $this->report($findings, ['UnusedClass']);
        foreach (['Factories\ProductFactory', 'Factories\VariantFactory'] as $marker) {
            $this->assertStringNotContainsString($marker, $unusedClasses, "Expected {$marker} to be used by a live model.");
        }

        foreach (['Factories\GhostFactory', 'Factories\TeamFactory'] as $marker) {
            $this->assertStringContainsString($marker, $unusedClasses, "Expected {$marker} to remain an unused class.");
        }

        // Accepted gap: nothing names Orphan, but Psalm reaches it through vendor traits, so its factory is not reported.
        $this->assertStringNotContainsString('Factories\OrphanFactory', $unusedClasses, 'Expected the known limitation.');

        $deadCode = $this->report($findings, self::DEAD_CODE);
        $this->assertStringContainsString('ProductFactory::outOfStock', $deadCode, 'Expected an uncalled state to remain reportable.');
        $this->assertStringNotContainsString('ProductFactory::definition', $deadCode, 'Expected definition() to be called by Laravel.');
    }

    /**
     * Laravel passes route parameters by position and validates a form request when it resolves it, so removing
     * such an unread parameter of a controller action changes behaviour (#2682).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertActionParams(array $findings): void
    {
        $params = $this->report($findings, self::DEAD_PARAMS);
        foreach ([
            '$unreadFormFirst', '$unreadUntyped', '$unreadEnum', '$unreadUnion', '$unreadModelFirst', '$unreadBeforeService',
            '$unreadBeforeForm', '$unreadFormMiddle', '$unreadScalarFirst', '$unreadFormLast', '$unreadTraitFirst', '$unreadPlainFirst',
        ] as $marker) {
            $this->assertStringNotContainsString($marker, $params, "Expected the parameter {$marker} to read as used.");
        }

        foreach ([
            '$unreadConstructorFirst', '$unreadService', '$unreadModelLast', '$unreadBeforeOnlyForm', '$unreadBeforeOnlyRequest',
            '$unreadRequest', '$unreadStaticFirst', '$unreadHelperFirst', '$unreadHelperLast', '$unreadPresenterFirst',
            '$unreadTraitLast', '$unreadPlainLast', '$unreadOptionalForm', '$unreadCurrentUserFirst', '$unreadBeforeOnlyCurrentUser',
            '$unreadCurrentUserLast', '$unreadAttributeForm',
        ] as $marker) {
            $this->assertStringContainsString($marker, $params, "Expected {$marker} to remain reportable.");
        }
    }

    /**
     * The user parameter of a policy method is unused only where removing it changes nothing: a sole parameter
     * that does not accept null (#2679).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertPolicyParams(array $findings): void
    {
        $params = $this->report($findings, self::DEAD_PARAMS);
        $first = $this->firstParams($params);
        foreach (['$unreadNullableUser', '$unreadDefaultUser', '$unreadFinalUser', '$unreadBeforeUser', '$unreadInheritedUser', '$unreadTraitUser'] as $marker) {
            $this->assertStringNotContainsString($marker, $first, "Expected the parameter {$marker} to read as used.");
        }

        foreach (['$unreadOnlyUser', '$unreadInheritedSoleUser', '$unreadTraitSoleUser', '$unreadPrivateUser', '$unreadConstructorAccess', '$unreadNonPolicyUser', '$unreadLaterPost'] as $marker) {
            $this->assertStringContainsString($marker, $params, "Expected {$marker} to remain reportable.");
        }
    }

    /** Only the findings about a first parameter: a snippet is the whole line, later parameters included. */
    private function firstParams(string $params): string
    {
        return \implode("\n", \preg_grep('/^Param #1 /', \explode("\n", $params)) ?: []);
    }

    /**
     * A hook that an interface declares and a model implements (#2665).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertInterfaceScopes(array $findings): void
    {
        $deadCode = $this->report($findings, self::DEAD_CODE);
        foreach ([
            'Models\Mentions::mentioning',
            'Models\Mentions::scopeMentionedLately',
            'Models\ArchivesMentions::archivedMentions', // implemented by the parent model
            'Models\Mentions::getMentionLabelAttribute', // an accessor, the other name rule
        ] as $marker) {
            $this->assertStringNotContainsString($marker, $deadCode, "Expected {$marker} to be referenced through the model's hook.");
        }

        foreach ([
            'Models\Mentions::mentionOrdinary',
            'Models\UnimplementedMentions::unimplementedMentions',
            'Models\UnimplementedMentions::scopeUnimplementedLegacy',
            'Models\AttributedMentions::unattributedMentions', // the model's method has no #[Scope]
            'Models\DraftMentionBase::draftedMentions',       // a concrete parent method, which the hook does not run
        ] as $marker) {
            $this->assertStringContainsString($marker, $deadCode, "Expected {$marker} to remain reportable.");
        }
    }

    /**
     * A custom builder method called through a relation (#2664).
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     */
    private function assertBuilderCallsThroughRelation(array $findings): void
    {
        $deadCode = $this->report($findings, self::DEAD_CODE);
        foreach ([
            'RemarkBuilder::forwarded',                // every `forwarded*` method, one is called only from Blade
            'RemarkBuilder::traitForwarded',
            'RemarkBuilderBase::parentForwarded',
        ] as $marker) {
            $this->assertStringNotContainsString($marker, $deadCode, "Expected {$marker} to be referenced through the relation.");
        }

        // The relation declares addConstraints() itself, so Laravel never forwards that call.
        foreach (['RemarkBuilder::neverForwarded', 'RemarkBuilder::addConstraints'] as $marker) {
            $this->assertStringContainsString($marker, $deadCode, "Expected {$marker} to remain reportable.");
        }

        $deadReturns = $this->report($findings, self::DEAD_RETURNS);
        $this->assertStringContainsString('function forwardedDiscarded(', $deadReturns, 'Expected a discarded forwarded return value to remain reportable.');
        $this->assertStringNotContainsString('function forwardedCount(', $deadReturns, 'Expected a used forwarded return value to read as used.');
    }

    /**
     * Joins each finding's message with its source snippet: method and class findings name their
     * symbol in the message, return-value findings only in the snippet.
     *
     * @param list<array{type: string, message: string, snippet: string}> $findings
     * @param list<string> $types
     */
    private function report(array $findings, array $types): string
    {
        $lines = [];
        foreach ($findings as $finding) {
            if (\in_array($finding['type'], $types, true)) {
                $lines[] = $finding['message'] . ' ' . \trim($finding['snippet']);
            }
        }

        return \implode("\n", $lines);
    }

    /**
     * @return list<array{type: string, message: string, snippet: string}>
     */
    private function runPsalm(string $fixtureDir): array
    {
        $process = new Process(
            [\PHP_BINARY, \dirname(__DIR__, 3) . '/vendor/bin/psalm', '-c', 'psalm.xml', '--threads=1', '--no-progress', '--output-format=json', '--find-dead-code'],
            $fixtureDir,
        );
        $process->setTimeout(300);
        $process->run();

        $stdout = $process->getOutput();
        $this->assertSame(
            2,
            $process->getExitCode(),
            "Psalm must report the fixture's intentional dead-code controls.\nstdout:\n{$stdout}\nstderr:\n{$process->getErrorOutput()}",
        );
        $this->assertSame('', \trim($process->getErrorOutput()), 'Psalm emitted an unexpected stderr diagnostic.');

        $decoded = \json_decode($stdout, true);
        $this->assertIsArray($decoded, "Psalm did not return a JSON array.\nstdout:\n{$stdout}");

        $findings = [];
        foreach ($decoded as $finding) {
            if (\is_array($finding) && isset($finding['type'], $finding['message'], $finding['snippet'])) {
                $findings[] = [
                    'type' => (string) $finding['type'],
                    'message' => (string) $finding['message'],
                    'snippet' => (string) $finding['snippet'],
                ];
            }
        }

        return $findings;
    }
}
