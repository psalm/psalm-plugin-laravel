<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\References;

use Illuminate\Bus\Queueable as BusQueueable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Container\ContextualAttribute;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Seeder;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Bus\Dispatchable as BusDispatchable;
use Illuminate\Foundation\Events\Dispatchable as EventsDispatchable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Support\Providers\EventServiceProvider;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Notification;
use Illuminate\Routing\Controller;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Component;
use PhpParser\Node;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Blade\ComponentViewRegistry;
use Psalm\LaravelPlugin\Blade\ReadSetResolver;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelFactoryMethodTypeProvider;
use Psalm\LaravelPlugin\Handlers\Eloquent\RelationMethodParser;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\EloquentModelMethods;
use Psalm\LaravelPlugin\Handlers\Views\ComponentRenderData;
use Psalm\LaravelPlugin\Internal\Arg;
use Psalm\LaravelPlugin\Internal\Ast\ClassMethodResolver;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Storage\AttributeStorage;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\MethodStorage;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Records narrowly-proven Laravel calls that Psalm cannot observe syntactically.
 *
 * Laravel resolves concrete controllers and commands through the container. Their public
 * controller actions, invokable methods, and command handles therefore provide evidence for
 * single, concrete class-typed method parameters; the owning class is also constructed by the
 * container. Eloquent's metadata parser provides a separate proof for relationship methods,
 * which Laravel dispatches through property access and eager-loading magic.
 *
 * The edges of a class are recorded when Psalm analyses its file: Psalm drops the edges of a file before that, and
 * merges the new ones from the analysis workers. A class that Psalm only scans (`<extraFiles>`, a run on some paths)
 * keeps the edges recorded before the analysis. The constructor of a class that the code asks the container for
 * (`app(X::class)`, `$app->make()`) is an edge from that call, see {@see self::recordContainerResolution()}. The handler
 * never boots Laravel's container, and queries it only through `Factory::resolveFactoryName()`, for the factory of a
 * model. It writes through Codebase's reference API ({@see Codebase::addReferenceToFunctionLike()}), and through the
 * file reference provider for the parameter uses, which that API lacks.
 *
 * Unconditional controller and command roots need Illuminate's base class: an arbitrary
 * non-Illuminate route class is not treated as dispatched without a statically proven route
 * registration, because doing so would broadly hide genuine dead-code findings. Registrations Psalm cannot see
 * are read from the source: in every analyzed file a `Fully\Qualified\Class@method` string literal and a string
 * naming a public method of `X` inside `->group()` after `controller(X::class)`, and in the file of an
 * `EventServiceProvider` the class-name strings and `$listen` (edges from that provider). `Event::listen(X::class, Y::class)`
 * is read too, `listen()` on an injected dispatcher is not. Every other
 * convention is a class-conditional edge (alive class => hook) from {@see self::RULES} or from a
 * derived method name, so an unreferenced class stays dead. Migrations and seeders are the exception:
 * Laravel finds them by name (`db:seed --class` takes any seeder), so the file that declares them uses them.
 *
 * Do not declare the hooks in stubs of the framework parents instead: valid hooks with injected parameters
 * become `MethodSignatureMismatch`, `MissingOverrideAttribute` suggests an attribute that is a PHP fatal, and
 * dead classes get rooted.
 *
 * Laravel passes the route parameters of a controller action by position, so an unread one counts as used when a later
 * one follows it, and an unread form request does too: resolving it validates and authorizes.
 *
 * Accepted gaps: a trailing unread model or enum parameter of an action stays reported, though its implicit binding
 * answers 404. A parameter that no route parameter fills counts as a route parameter. The actions of a controller that
 * neither extends Illuminate's Controller nor is named `*Controller` are not covered.
 * A subscriber that is alive but not registered is not reported, neither are the `send()` and the
 * constructor of an alive class that is no channel but has a second `send()` parameter `$notification`, a class that
 * only a string outside an `EventServiceProvider` registers stays an UnusedClass, and the constructor of the other
 * class in `[Other::class, 'x']` and a handler named by `self::class . '@x'` stay reported. What only an unused Blade
 * component uses is not reported either: Psalm reaches every component through the abstract `Component::render()`.
 * Also reported are a view composer whose `compose()` parameter is not named `$view`, a notification channel whose
 * `send()` does not name its second parameter `$notification`, the `send()` that an interface of the application
 * declares for its channels, a policy found only through `Gate::guessPolicyNamesUsing()`, the methods of a
 * policy that is not named `...\Policies\...Policy`, and non-resource actions of a controller
 * that does not extend Illuminate's base class when they are named only through
 * `group(['controller' => X::class])`, `group('file.php')`, a route namespace prefix, or a dynamic string. So is the
 * constructor of a class that `App::make()` gets in a variable, or that the container gets as a template
 * `class-string<T>`, and a constructor that a child class overrides when the parent calls `app(static::class)`:
 * Psalm does not link it to that of the parent, for `new static()` neither. So is a method that a Testbench
 * attribute (`#[DefineEnvironment]`) names by a constant, and the constructor of an event that a model lists in a
 * `$dispatchesEvents` set by a trait or at runtime, or names by a constant or a string. A model that Psalm only
 * scans records no event edge. The factory of a model that nothing uses is not reported, as its policy is not: Psalm
 * can reach such a model through vendor traits.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1419
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1779
 * @internal
 */
