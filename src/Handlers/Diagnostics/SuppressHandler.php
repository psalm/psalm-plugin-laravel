<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Diagnostics;

use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Plugin\EventHandler\AfterClassLikeVisitInterface;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterClassLikeVisitEvent;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\MethodStorage;
use Psalm\Storage\PropertyStorage;

final class SuppressHandler implements AfterClassLikeVisitInterface, AfterCodebasePopulatedInterface
{
    /** @var array<string, list<string>> */
    private const CLASS_LEVEL_BY_PARENT_CLASS = [
        // Livewire components are never constructed with arguments: typed properties are set in
        // mount() or restored from the snapshot. Volt components extend Livewire\Component, so this
        // entry covers them too. See psalm/psalm-plugin-laravel#2161.
        'MissingConstructor' => [
            'Livewire\Component',
        ],
        'PropertyNotSetInConstructor' => [
            'Illuminate\Console\Command',
            'Illuminate\Foundation\Http\FormRequest',
            'Illuminate\Mail\Mailable',
            'Illuminate\Notifications\Notification',
            'Illuminate\View\Component',
        ],
        'UnusedClass' => [
            'Illuminate\Console\Command',
            'Illuminate\Support\ServiceProvider',
            'Illuminate\View\Component',
        ],
    ];

    /** @var array<string, list<string>> */
    private const CLASS_LEVEL_BY_USED_TRAITS = [
        'PropertyNotSetInConstructor' => [
            'Illuminate\Queue\InteractsWithQueue',
        ],
    ];

    /**
     * Suppress class-level issues by FQCN.
     * Less flexible — use parent class or trait based checks when possible.
     *
     * @var array<string, list<string>>
     */
    private const CLASS_LEVEL_BY_FQCN = [
        'UnusedClass' => [
            'App\Console\Kernel',
            'App\Exceptions\Handler',
            'App\Http\Controllers\Controller',
            'App\Http\Kernel',
            'App\Http\Middleware\Authenticate',
            'App\Http\Middleware\TrustHosts',
        ],
    ];

    /** @var array<string, array<string, list<string>>> */
    private const PROPERTY_LEVEL_BY_PARENT_CLASS = [
        'NonInvariantDocblockPropertyType' => [
            'Illuminate\Console\Command' => ['description'],
            'Illuminate\Database\Eloquent\Model' => [
                'fillable',
                'guarded',
                'hidden',
                'casts',
                'appends',
                'touches',
                'with',
                'withCount',
                'connection',
                'table',
                'primaryKey',
                'keyType',
                'perPage',
                'incrementing',
                'timestamps',
                'dateFormat',
                'attributes',
                'dispatchesEvents',
                'observables',
            ],
            'Illuminate\View\Component' => ['componentName'],
        ],
    ];