final class IndirectMethodReferenceHandler implements AfterCodebasePopulatedInterface, AfterFileAnalysisInterface, MethodReturnTypeProviderInterface
{
    /**
     * Convention rules, applied in order for every class that extends or implements the key, or whose
     * predicate holds when the key is no class name (see recordConventionReferences()). `entries`: public
     * method => [Laravel uses its return value, Laravel injects its parameters]; the first flag is also
     * true where a discarded return value is idiomatic (`build()` returns `$this`).
     * `hooks`/`properties`: what Laravel reads off the object itself. `selfHooks`: hooks the parent calls
     * on `$this`, so a protected one works too. `container`: the container builds the class, so its
     * constructor and autowired dependencies are alive. A `__construct` entry injects nothing: the `new`
     * sits in Laravel or in code Laravel calls unseen. Each name is verified against vendor: Pipeline::carry(),
     * CallQueuedHandler, Queue::createObjectPayload(), Bus\UniqueLock/DebounceLock,
     * Events\Dispatcher, Foundation\Exceptions\Handler, ManagesEvents, SqsQueue,
     * ReadsClassAttributes::getAttributeValue(), Migrator::runMethod(), Seeder::__invoke(),
     * Application::bootProvider(), Application::register(), FormRequest, Mailable and NotificationSender.
     */
    private const RULES = [
        'invokable' => ['entries' => ['__invoke' => [true, true]], 'container' => true],
        // ResourceRegistrar::$resourceDefaults, for a controller without Illuminate's base class (the
        // `laravel/laravel` skeleton since 11).
        'resourceController' => [
            'entries' => [
                'index' => [true, true], 'create' => [true, true], 'store' => [true, true], 'show' => [true, true],
                'edit' => [true, true], 'update' => [true, true], 'destroy' => [true, true],
            ],
            'container' => true,
        ],
        'pipe' => ['entries' => ['handle' => [true, false], 'terminate' => [false, false]], 'container' => true],
        'queued' => [
            'entries' => ['handle' => [true, false], 'failed' => [false, false]],
            'hooks' => [
                'middleware', 'backoff', 'retryUntil', 'tries', 'displayName', 'viaConnection', 'viaQueue',
                'shouldQueue', 'debounceId', 'debounceVia', 'deduplicationId', 'messageGroup',
            ],
            'properties' => [
                'tries', 'maxExceptions', 'timeout', 'failOnTimeout', 'backoff', 'deleteWhenMissingModels',
                'shouldBeEncrypted',
            ],
        ],
        // Bus\Dispatcher, Events\Dispatcher and NotificationSender read these only for ShouldQueue.
        'shouldQueue' => ['properties' => ['connection', 'queue', 'delay']],
        // Events\Dispatcher::createClassCallable() builds the listener; `handle()` returning false stops the event.
        'listener' => ['entries' => ['handle' => [true, false]], 'properties' => ['afterCommit'], 'container' => true],
        // Laravel reads these only for ShouldBeUnique (PendingDispatch, Events\Dispatcher, Queue, CallQueuedHandler).
        'unique' => ['hooks' => ['uniqueId', 'uniqueVia', 'uniqueFor'], 'properties' => ['uniqueFor']],
        // Only a bus job goes through `Dispatcher::dispatchNow()`'s `Container::call()`; a queued
        // listener gets its event passed positionally by CallQueuedListener.
        'busJob' => ['entries' => ['handle' => [true, true]]],
        'dispatchable' => ['entries' => ['__construct' => [false, false]]],
        // `make:event` scaffolds broadcastOn() even without ShouldBroadcast.
        'event' => ['hooks' => ['broadcastOn']],
        // HasEvents::getObservableEvents(); Events\Dispatcher::createClassCallable() builds the observer.
        'observer' => [
            'hooks' => [
                'retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'restoring', 'restored',
                'replicating', 'trashed', 'deleting', 'deleted', 'forceDeleting', 'forceDeleted',
            ],
            'properties' => ['afterCommit'],
            'container' => true,
        ],
        // View::composer(): ManagesEvents::buildClassEventCallback() builds the class and passes the view; returning false stops the event.
        'viewComposer' => ['entries' => ['compose' => [true, false]], 'container' => true],
        // ChannelManager::createDriver() builds the class; NotificationSender::sendToNotifiable() passes what send() returns to NotificationSent.
        'notificationChannel' => ['entries' => ['send' => [true, false]], 'container' => true],
        // Events\Dispatcher::subscribe() builds the class and calls it; the handlers: recordConventionReferences().
        'subscriber' => ['hooks' => ['subscribe'], 'container' => true],
        // Foundation\Exceptions\Handler: only report() goes through `Container::call()`.
        \Throwable::class => ['entries' => ['render' => [true, false], 'report' => [true, true], 'context' => [true, false]]],
        // Gate::resolvePolicy(); the abilities have no fixed names, see recordConventionReferences().
        'policy' => ['container' => true],
        // NotificationSender::queueNotification()
        'queuedNotification' => ['hooks' => ['viaConnections', 'viaQueues']],

        // A concrete command is also rooted by recordContainerReferences(); this row covers an abstract one.
        Command::class => ['entries' => ['__construct' => [false, false], 'handle' => [true, true]]],
        // Migrator::resolvePath() runs `new $class`; the flag skips an abstract one, which is never built.
        Migration::class => ['hooks' => ['up', 'down'], 'container' => true],
        // SeedCommand::getSeeder() and Seeder::resolve() build it with the container.
        Seeder::class => ['entries' => ['run' => [true, true]], 'container' => true],
        ServiceProvider::class => [
            'entries' => ['__construct' => [false, false], 'boot' => [true, true], 'bootconsole' => [true, true]],
            'properties' => ['bindings', 'singletons'],
        ],
        // loadRoutes() runs `$this->app->call([$this, 'map'])` and discards the result.
        RouteServiceProvider::class => ['entries' => ['map' => [false, true]]],
        FormRequest::class => [
            'entries' => ['authorize' => [true, true], 'rules' => [true, true], 'after' => [true, true], 'validator' => [true, true]],
            'selfHooks' => ['withValidator'],
        ],
        Mailable::class => [
            'entries' => ['__construct' => [false, false], 'build' => [true, true]],
            'selfHooks' => ['envelope', 'content', 'attachments'],
        ],
        Notification::class => [
            'entries' => ['__construct' => [false, false]],
            'hooks' => ['via', 'shouldSend', 'broadcastAs', 'broadcastWith'],
        ],
        // BroadcastEvent, BroadcastManager::queue() and Events\Dispatcher::broadcastWhen().
        ShouldBroadcast::class => [
            'hooks' => ['broadcastAs', 'broadcastWith', 'broadcastQueue', 'broadcastWhen', 'broadcastConnections', 'shouldBroadcastNow'],
        ],
        // Illuminate\Filesystem\FilesystemAdapter finds these on the adapter with `method_exists()`.
        \League\Flysystem\FilesystemAdapter::class => ['hooks' => ['getUrl', 'getTemporaryUrl', 'temporaryUploadUrl']],
        // Component::resolve(); the members that the view reads: recordConventionReferences().
        Component::class => ['container' => true],
        // First-party packages, not dependencies of the plugin, hence strings. Most Fortify and Jetstream contracts
        // declare the method by `@method` only; the app binds its action and the container builds it.
        'Laravel\\Fortify\\Contracts\\CreatesNewUsers' => ['hooks' => ['create'], 'container' => true],
        'Laravel\\Fortify\\Contracts\\ResetsUserPasswords' => ['hooks' => ['reset'], 'container' => true],
        'Laravel\\Fortify\\Contracts\\UpdatesUserPasswords' => ['hooks' => ['update'], 'container' => true],
        'Laravel\\Fortify\\Contracts\\UpdatesUserProfileInformation' => ['hooks' => ['update'], 'container' => true],
        'Laravel\\Jetstream\\Contracts\\DeletesUsers' => ['hooks' => ['delete'], 'container' => true],
        // Scout's engines, observer and jobs call these on the model.
        'searchable' => ['hooks' => [
            'toSearchableArray', 'searchableAs', 'shouldBeSearchable', 'getScoutKey', 'getScoutKeyName', 'getScoutKeyType',
            'searchableUsing', 'makeSearchableUsing', 'wasSearchableBeforeUpdate', 'wasSearchableBeforeDelete', 'scoutMetadata',
            'searchIndexShouldBeUpdated',
        ]],
        // MCP: ServerContext builds the class, both methods go through `Container::call()`.
        'Laravel\\Mcp\\Server\\Primitive' => ['entries' => ['handle' => [true, true], 'shouldregister' => [true, true]], 'container' => true],
        // Laravel\Ai\Tools\ToolNameResolver reads name() through is_callable().
        'Laravel\\Ai\\Contracts\\Tool' => ['hooks' => ['name']],
    ];