    /**
     * Properties that Laravel populates through a framework-driven mechanism — a testing
     * lifecycle hook (setUp(), createApplication()), a trait lifecycle hook (setUpFaker()),
     * a parent constructor chain (ServiceProvider::__construct() assigning $this->app), or a
     * runtime entry point (Console\Command::run() assigning $this->input) — rather
     * than from the user subclass's own constructor. Listing them by the class the user
     * typically extends or composes; the entry is resolved to the actual declaring class
     * storage (trait or parent) at codebase-populated time.
     *
     * Marking a property as "initialized" on its declaring class storage is what Psalm itself
     * does for properties with a default value or promoted constructor params (see
     * ClassLikeNodeScanner / FunctionLikeNodeScanner). The PropertyNotSetInConstructor check
     * keys off `$declaring_class_storage->initialized_properties[$property_name]`, so writing
     * there cleanly skips the un-init check for every subclass without touching their
     * `$storage->suppressed_issues` — the user's own un-initialized properties still get
     * flagged. A property-level entry in PROPERTY_LEVEL_BY_PARENT_CLASS does NOT achieve this
     * because ClassAnalyzer's PropertyNotSetInConstructor report does not consult
     * `$property_storage->suppressed_issues`.
     *
     * @var array<string, list<string>>
     */
    private const FRAMEWORK_INITIALIZED_PROPERTIES_BY_FQCN = [
        // `app` and `callbackException` are declared in the
        // `Illuminate\Foundation\Testing\Concerns\InteractsWithTestCaseLifecycle` trait used by
        // TestCase. `traitsUsedByTest` is declared on TestCase itself and assigned inside
        // `createApplication()`. See psalm/psalm-plugin-laravel#912.
        'Illuminate\Foundation\Testing\TestCase' => [
            'app',
            'callbackException',
            'traitsUsedByTest',
        ],
        // `faker` is declared on the `WithFaker` trait and assigned by `setUpFaker()`, called from
        // the trait's `setUpFakerHelpers()` lifecycle hook. Any TestCase subclass that does
        // `use WithFaker;` trips the same false positive as the entries above. Resolving by trait
        // FQCN works because the trait's own ClassLikeStorage has `declaring_property_ids['faker']`
        // pointing back to itself (set during scanning), so the mutation lands on the trait
        // storage and propagates to every user class that composes it.
        'Illuminate\Foundation\Testing\WithFaker' => [
            'faker',
        ],
        // `$app` is declared on `Illuminate\Support\ServiceProvider` and assigned in its
        // `__construct($app)`. Subclasses that declare their own constructor and call
        // `parent::__construct($app)` (the documented pattern — packages routinely subclass
        // EventServiceProvider / AuthServiceProvider / RouteServiceProvider and add their own
        // constructor for runtime registration) get `PropertyNotSetInConstructor` because Psalm
        // does not trace `parent::__construct` through to parent-property assignments when
        // checking the child. Marking the property as initialized on the declaring class
        // storage skips the check for every subclass without touching their own un-initialized
        // property reports. See psalm/psalm-plugin-laravel#945.
        'Illuminate\Support\ServiceProvider' => [
            'app',
        ],
        // Assigned in UrlGenerator::__construct(). The plugin's UrlGenerator stub re-declares the
        // class, which hides that constructor body when a subclass calls parent::__construct()
        // (stub method bodies are not analyzed). Known gap: a subclass that skips
        // parent::__construct() is not reported either (UrlGeneratorSkippedParentConstructorKnownLimitation.phpt).
        'Illuminate\Routing\UrlGenerator' => [
            'request',
            'routes',
        ],
        // Assigned in Dispatcher::__construct(), hidden by the Events\Dispatcher stub the same way,
        // with the same gap (DispatcherSkippedParentConstructorKnownLimitation.phpt).
        // $queueResolver and $transactionManagerResolver are deliberately absent: only their
        // setters assign them, so the vendor declaration reports them too.
        'Illuminate\Events\Dispatcher' => [
            'container',
        ],
        // Set outside the subclass constructor: `laravel` by setLaravel(), `name` by the constructor or the
        // subclass default, `signature` by the subclass default or #[Signature], `aliases` is optional, and
        // `components`/`input`/`output` (declared on InteractsWithIO) by run(). With none of them left
        // uninitialised, Psalm's PropertyNotSetInConstructor check returns before it re-analyses the whole
        // Command/Symfony constructor chain for every command class (#2389). Symfony's private properties do
        // not appear on subclasses; `signals` is nullable docblock-only, which Psalm already skips.
        // Caveat: the three InteractsWithIO entries mark the trait, so a non-Command class composing it no
        // longer gets PropertyNotSetInConstructor for them (InteractsWithIOOutsideCommandKnownLimitation.phpt).
        'Illuminate\Console\Command' => [
            'laravel',
            'name',
            'signature',
            'aliases',
            'components',
            'input',
            'output',
        ],
    ];

    /** @var array<string, array<string, list<lowercase-string>>> */
    private const METHOD_LEVEL_BY_PARENT_CLASS = [
        'MissingReturnType' => [
            'Illuminate\Database\Migrations\Migration' => ['up', 'down'],
        ],
    ];

    /** @inheritDoc */
    #[\Override]
    public static function afterClassLikeVisit(AfterClassLikeVisitEvent $event): void
    {
        $classStorage = $event->getStorage();

        if (!$classStorage->user_defined) {
            return;
        }

        if ($classStorage->is_interface) {
            return;
        }

        foreach (self::CLASS_LEVEL_BY_FQCN as $issue => $classNames) {
            if (\in_array($classStorage->name, $classNames, true)) {
                self::suppress($issue, $classStorage);
            }
        }
    }