    /** A test case of Testbench does not extend Laravel's. */
    private const TESTBENCH_TEST_CASE = 'orchestra\\testbench\\testcase';

    private const TESTBENCH_ATTRIBUTES = 'orchestra\\testbench\\attributes\\';

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        if ($codebase->find_unused_code === null) {
            return;
        }

        foreach ($codebase->classlike_storage_provider::getAll() as $storage) {
            $filePath = $storage->location?->file_path;
            if ($filePath !== null) {
                self::recordReferences($codebase, $storage, $filePath);
            }
        }
    }

    #[\Override]
    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        $codebase = $event->getCodebase();
        if ($codebase->find_unused_code === null) {
            return;
        }

        $file = $event->getFileStorage();
        foreach ($file->classlikes_in_file as $className) {
            $storage = ClassLineage::storage($codebase, $className);
            if ($storage instanceof ClassLikeStorage) {
                self::recordReferences($codebase, $storage, $file->file_path);
                self::recordDispatchedEvents($codebase, $storage, $event->getStmts());
                // Its `$subscribe` and `$listen` may name a class by a string, which Psalm does not read.
                if (isset($storage->parent_classes[\strtolower(EventServiceProvider::class)])) {
                    foreach ((new NodeFinder())->findInstanceOf($event->getStmts(), Node\Scalar\String_::class) as $string) {
                        $named = ClassLineage::storage($codebase, $string->value);
                        if ($named instanceof ClassLikeStorage) {
                            IndirectMethodReferenceRecorder::recordClass($codebase, new Context($storage->name), $named->name);
                        }
                    }
                    $start = ($storage->properties['listen'] ?? null)?->location?->raw_file_start;
                    $listen = (new NodeFinder())->findFirst($event->getStmts(), static fn(Node $node): bool => $node instanceof Node\PropertyItem && $node->name->getStartFilePos() === $start);
                    foreach ($listen instanceof Node\PropertyItem && $listen->default instanceof Node\Expr\Array_ ? $listen->default->items : [] as $listened) {
                        foreach ($listened->value instanceof Node\Expr\Array_ ? $listened->value->items : [] as $item) {
                            self::recordListener($codebase, new Context($storage->name), $file->file_path, $item->value);
                        }
                    }
                }
            }
        }

        self::recordRouteReferences($codebase, $event->getStmts(), $file->file_path);
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return FacadeMapProvider::getFacadeClasses(Dispatcher::class);
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $source = $event->getSource();
        if ($event->getMethodNameLowercase() === 'listen' && $source->getCodebase()->find_unused_code !== null) {
            self::recordListener($source->getCodebase(), $event->getContext(), $source->getFilePath(), Arg::byNameOrPosition($event->getCallArgs(), 1, 'listener')?->value);
        }

        return null;
    }

    /**
     * `app(X::class)`, `$app->make(X::class)` and the like: the calling code constructs what the container resolves.
     * Called by the return type providers of these calls, so Psalm runs it while it analyses the caller.
     *
     * @param Union $resolved the type of the resolved service
     */
    public static function recordContainerResolution(
        Codebase $codebase,
        Context $context,
        string $filePath,
        Union $resolved,
    ): void {
        if ($codebase->find_unused_code === null) {
            return;
        }

        foreach ($resolved->getAtomicTypes() as $atomic) {
            $constructor = $atomic instanceof TNamedObject ? self::containerConstructor($codebase, $atomic) : null;
            if ($constructor instanceof MethodIdentifier) {
                self::recordConstructorReference($codebase, self::callerOf($context, $filePath), $constructor);
            }
        }
    }

    /** @psalm-mutation-free */
    private static function callerOf(Context $context, string $filePath): Context|string
    {
        return ($context->calling_method_id ?? $context->calling_function_id ?? $context->self) === null ? $filePath : $context;
    }

    /** The dispatcher builds the listener and passes the event to handle(): no parameter of it is autowired. */
    private static function recordListener(Codebase $codebase, Context $context, string $filePath, ?Node\Expr $listener): void
    {
        $storage = ClassLineage::storage($codebase, self::fetchedClassName($listener) ?? '');
        if ($storage instanceof ClassLikeStorage && ($handle = self::publicMethod($codebase, $storage, 'handle')) instanceof MethodIdentifier) {
            IndirectMethodReferenceRecorder::record($codebase, self::callerOf($context, $filePath), $handle, true);
            self::recordContainerResolution($codebase, $context, $filePath, new Union([new TNamedObject($storage->name)]));
        }
    }

    /**
     * Route actions named by a string, which Psalm does not read as a reference.
     *
     * @param array<array-key, Node\Stmt> $stmts
     */
    private static function recordRouteReferences(Codebase $codebase, array $stmts, string $filePath): void
    {
        // Spares the traversal for the files that have neither a `\Class@method` string nor `controller()`.
        if (\preg_match('/\\\\\w+@[A-Za-z_]|(?:->|::)\s*controller\s*\(/i', $codebase->getFileContents($filePath)) !== 1) {
            return;
        }

        $finder = new NodeFinder();
        $nodes = $finder->find($stmts, static fn(Node $node): bool => $node instanceof Node\Scalar\String_
            || ($node instanceof Node\Expr\MethodCall
                && $node->name instanceof Node\Identifier
                && $node->name->toLowerString() === 'group'));

        foreach ($nodes as $node) {
            if ($node instanceof Node\Scalar\String_) {
                $identifier = '[A-Za-z_\x80-\xff][\w\x80-\xff]*';
                if (\preg_match("/^\\\\?((?:{$identifier}\\\\)+{$identifier})@({$identifier})$/D", $node->value, $matches) === 1) {
                    self::recordRouteAction($codebase, $filePath, $matches[1], $matches[2]);
                }
            } elseif ($node instanceof Node\Expr\MethodCall) {
                $controller = self::groupController($node);
                if ($controller === null) {
                    continue;
                }

                foreach ($finder->findInstanceOf($node->args, Node\Scalar\String_::class) as $action) {
                    self::recordRouteAction($codebase, $filePath, $controller, $action->value);
                }
            }
        }
    }

    /**
     * The `X` of the nearest `controller(X::class)` in the receiver chain of a `->group()` call.
     */
    private static function groupController(Node\Expr\MethodCall $group): ?string
    {
        $call = $group->var;
        while ($call instanceof Node\Expr\MethodCall || $call instanceof Node\Expr\StaticCall) {
            if ($call->name instanceof Node\Identifier && $call->name->toLowerString() === 'controller') {
                $argument = $call->args[0] ?? null;
                return self::fetchedClassName($argument instanceof Node\Arg ? $argument->value : null);
            }

            $call = $call instanceof Node\Expr\MethodCall ? $call->var : null;
        }

        return null;
    }

    private static function fetchedClassName(?Node\Expr $value): ?string
    {
        return $value instanceof Node\Expr\ClassConstFetch && $value->class instanceof Node\Name
            && $value->name instanceof Node\Identifier && $value->name->toLowerString() === 'class'
            ? (string) ($value->class->getAttribute('resolvedName') ?? $value->class->toString()) : null;
    }

    /**
     * `HasEvents::fireCustomModelEvent()` runs `new $this->dispatchesEvents[$event]($this)`. The map is read from
     * source, as Psalm infers no default for a docblocked property. Only the model's own declaration counts: a
     * parent model records its own.
     *
     * @param array<array-key, Node\Stmt> $stmts
     */
    private static function recordDispatchedEvents(Codebase $codebase, ClassLikeStorage $storage, array $stmts): void
    {
        $property = $storage->properties['dispatchesEvents'] ?? null;
        if ($property === null || !isset($storage->parent_classes[\strtolower(Model::class)])) {
            return;
        }

        $finder = new NodeFinder();
        $map = $finder->find($stmts, static fn(Node $node): bool => $node instanceof Node\PropertyItem
            && $node->name->getStartFilePos() === $property->location?->raw_file_start);

        // Laravel passes the model only, so nothing is autowired.
        foreach ($finder->findInstanceOf($map, Node\Name::class) as $event) {
            $class = (string) ($event->getAttribute('resolvedName') ?? $event->toString());
            $constructor = self::containerConstructor($codebase, new TNamedObject($class));
            if ($constructor instanceof MethodIdentifier) {
                IndirectMethodReferenceRecorder::record($codebase, new Context($storage->name), $constructor, false);
            }
        }
    }

    /**
     * The route file runs outside any class, so the edges are sourced at the file. An unknown class or a method
     * that is not public records nothing: Laravel cannot dispatch it.
     */
    private static function recordRouteAction(Codebase $codebase, string $filePath, string $class, string $method): void
    {
        $storage = ClassLineage::storage($codebase, $class);
        if (!$storage instanceof ClassLikeStorage) {
            return;
        }

        $action = self::publicMethod($codebase, $storage, $method);
        if (!$action instanceof MethodIdentifier) {
            return;
        }

        IndirectMethodReferenceRecorder::record($codebase, $filePath, $action, true);
        IndirectMethodReferenceRecorder::recordClass($codebase, $filePath, $storage->name);

        self::recordInjectedConstructors($codebase, $filePath, $codebase->methods->getStorage($action));

        $constructor = self::publicMethod($codebase, $storage, '__construct');
        if ($constructor instanceof MethodIdentifier) {
            self::recordConstructorReference($codebase, $filePath, $constructor);
        }
    }

    private static function recordReferences(Codebase $codebase, ClassLikeStorage $storage, string $filePath): void
    {
        if (!$storage->user_defined || $storage->is_interface || $storage->is_trait) {
            return;
        }

        // Laravel instantiates only a concrete class, but it calls the hooks an abstract one declares.
        $framework = $storage->abstract ? null : self::entrypointFramework($storage);
        if ($framework !== null) {
            self::recordContainerReferences($codebase, $storage, $framework, $filePath);
        }

        // Laravel finds these by name (`Migrator::resolvePath()`, `db:seed --class`), so their absence from the code
        // proves nothing. An edge, not a suppression: what only up()/down()/run() uses stays alive with them.
        if (!$storage->abstract
            && (isset($storage->parent_classes[\strtolower(Migration::class)])
                || isset($storage->parent_classes[\strtolower(Seeder::class)]))
        ) {
            IndirectMethodReferenceRecorder::recordClass($codebase, $filePath, $storage->name);
        }

        self::recordConventionReferences($codebase, $storage, $filePath);
        self::recordRelationReferences($codebase, $storage, $filePath);
    }

    /**
     * @return 'controller'|'command'|null
     * @psalm-mutation-free
     */
    private static function entrypointFramework(ClassLikeStorage $storage): ?string
    {
        $parents = $storage->parent_classes;
        if (isset($parents[\strtolower(Controller::class)])) {
            return 'controller';
        }

        if (isset($parents[\strtolower(Command::class)])) {
            return 'command';
        }

        return null;
    }

    /**
     * @param 'controller'|'command' $framework
     */
    private static function recordContainerReferences(
        Codebase $codebase,
        ClassLikeStorage $storage,
        string $framework,
        string $filePath,
    ): void {
        $hasEntrypoint = false;
        foreach (self::declaredAndInheritedMethods($codebase, $storage) as $method) {
            // Do not treat framework plumbing (callAction/middleware, etc.) as route actions;
            // application-declared inherited and trait methods remain eligible below.
            if ($framework === 'controller'
                && \strtolower($method['declaring']->fq_class_name) === \strtolower(Controller::class)
            ) {
                continue;
            }

            if (!self::isEntrypointMethod($method['name'], $method['storage'], $framework, $method['visibility'])) {
                continue;
            }

            $hasEntrypoint = true;
            // Psalm consolidates calls against the declaring ID (a trait method keeps its
            // trait declaration even though its appearing ID is the consuming class).
            IndirectMethodReferenceRecorder::record($codebase, $filePath, $method['declaring'], true);

            self::recordInjectedConstructors($codebase, $filePath, $method['storage']);
        }

        // A concrete class is constructed only as part of a discoverable entrypoint.
        $constructor = self::publicMethod($codebase, $storage, '__construct');
        if ($constructor instanceof \Psalm\Internal\MethodIdentifier && $hasEntrypoint) {
            self::recordConstructorReference($codebase, $filePath, $constructor);
        }
    }

    /**
     * Laravel calls these methods by convention, so Psalm sees no caller. Each edge is sourced at the
     * class, never at an entry method: a method-sourced edge would need the (equally unseen) entry
     * method to be alive first, and a class-sourced one still lets an unreferenced class stay dead.
     * Not a suppression, which adds no edge and leaves the method's private dependencies reported, and
     * not `MethodStorage::$public_api`, which also roots the methods of dead classes.
     */
    private static function recordConventionReferences(Codebase $codebase, ClassLikeStorage $storage, string $filePath): void
    {
        $class = new Context($storage->name);
        $ancestors = $storage->parent_classes + $storage->class_implements;
        $isModel = isset($ancestors[\strtolower(Model::class)]);
        $isNotification = isset($ancestors[\strtolower(Notification::class)]);
        // A policy has no base class: the name that Laravel guesses is all that tells it apart.
        $isPolicy = \preg_match('/(?:^|\\\\)Policies\\\\(?:.+\\\\)?\w*Policy$/D', $storage->name) === 1;

        // Laravel finds both by the model's name.
        foreach ($isModel ? [self::discoveredPolicy($codebase, $storage->name), ModelFactoryMethodTypeProvider::factoryOf($codebase, $storage)] : [] as $found) {
            if ($found !== null) {
                IndirectMethodReferenceRecorder::recordClass($codebase, $class, $found);
            }
        }

        $traits = $storage->used_traits;
        foreach ($storage->parent_classes as $parent) {
            $traits += ClassLineage::storage($codebase, $parent)->used_traits ?? [];
        }

        // A trait of a trait counts too, as for `class_uses_recursive()`.
        $pending = $traits;
        while ($pending !== []) {
            $trait = \array_pop($pending);
            $pending += \array_diff_key(ClassLineage::storage($codebase, $trait)->used_traits ?? [], $traits);
            $traits += $pending;
        }

        $dispatchableJob = isset($traits[\strtolower(BusDispatchable::class)]);
        $event = isset($traits[\strtolower(EventsDispatchable::class)]);

        $methods = [];
        $protected = [];
        $isIlluminateController = isset($storage->parent_classes[\strtolower(Controller::class)]);
        $hasControllerSuffix = \str_ends_with($storage->name, 'Controller');
        foreach (self::declaredAndInheritedMethods($codebase, $storage) as $method) {
            $isPublic = $method['visibility'] === ClassLikeAnalyzer::VISIBILITY_PUBLIC;

            if (($isIlluminateController || $hasControllerSuffix)
                && self::isEntrypointMethod($method['name'], $method['storage'], 'controller', $method['visibility'])
            ) {
                self::recordActionParamUses($codebase, $method['declaring'], $method['storage'], $storage->name, $filePath);
            }

            // Names Laravel derives (an attribute, a scope, a trait, a channel, an ability); RULES holds the fixed ones.
            if (($isModel && $method['visibility'] !== ClassLikeAnalyzer::VISIBILITY_PRIVATE
                    && EloquentModelMethods::isConventionHook($method['name'], $method['storage'], $method['appearing'], $method['declaring']))
                || ($isNotification && $isPublic && \preg_match('/^to./', $method['name']) === 1)
                || ($isPolicy && $isPublic)
            ) {
                IndirectMethodReferenceRecorder::record($codebase, $class, $method['declaring'], true);
                // The Gate passes the user first, by position, and lets a guest in if that parameter accepts null (a null
                // default too), so a sole non-null one stays reported: without it the Gate behaves the same.
                // A sole `mixed` one stays reported too, although it lets guests in: Psalm does not mark it nullable.
                $params = $method['storage']->params;
                if ($isPolicy && $method['name'] !== '__construct' && (isset($params[1]) || ($params[0]->is_nullable ?? false))) {
                    IndirectMethodReferenceRecorder::recordParamUse($codebase, $method['declaring'], 0, $storage->name, $filePath);
                }

                // Psalm reports an interface declaration apart from the hook that implements it.
                // Not an overridden parent method: Laravel runs only the override.
                foreach ($storage->overridden_method_ids[$method['name']] ?? [] as $overridden) {
                    if (isset($storage->class_implements[\strtolower($overridden->fq_class_name)])) {
                        IndirectMethodReferenceRecorder::record($codebase, $class, $overridden, true);
                    }
                }
            }

            // Entry points must be public, static ones included: PHP calls them through an instance too.
            // Only `Dispatchable::dispatch()` runs `new static()` in the class's own scope.
            if ($isPublic || ($method['name'] === '__construct' && ($dispatchableJob || $event))) {
                $methods[$method['name']] = $method;
            } elseif ($method['visibility'] === ClassLikeAnalyzer::VISIBILITY_PROTECTED) {
                $protected[$method['name']] = $method;
            }
        }

        $isTestbench = isset($ancestors[self::TESTBENCH_TEST_CASE]);
        if ($isTestbench || isset($ancestors[\strtolower(LaravelTestCase::class)])) {
            $hooks = self::traitTestHooks($codebase, $traits, !$isTestbench);
            if ($isTestbench) {
                $hooks += self::testbenchAttributeHooks($codebase, $storage, $methods);
            }

            // Called on $this by the framework's class, which discards the result.
            foreach (\array_intersect_key($methods + $protected, $hooks) as $method) {
                IndirectMethodReferenceRecorder::record($codebase, $class, $method['declaring'], false);
            }
        }

        $active = [
            'invokable' => isset($methods['__invoke']),
            'resourceController' => $hasControllerSuffix && !$isIlluminateController,
            // A native `Closure` on `$next` is all that tells a pipe from any other class with a
            // public handle(); a docblock does not count.
            'pipe' => isset($methods['handle'])
                && \strtolower(self::nativeClass($methods['handle']['storage']->params[1] ?? null) ?? '') === 'closure',
            // A listener has no base class: the parameter name in every `make:listener` stub tells it apart.
            'listener' => ($methods['handle']['storage']->params[0]->name ?? null) === 'event',
            // Both dispatch() traits run `new static()`, but an event has no job `handle()`.
            'dispatchable' => $dispatchableJob || $event,
            'event' => $event,
            'busJob' => $dispatchableJob || isset($traits[\strtolower(BusQueueable::class)]),
            // An observer has no base class: the `make:observer` name is all that tells it apart.
            'observer' => \str_ends_with($storage->name, 'Observer'),
            // The `$view` parameter every composer is documented with tells it apart.
            'viewComposer' => ($methods['compose']['storage']->params[0]->name ?? null) === 'view',
            // No base class: the parameter name of the documented signature tells it apart.
            'notificationChannel' => ($methods['send']['storage']->params[1]->name ?? null) === 'notification',
            // The usual names of the dispatcher parameter, or the class name for a `subscribe()` that takes none.
            'subscriber' => isset($methods['subscribe']) && (\str_ends_with($storage->name, 'Subscriber')
                || \in_array($methods['subscribe']['storage']->params[0]->name ?? null, ['events', 'dispatcher'], true)),
            'searchable' => isset($traits[\strtolower('Laravel\\Scout\\Searchable')]),
            'policy' => $isPolicy,
        ];
        $shouldQueue = ClassLineage::isA($codebase, $storage->name, ShouldQueue::class);
        $active['shouldQueue'] = $shouldQueue;
        $active['queued'] = $active['busJob'] || $shouldQueue;
        $active['queuedNotification'] = $isNotification && $shouldQueue;
        $active['unique'] = $active['queued'] && ClassLineage::isA($codebase, $storage->name, ShouldBeUnique::class);

        // Component::data() hands the public members to the view: all of them count when it is not known what that reads.
        if (!$storage->abstract && isset($ancestors[\strtolower(Component::class)])) {
            $view = ComponentViewRegistry::viewNameFor($storage->name);
            $reads = $view === null ? null : ReadSetResolver::reads($view);
            foreach (ComponentRenderData::membersReadBy($codebase, $storage, $reads) as $member) {
                IndirectMethodReferenceRecorder::record($codebase, $class, $member, true);
            }
        }

        // `[self::class, 'onSaved']` or a returned `event => 'onSaved'` map: any name in subscribe() counts.
        if ($active['subscriber']) {
            $body = ClassMethodResolver::resolve($codebase, $methods['subscribe']['declaring'])['classMethod']->stmts ?? [];
            foreach ((new NodeFinder())->findInstanceOf($body, Node\Scalar\String_::class) as $name) {
                $handler = $methods[\strtolower($name->value)] ?? null;
                if ($handler !== null) {
                    IndirectMethodReferenceRecorder::record($codebase, $class, $handler['declaring'], true);
                }
            }
        }

        foreach (self::RULES as $rule => $config) {
            if (!($active[$rule] ?? isset($ancestors[\strtolower($rule)]))) {
                continue;
            }

            $entries = $config['entries'] ?? [];
            foreach ($config['hooks'] ?? [] as $hook) {
                $entries[\strtolower($hook)] = [true, false];
            }

            foreach ($entries as $name => [$returnUsed, $injected]) {
                if (isset($methods[$name])) {
                    IndirectMethodReferenceRecorder::record($codebase, $class, $methods[$name]['declaring'], $returnUsed);
                    if ($injected) {
                        self::recordInjectedConstructors($codebase, $class, $methods[$name]['storage']);
                    }
                }
            }

            foreach ($config['selfHooks'] ?? [] as $hook) {
                $name = \strtolower($hook);
                $method = $methods[$name] ?? $protected[$name] ?? null;
                if ($method !== null) {
                    IndirectMethodReferenceRecorder::record($codebase, $class, $method['declaring'], true);
                }
            }

            // Read from outside the class (`isset($job->tries)`), so public non-static only. The edge
            // targets the declaring class's node, the one Psalm checks for unused properties.
            foreach ($config['properties'] ?? [] as $name) {
                $declaring = ClassLineage::storage($codebase, $storage->declaring_property_ids[$name] ?? '');
                $property = $declaring->properties[$name] ?? null;
                if ($declaring instanceof \Psalm\Storage\ClassLikeStorage && $property !== null
                    && $property->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC && !$property->is_static
                ) {
                    IndirectMethodReferenceRecorder::record($codebase, $class, [$declaring->name, $name], false);
                }
            }

            // The container needs a public constructor; `dispatch()`'s `new static()` does not (see RULES).
            if (($config['container'] ?? false) && !$storage->abstract
                && ($methods['__construct']['visibility'] ?? null) === ClassLikeAnalyzer::VISIBILITY_PUBLIC
            ) {
                self::recordConstructorReference($codebase, $class, $methods['__construct']['declaring']);
            }
        }
    }

    /**
     * What `setUpTraits()` calls for each trait of a test case.
     * Traits that Testbench skips (`setUpTheTestEnvironmentTraitToBeIgnored()`) and test cases with only `#[UnitTest]`
     * tests count too.
     *
     * @param array<string, string> $traits
     * @param bool $readAttributes Laravel reads `#[SetUp]` and `#[TearDown]`, Testbench does not
     * @return array<string, true> lowercase method names
     * @psalm-mutation-free
     */
    private static function traitTestHooks(Codebase $codebase, array $traits, bool $readAttributes): array
    {
        $hooks = [];
        foreach ($traits as $trait) {
            $storage = ClassLineage::storage($codebase, $trait);
            if (!$storage instanceof ClassLikeStorage) {
                continue;
            }

            $basename = \strtolower(\substr((string) \strrchr('\\' . $storage->name, '\\'), 1));
            $hooks['setup' . $basename] = true;
            $hooks['teardown' . $basename] = true;

            foreach ($readAttributes ? self::declaredAndInheritedMethods($codebase, $storage) : [] as $method) {
                foreach ($method['storage']->attributes as $attribute) {
                    if (\preg_match('/^Illuminate\\\\Foundation\\\\Testing\\\\Attributes\\\\(?:SetUp|TearDown)$/Di', $attribute->fq_class_name) === 1) {
                        $hooks[$method['name']] = true;
                    }
                }
            }
        }

        return $hooks;
    }

    /**
     * The methods that Testbench's `Define*` attributes name, on the test methods and on the class or its parents.
     * An attribute on a public method that is no test counts too.
     *
     * @param array<string, array{storage: MethodStorage, ...}> $methods
     * @return array<string, true> lowercase method names
     * @psalm-mutation-free
     */
    private static function testbenchAttributeHooks(Codebase $codebase, ClassLikeStorage $storage, array $methods): array
    {
        $hooks = [];
        foreach ([$storage->name, ...\array_values($storage->parent_classes)] as $class) {
            foreach (ClassLineage::storage($codebase, $class)->attributes ?? [] as $attribute) {
                // The two others do not target a class: Testbench skips them there.
                $hooks[self::testbenchAttributeHook($attribute, ['defineenvironment'])] = true;
            }
        }

        foreach ($methods as $method) {
            foreach ($method['storage']->attributes as $attribute) {
                $hooks[self::testbenchAttributeHook($attribute, ['defineenvironment', 'definedatabase', 'defineroute'])] = true;
            }
        }

        return $hooks;
    }

    /**
     * @param list<string> $names the attributes that apply, besides `Define`
     * @return string empty when the attribute names no method
     * @psalm-pure
     */
    private static function testbenchAttributeHook(AttributeStorage $attribute, array $names): string
    {
        $name = \strtolower($attribute->fq_class_name);
        if ($name === self::TESTBENCH_ATTRIBUTES . 'define') {
            return \in_array(self::literalArgument($attribute, 'group', 0), ['env', 'db', 'route'], true)
                ? self::literalArgument($attribute, 'method', 1)
                : '';
        }

        foreach ($names as $known) {
            if ($name === self::TESTBENCH_ATTRIBUTES . $known) {
                return self::literalArgument($attribute, 'method', 0);
            }
        }

        return '';
    }

    /**
     * @return string lowercase, empty when the argument is no string literal
     * @psalm-pure
     */
    private static function literalArgument(AttributeStorage $attribute, string $name, int $position): string
    {
        foreach ($attribute->args as $index => $argument) {
            if ($argument->name === $name || ($argument->name === null && $index === $position)) {
                return $argument->type instanceof Union && $argument->type->isSingleStringLiteral()
                    ? \strtolower($argument->type->getSingleStringLiteral()->value)
                    : '';
            }
        }

        return '';
    }

    /**
     * The policy that Gate::guessPolicyName() finds for a model: the first class that exists.
     *
     * @psalm-mutation-free
     */
    private static function discoveredPolicy(Codebase $codebase, string $model): ?string
    {
        $segments = \explode('\\', $model);
        $policy = '\\' . \array_pop($segments) . 'Policy';
        $namespace = \implode('\\', $segments);

        $candidates = [];
        if (\str_contains($namespace, '\\Models\\')) {
            $candidates[] = \str_replace('\\Models\\', '\\Models\\Policies\\', $namespace) . $policy;
            $candidates[] = \str_replace('\\Models\\', '\\Policies\\', $namespace) . $policy;
        }

        for (; $segments !== []; \array_pop($segments)) {
            $candidates[] = \implode('\\', $segments) . '\\Policies' . $policy;
        }

        foreach ($candidates as $candidate) {
            $storage = ClassLineage::storage($codebase, $candidate);
            if ($storage instanceof ClassLikeStorage && !$storage->is_interface && !$storage->is_trait) {
                return $storage->name;
            }
        }

        return null;
    }

    private static function recordInjectedConstructors(
        Codebase $codebase,
        Context|string $caller,
        MethodStorage $method,
    ): void {
        foreach ($method->params as $parameter) {
            $constructor = self::injectedConstructor($codebase, $parameter);
            if ($constructor instanceof MethodIdentifier) {
                self::recordConstructorReference($codebase, $caller, $constructor);
            }
        }
    }

    /**
     * The one class of a native parameter type, as `Reflector::getParameterClassName()` reads it: null for a
     * builtin, union or missing type.
     *
     * @psalm-mutation-free
     */
    private static function nativeClass(?FunctionLikeParameter $parameter): ?string
    {
        // A native `?X` is X|null.
        $atomics = \array_filter(
            $parameter?->signature_type?->getAtomicTypes() ?? [],
            static fn(\Psalm\Type\Atomic $atomic): bool => !$atomic instanceof TNull,
        );
        $atomic = \reset($atomics);

        return \count($atomics) === 1 && $atomic instanceof TNamedObject ? $atomic->value : null;
    }

    /**
     * `ControllerDispatcher` calls the action with `array_values()` of the parameters, so removing a route parameter
     * shifts the later ones. The container makes any other class, which takes no position of the URL.
     * Laravel resolves a parameter with a contextual attribute (`#[CurrentUser]`) from the attribute, so it takes no
     * route value. Laravel passes null for a form request with a default value.
     */
    private static function recordActionParamUses(
        Codebase $codebase,
        MethodIdentifier $method,
        MethodStorage $methodStorage,
        string $class,
        string $filePath,
    ): void {
        $hasLaterRouteParam = false;
        foreach (\array_reverse($methodStorage->params, true) as $offset => $parameter) {
            foreach ($parameter->attributes as $attribute) {
                if (ClassLineage::isA($codebase, $attribute->fq_class_name, ContextualAttribute::class)) {
                    continue 2;
                }
            }

            $type = self::nativeClass($parameter);
            $typeStorage = $type === null ? null : ClassLineage::storage($codebase, $type);
            $isRouteParam = $type === null
                || ($typeStorage->is_enum ?? false)
                || ClassLineage::isA($codebase, $type, UrlRoutable::class);
            $isFormRequest = !$parameter->is_optional
                && isset($typeStorage?->parent_classes[\strtolower(FormRequest::class)]);

            if (($isRouteParam && $hasLaterRouteParam) || $isFormRequest) {
                IndirectMethodReferenceRecorder::recordParamUse($codebase, $method, $offset, $class, $filePath);
            }

            $hasLaterRouteParam = $hasLaterRouteParam || $isRouteParam;
        }
    }

    /**
     * Controller public methods are route-action candidates because Laravel routes are configured
     * outside Psalm's type graph. Command methods are intentionally restricted to handle(); this
     * keeps public command helpers from becoming false evidence.
     *
     * @param 'controller'|'command' $framework
     * @psalm-mutation-free
     */
    private static function isEntrypointMethod(
        string $methodName,
        MethodStorage $method,
        string $framework,
        int $visibility,
    ): bool {
        if ($visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC || $method->is_static) {
            return false;
        }

        $methodName = \strtolower($methodName);

        return $framework === 'command'
            ? $methodName === 'handle'
            : $methodName === '__invoke' || $methodName !== '__construct';
    }

    /**
     * Resolves the constructor of the single concrete class a constructor-injectable parameter is
     * typed to, using Laravel's own reflection rules: it sees the native signature, not a
     * Psalm-only docblock type, so nullable, variadic, union, and intersection parameters are
     * deliberately ambiguous.
     *
     * @psalm-mutation-free
     */
    private static function injectedConstructor(Codebase $codebase, FunctionLikeParameter $parameter): ?MethodIdentifier
    {
        if ($parameter->is_nullable || $parameter->is_variadic) {
            return null;
        }

        $type = $parameter->signature_type;
        if (!$type instanceof Union || \count($type->getAtomicTypes()) !== 1) {
            return null;
        }

        $atomic = \array_values($type->getAtomicTypes())[0];
        if (!$atomic instanceof TNamedObject) {
            return null;
        }

        return self::containerConstructor($codebase, $atomic);
    }

    /**
     * The constructor the container calls to build a class. `static` in an abstract class stands for a concrete
     * child, which may inherit the constructor.
     *
     * @psalm-mutation-free
     */
    private static function containerConstructor(Codebase $codebase, TNamedObject $class): ?MethodIdentifier
    {
        $storage = ClassLineage::storage($codebase, $class->value);
        if (!$storage instanceof ClassLikeStorage || $storage->is_interface || ($storage->abstract && !$class->is_static)) {
            return null;
        }

        return self::publicMethod($codebase, $storage, '__construct');
    }

    /** @psalm-mutation-free */
    private static function publicMethod(
        Codebase $codebase,
        ClassLikeStorage $storage,
        string $methodName,
    ): ?MethodIdentifier {
        $methodId = $storage->declaring_method_ids[\strtolower($methodName)] ?? null;
        if (!$methodId instanceof MethodIdentifier) {
            return null;
        }

        try {
            $declaringStorage = $codebase->classlike_storage_provider->get($methodId->fq_class_name);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $method = $declaringStorage->methods[$methodId->method_name] ?? null;
        if (!$method instanceof MethodStorage || $method->visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
            return null;
        }

        return $methodId;
    }

    private static function recordRelationReferences(Codebase $codebase, ClassLikeStorage $storage, string $filePath): void
    {
        if (!isset($storage->parent_classes[\strtolower(Model::class)])) {
            return;
        }

        foreach (self::declaredAndInheritedMethods($codebase, $storage) as $method) {
            if ($method['visibility'] !== ClassLikeAnalyzer::VISIBILITY_PUBLIC
                || !self::isRelationMethod($codebase, $method['declaring'], $method['storage'])
            ) {
                continue;
            }

            // Relation dispatch is property/magic based, so there is no real calling method.
            // A file-member edge is the supported Psalm representation and avoids a bogus
            // relation::relation self-edge.
            IndirectMethodReferenceRecorder::record($codebase, $filePath, $method['declaring'], true);
        }
    }

    /**
     * Record a container construction and the native-signature dependencies of its constructor.
     * Laravel resolves constructor dependencies recursively, so stopping at the first edge would
     * leave valid nested autowired constructors reported as dead. The caller is that of the entry method, not
     * the method itself: a class that Psalm only scans may inherit it from a file that Psalm analyses later.
     *
     * @param array<string, bool> $seen
     */
    private static function recordConstructorReference(
        Codebase $codebase,
        Context|string $caller,
        MethodIdentifier $target,
        array &$seen = [],
    ): void {
        $targetKey = strtolower((string) $target);
        if (isset($seen[$targetKey])) {
            return;
        }

        $seen[$targetKey] = true;
        IndirectMethodReferenceRecorder::record($codebase, $caller, $target, false);

        try {
            $classStorage = $codebase->classlike_storage_provider->get($target->fq_class_name);
        } catch (\InvalidArgumentException) {
            return;
        }

        $constructorStorage = $classStorage->methods[$target->method_name] ?? null;
        if (!$constructorStorage instanceof MethodStorage) {
            return;
        }

        foreach ($constructorStorage->params as $parameter) {
            $dependency = self::injectedConstructor($codebase, $parameter);
            if ($dependency instanceof \Psalm\Internal\MethodIdentifier) {
                self::recordConstructorReference($codebase, $caller, $dependency, $seen);
            }
        }
    }

    /**
     * @return iterable<array{
     *     name: string,
     *     appearing: MethodIdentifier,
     *     declaring: MethodIdentifier,
     *     storage: MethodStorage,
     *     visibility: int,
     * }>
     * @psalm-mutation-free
     */
    private static function declaredAndInheritedMethods(Codebase $codebase, ClassLikeStorage $storage): iterable
    {
        foreach ($storage->appearing_method_ids as $name => $appearing) {
            $declaring = $storage->declaring_method_ids[$name] ?? null;
            if (!$declaring instanceof MethodIdentifier) {
                continue;
            }

            try {
                $declaringStorage = $codebase->classlike_storage_provider->get($declaring->fq_class_name);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $method = $declaringStorage->methods[$declaring->method_name] ?? null;
            if (!$method instanceof MethodStorage) {
                continue;
            }

            // A `use T { f as protected; }` adaptation is stored on the class that uses the trait,
            // which for an inherited method is the appearing class (the parent), not this one.
            $appearingStorage = $appearing->fq_class_name === $storage->name
                ? $storage
                : ClassLineage::storage($codebase, $appearing->fq_class_name);

            yield [
                'name' => $name,
                'appearing' => $appearing,
                'declaring' => $declaring,
                'storage' => $method,
                'visibility' => $appearingStorage->trait_visibility_map[$name] ?? $method->visibility,
            ];
        }
    }

    private static function isRelationMethod(
        Codebase $codebase,
        MethodIdentifier $declaring,
        MethodStorage $method,
    ): bool {
        $returnType = $method->return_type ?? $method->signature_return_type;
        if ($returnType instanceof Union) {
            foreach ($returnType->getAtomicTypes() as $atomic) {
                if ($atomic instanceof TNamedObject && ClassLineage::isA($codebase, $atomic->value, Relation::class)) {
                    return true;
                }
            }

            if (!$returnType->isMixed()) {
                return false;
            }
        }

        return RelationMethodParser::parse($codebase, $declaring->fq_class_name, $declaring->method_name) !== null;
    }

}