    /**
     * Hierarchy-based suppressions run after codebase population, when parent_classes is fully resolved.
     * This fixes the issue where AfterClassLikeVisit only has one level of parent hierarchy.
     */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $provider = $event->getCodebase()->classlike_storage_provider;

        foreach ($provider::getAll() as $classStorage) {
            if (!$classStorage->user_defined) {
                continue;
            }

            if ($classStorage->is_interface) {
                continue;
            }

            self::suppressByParentClass($classStorage);
            self::suppressByUsedTraits($classStorage);
        }

        self::markFrameworkInitializedProperties($provider);
    }

    /**
     * Mark framework-initialized properties as initialized on the class that declares them.
     *
     * `declaring_property_ids` is populated by Psalm's Populator after inheritance resolution,
     * so a property inherited via a trait points at the trait's storage and a property declared
     * on the parent class points at the parent. Writing `initialized_properties[$name] = true`
     * there is the same signal Psalm emits for properties with a default value, which the
     * PropertyNotSetInConstructor check honours without further configuration. The user's own
     * declared (and genuinely un-initialised) properties are unaffected.
     */
    private static function markFrameworkInitializedProperties(ClassLikeStorageProvider $provider): void
    {
        foreach (self::FRAMEWORK_INITIALIZED_PROPERTIES_BY_FQCN as $className => $propertyNames) {
            if (!$provider->has($className)) {
                continue;
            }

            $classStorage = $provider->get($className);

            foreach ($propertyNames as $propertyName) {
                $declaringClass = $classStorage->declaring_property_ids[$propertyName] ?? null;
                if ($declaringClass === null) {
                    continue;
                }

                if (!$provider->has($declaringClass)) {
                    continue;
                }

                self::markPropertyInitialized($provider->get($declaringClass), $propertyName);
            }
        }
    }

    private static function markPropertyInitialized(ClassLikeStorage $storage, string $propertyName): void
    {
        $storage->initialized_properties[$propertyName] = true;
    }

    private static function suppressByParentClass(ClassLikeStorage $classStorage): void
    {
        $parents = $classStorage->parent_classes;

        if ($parents === []) {
            return;
        }

        foreach (self::CLASS_LEVEL_BY_PARENT_CLASS as $issue => $parent_classes) {
            if (\array_intersect($parents, $parent_classes)) {
                self::suppress($issue, $classStorage);
            }
        }

        foreach (self::PROPERTY_LEVEL_BY_PARENT_CLASS as $issue => $properties_by_parent_class) {
            foreach ($properties_by_parent_class as $parent_class => $property_names) {
                if (!\in_array($parent_class, $parents, true)) {
                    continue;
                }

                foreach ($property_names as $property_name) {
                    $property_storage = $classStorage->properties[$property_name] ?? null;
                    if ($property_storage instanceof PropertyStorage) {
                        self::suppress($issue, $property_storage);
                    }
                }
            }
        }

        foreach (self::METHOD_LEVEL_BY_PARENT_CLASS as $issue => $methods_by_parent_class) {
            foreach ($methods_by_parent_class as $parent_class => $method_names) {
                if (!\in_array($parent_class, $parents, true)) {
                    continue;
                }

                foreach ($method_names as $method_name) {
                    $method_storage = $classStorage->methods[$method_name] ?? null;
                    // Laravel calls up() and down() from outside the class, so a non-public one never runs.
                    if ($method_storage instanceof MethodStorage && $method_storage->visibility === ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
                        self::suppress($issue, $method_storage);
                    }
                }
            }
        }
    }

    private static function suppressByUsedTraits(ClassLikeStorage $classStorage): void
    {
        if ($classStorage->used_traits === []) {
            return;
        }

        foreach (self::CLASS_LEVEL_BY_USED_TRAITS as $issue => $traits) {
            foreach ($traits as $trait) {
                if (isset($classStorage->used_traits[\strtolower($trait)])) {
                    self::suppress($issue, $classStorage);
                    break;
                }
            }
        }
    }

    private static function suppress(string $issue, ClassLikeStorage|PropertyStorage|MethodStorage $storage): void
    {
        if (!\in_array($issue, $storage->suppressed_issues, true)) {
            $storage->suppressed_issues[] = $issue;
        }
    }
}
