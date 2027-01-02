<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin;

use Illuminate\Foundation\Application;
use Psalm\Internal\Analyzer\ProjectAnalyzer;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Config\NewPsalmConfig;
use Psalm\LaravelPlugin\Config\PluginConfig;
use Psalm\LaravelPlugin\Config\PluginOverrides;
use Psalm\LaravelPlugin\ErrorReporting\InternalErrorReporter;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistryBuilder;
use Psalm\LaravelPlugin\Handlers\Eloquent\Schema\SchemaStateProvider;
use Psalm\LaravelPlugin\Internal\ExperimentalIssuePolicy;
use Psalm\LaravelPlugin\Internal\LaravelAiIntegration;
use Psalm\LaravelPlugin\Internal\MailAddressGuard;
use Psalm\LaravelPlugin\Internal\PluginWarning;
use Psalm\LaravelPlugin\Internal\PromptInjectionIssuePolicy;
use Psalm\LaravelPlugin\Issues\ImplicitQueryBuilderCall;
use Psalm\LaravelPlugin\Issues\OctaneIncompatibleBinding;
use Psalm\LaravelPlugin\Stubs\AliasStubProvider;
use Psalm\LaravelPlugin\Stubs\CarbonStubProvider;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\LaravelPlugin\Stubs\StubFileFinder;
use Psalm\Plugin\InitConfig;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\PluginFileReads;
use Psalm\Plugin\PluginFileReadsInterface;
use Psalm\Plugin\PluginFixableIssuesInterface;
use Psalm\Plugin\PluginInitConfigInterface;
use Psalm\Plugin\RegistrationInterface;

/**
 * @psalm-api
 * @internal
 */
final class Plugin implements PluginEntryPointInterface, PluginFileReadsInterface, PluginFixableIssuesInterface, PluginInitConfigInterface
{
    /** @inheritDoc */
    #[\Override]
    public function configureInit(InitConfig $init): void
    {
        NewPsalmConfig::configure($init);
    }

    /**
     * psalm-mcp loads the project again when one of these files changes. It already watches every file that booting
     * Laravel includes (`config/`, `bootstrap/`, providers), but migrations and schema dumps are parsed, not included.
     *
     * `atLeast()`: directories passed to loadMigrationsFrom() are known only after the boot.
     *
     * @inheritDoc
     */
    #[\Override]
    public function getFileReads(?\SimpleXMLElement $config = null): PluginFileReads
    {
        return PluginFileReads::atLeast(
            PluginConfig::fromXml($config)->shouldUseMigrations() ? ['database/migrations', 'database/schema'] : [],
        );
    }

    /**
     * Psalter asks before `__invoke()`, so this is a constant list that never reads config or boots Laravel.
     *
     * @psalm-pure
     * @inheritDoc
     */
    #[\Override]
    public function getFixableIssues(?\SimpleXMLElement $config = null): array
    {
        return [ImplicitQueryBuilderCall::class, OctaneIncompatibleBinding::class];
    }

    /** @inheritDoc */
    #[\Override]
    public function __invoke(RegistrationInterface $registration, ?\SimpleXMLElement $config = null): void
    {
        $pluginConfig = PluginConfig::fromXml($config, PluginOverrides::parse((string) \getenv(PluginOverrides::ENV_VAR)));
        require_once __DIR__ . '/Internal/DefaultIssueLevels.php';
        require_once __DIR__ . '/Internal/ExperimentalIssuePolicy.php';
        require_once __DIR__ . '/Issues/UnknownModelAttribute.php';
        require_once __DIR__ . '/Issues/UndefinedModelRelation.php';
        require_once __DIR__ . '/Issues/BladeCompileError.php';
        require_once __DIR__ . '/Issues/MissingViewData.php';
        require_once __DIR__ . '/Issues/InvalidViewData.php';
        require_once __DIR__ . '/Issues/PossiblyInvalidViewData.php';
        require_once __DIR__ . '/Issues/UnusedViewData.php';
        require_once __DIR__ . '/Issues/UnexpectedValidationRuleParameter.php';
        ExperimentalIssuePolicy::apply($pluginConfig->experimental);

        // Third gated laravel/ai call site, alongside the stubs and the handler.
        // Restricted to projects that actually have the package so a project
        // carrying its own `llm_prompt` annotations keeps Psalm's own default.
        if ($this->laravelAiIntegrationEnabled()) {
            require_once __DIR__ . '/Internal/PromptInjectionIssuePolicy.php';
            PromptInjectionIssuePolicy::apply($pluginConfig->findPromptInjection);
        }

        $output = $this->getProgress($registration);
        foreach ($pluginConfig->deprecations as $deprecation) {
            PluginWarning::emit($output, $deprecation);
        }

        $this->loadInitializationHandlers();
        $this->resetInvocationState();

        try {
            ApplicationProvider::bootApp();

            // bootstrap() failures are swallowed inside ApplicationProvider (crash
            // resistance: one bad config file must not disable the plugin for the
            // whole run). Surface them here so a degraded boot is visible in a normal
            // psalm run rather than only via `psalm-laravel diagnose` (#1096).
            $bootstrapError = ApplicationProvider::getBootstrapError();
            if ($bootstrapError instanceof \Throwable) {
                InternalErrorReporter::reportDegradedBoot($bootstrapError, $output, $pluginConfig);
            }

            if ($pluginConfig->shouldUseMigrations()) {
                $this->buildSchema($pluginConfig);
            }

            // Build facade → service class map before registering handlers.
            // Handlers use FacadeMapProvider::getFacadeClasses() in getClassLikeNames()
            // to also register for facade/alias classes that proxy to their service.
            FacadeMapProvider::init($output);

            // Reset + arm the model-metadata registry. reset() clears any stale cache entries and
            // builder statics left from a previous bootstrap in the same process (mirrors the
            // ModelMethodHandler::init / MethodForwardingHandler::init reset convention); init()
            // captures the Progress handle for deferred warm-up warnings. The actual per-model
            // warm-up runs later, in ModelRegistrationHandler's AfterCodebasePopulated pass.
            ModelMetadataRegistryBuilder::reset();
            ModelMetadataRegistry::init($output);

            // Always called — provides type narrowing (string vs array) regardless
            // of whether findMissingTranslations is enabled
            $this->initTranslationKeyHandler($output, $pluginConfig->findMissingTranslations, $pluginConfig->findMissingTranslationsKeys);

            // Resolve the 'view' binding once and share it: the diagnostic init
            // (finder fallback) and the always-on view() narrowing both need it.
            $viewFactory = $this->resolveViewFactory(ApplicationProvider::getApp(), $output);

            if ($pluginConfig->findMissingViews || $pluginConfig->bladeEnabled) {
                $this->initMissingViewHandler(ApplicationProvider::getApp(), $output, $viewFactory, $pluginConfig->findMissingViews);
            }

            if ($pluginConfig->findUnconfiguredFilesystemDisks) {
                Handlers\Filesystem\StorageHandler::init($output);
            }

            // Always called — provides type narrowing for the view() helper regardless
            // of whether findMissingViews is enabled (same split as translations above).
            $this->initViewFactoryHandler($viewFactory);

            // The `psalm-laravel blade:annotate` codemod, and the only thing that lets this plugin
            // write to the source tree. Absent for every ordinary psalm run (#1524).
            $annotate = Blade\Annotate\AnnotateRequest::fromEnvironment();

            if ($annotate instanceof Blade\Annotate\AnnotateRequest) {
                // The codemod reads call-site types only. Psalm 7 builds the taint graph by default,
                // and here nothing reports it, so dropping it saves analysis time and memory. The
                // graph exists already (taint is set up before plugins load); taint handlers bail
                // without it.
                ProjectAnalyzer::getInstance()->getCodebase()->taint_flow_graph = null;
            }

            // A request force-enables Blade even for a project that has it off: the user ran the
            // codemod, and refusing because of a config flag they never set for it would only be
            // confusing. That is safe precisely because the request is gated on a marked control
            // file this CLI wrote, not on the environment variable being set to something readable.

            // Not `bladeEnabled` alone: a boot that degraded registered no shadows, so every Blade
            // handler below would read an empty registry and, worse, report on templates whose
            // facts were never collected (#1518).
            $bladeActive = ($pluginConfig->bladeEnabled || $annotate instanceof Blade\Annotate\AnnotateRequest)
                && $this->initBladeAnalysis($pluginConfig, $output, $annotate);

            $this->initNoEnvOutsideConfigHandler($pluginConfig, $output);
            Handlers\Console\CliOnlyConsoleCodeHandler::init(ApplicationProvider::getApp());

            $this->registerHandlers($registration, $pluginConfig, $bladeActive, $annotate);
            $this->registerStubs($registration, $pluginConfig, $output);

            // @todo-by https://github.com/vimeo/psalm/pull/12313 only the 6.x PR exists; once it lands, check whether the bound-class queue can move back into registerStubs()
            // Last: make()ing every binding runs provider and binding closures, so it must follow every other
            // init step, and it stays outside registerStubs() so the classes are queued as ordinary vendor scans.
            if ($registration instanceof \Psalm\PluginRegistrationSocket) {
                Handlers\Application\ContainerResolver::queueBoundClassesForScanning($registration->codebase);
            }
        } catch (\Throwable $throwable) {
            InternalErrorReporter::report($throwable, $output, $pluginConfig);
        }
    }

    /**
     * Centralize the explicit source-order loads for handlers initialized before
     * registration, including optional configuration branches.
     *
     * This is not an autoloader bootstrap: PluginConfig has already been loaded
     * before this method runs, and normal static calls can use Composer autoloading.
     * The registration-adjacent require_once calls remain necessary because Psalm's
     * registration API deliberately refuses to autoload handler classes.
     *
     * @psalm-suppress MissingPureAnnotation require_once changes process-wide load state.
     */
    private function loadInitializationHandlers(): void
    {
        require_once __DIR__ . '/Handlers/Rules/NoEnvOutsideConfigHandler.php';
        require_once __DIR__ . '/Handlers/Translations/TranslationKeyHandler.php';
        require_once __DIR__ . '/Handlers/Views/MissingViewHandler.php';
        require_once __DIR__ . '/Handlers/Application/ContainerResolver.php';
        require_once __DIR__ . '/Handlers/Auth/AuthConfigAnalyzer.php';
        require_once __DIR__ . '/Handlers/Auth/GuardClassResolver.php';
        require_once __DIR__ . '/Handlers/Console/CommandDefinitionAnalyzer.php';
        require_once __DIR__ . '/Handlers/Console/CliOnlyConsoleCodeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/Metadata/ModelMetadataRegistry.php';
        require_once __DIR__ . '/Handlers/Eloquent/Metadata/ModelMetadataRegistryBuilder.php';
        require_once __DIR__ . '/Handlers/Eloquent/CustomBuilderMethodHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/CustomCollectionHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryModelBindingHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelAggregatePropertyHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelFactoryMethodTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyAccessorHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationReturnTypeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationshipPropertyHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRegistrationHandler.php';
        require_once __DIR__ . '/Handlers/References/IndirectMethodReferenceRecorder.php';
        require_once __DIR__ . '/Handlers/References/IndirectMethodReferenceHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/RelationMethodParser.php';
        require_once __DIR__ . '/Handlers/Eloquent/Schema/SchemaStateProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/FactoryCount.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/RelationResolver.php';
        require_once __DIR__ . '/Handlers/Facades/AppFacadeRegistrationHandler.php';
        require_once __DIR__ . '/Handlers/Facades/DateFacadeHandler.php';
        require_once __DIR__ . '/Handlers/Facades/FacadeMethodHandler.php';
        require_once __DIR__ . '/Handlers/Helpers/NowTodayHandler.php';
        require_once __DIR__ . '/Handlers/Jobs/DispatchableHandler.php';
        require_once __DIR__ . '/Handlers/Magic/MacroRegistry.php';
        require_once __DIR__ . '/Handlers/Producers/ProducerReturnTypeHandler.php';
        require_once __DIR__ . '/Handlers/Config/ConfigKeyResolver.php';
        require_once __DIR__ . '/Handlers/Filesystem/StorageHandler.php';
        require_once __DIR__ . '/Handlers/Validation/FormRequestPropertyHandler.php';
        require_once __DIR__ . '/Handlers/Validation/ValidationRuleAnalyzer.php';
        require_once __DIR__ . '/Internal/ProxyMethodReturnTypeProvider.php';
        require_once __DIR__ . '/Stubs/FacadeMapProvider.php';
    }

    /**
     * Reset all plugin-owned state whose meaning depends on the previous Laravel
     * application, XML configuration, filesystem, aliases, or Psalm Codebase.
     *
     * This deliberately precedes boot and every optional initialization branch:
     * `init()` may be skipped, so it cannot be responsible for overwriting a
     * previous invocation's state.
     *
     * Not `@psalm-external-mutation-free`: FactoryModelBindingHandler::reset()
     * flushes Laravel's process-global factory resolver state (Factory::flushState()).
     */
    private function resetInvocationState(): void
    {
        ApplicationProvider::reset();
        FacadeMapProvider::reset();
        Handlers\Application\ContainerResolver::reset();
        Handlers\Auth\AuthConfigAnalyzer::reset();
        Handlers\Auth\GuardClassResolver::reset();
        Handlers\Auth\RequestHandler::reset();
        Handlers\Config\ConfigKeyResolver::reset();
        Handlers\Console\CommandDefinitionAnalyzer::reset();
        Handlers\Console\CliOnlyConsoleCodeHandler::reset();
        Handlers\Eloquent\CustomBuilderMethodHandler::reset();
        Handlers\Eloquent\CustomCollectionHandler::reset();
        Handlers\Eloquent\FactoryModelBindingHandler::reset();
        Handlers\Eloquent\Metadata\ModelMetadataRegistryBuilder::reset();
        Handlers\Eloquent\ModelAggregateLoadHandler::reset();
        Handlers\Eloquent\ModelAggregatePropertyHandler::reset();
        Handlers\Eloquent\ModelFactoryMethodTypeProvider::reset();
        Handlers\Eloquent\ModelPropertyAccessorHandler::reset();
        Handlers\Eloquent\ModelPropertyHandler::reset();
        Handlers\Eloquent\ModelRelationReturnTypeHandler::reset();
        Handlers\Eloquent\ModelRelationshipPropertyHandler::reset();
        Handlers\Eloquent\RelationCallbackParamsHandler::reset();
        Handlers\Eloquent\ModelRegistrationHandler::reset();
        Handlers\Eloquent\RelationMethodParser::reset();
        Handlers\Eloquent\Support\FactoryCount::reset();
        Handlers\Eloquent\Support\RelationResolver::reset();
        SchemaStateProvider::reset();
        Handlers\Facades\AppFacadeRegistrationHandler::reset();
        Handlers\Facades\DateFacadeHandler::reset();
        Handlers\Facades\FacadeMethodHandler::reset();
        Handlers\Helpers\NowTodayHandler::reset();
        Handlers\Jobs\DispatchableHandler::reset();
        Handlers\Magic\MacroRegistry::reset();
        Handlers\Producers\ProducerReturnTypeHandler::reset();
        Handlers\Rules\UnknownModelAttributeHandler::reset();
        Handlers\Rules\UnregisteredRouteNameHandler::reset();
        Handlers\Rules\NoEnvOutsideConfigHandler::reset();
        Handlers\Support\ConditionableCallbackParamsHandler::reset();
        Handlers\Translations\TranslationKeyHandler::reset();
        Handlers\Filesystem\StorageHandler::reset();
        Handlers\Validation\FormRequestPropertyHandler::reset();
        Handlers\Validation\ValidationRuleAnalyzer::reset();
        Handlers\Views\MissingViewHandler::reset();
        Handlers\Views\ViewContractHandler::reset();
        Internal\PathCaseCanonicalizer::reset();
        Internal\ProxyMethodReturnTypeProvider::reset();
        Blade\Annotate\AnnotationCollector::reset();
        Blade\Annotate\AnnotationWriter::reset();
        Blade\BladeIssueRemapHandler::reset();
        Blade\ContractRegistry::reset();
        Blade\ComponentViewRegistry::reset();
        Blade\RuntimeHelperVisibility::reset();
        Blade\CompileFailureReporter::reset();
        Blade\PlainTextViewHandler::reset();
        Blade\ShadowRegistry::reset();
        Blade\ViewReferenceRegistry::reset();
    }

    private function registerStubs(
        RegistrationInterface $registration,
        PluginConfig $pluginConfig,
        \Psalm\Progress\Progress $output,
    ): void {
        $stubsRoot = __DIR__ . '/../stubs';

        $stubs = \array_merge(
            StubFileFinder::commonStubs($stubsRoot, $output),
            StubFileFinder::stubsForLaravelVersion($stubsRoot, Application::VERSION, $output),
            // Re-declares common methods, so it must load after them and the version dirs (#2382).
            MailAddressGuard::isGuarded() ? [] : StubFileFinder::gatedStubs($stubsRoot, 'mail-address-sinks', $output),
            // Laravel Zero does not install symfony/http-kernel. The Application stub implements its interface, and
            // Psalm does not analyze code that uses a class with a missing interface.
            \interface_exists(\Symfony\Component\HttpKernel\HttpKernelInterface::class)
                ? []
                : StubFileFinder::gatedStubs($stubsRoot, 'http-kernel', $output),
            $this->optionalIntegrationStubs($stubsRoot, $output),
        );

        foreach ($stubs as $stubFilePath) {
            $registration->addStubFile($stubFilePath);
        }

        AliasStubProvider::register($registration, self::getAliasStubLocation($pluginConfig));

        $carbonStubs = CarbonStubProvider::register($registration, $output);

        // The alias stub stays out: it declares no classes, only class_alias() lines, and queueing
        // its alias names would let Psalm's reflection fallback autoload the alias.
        $this->queueStubbedClassesForScanning($registration, [...$stubs, ...$carbonStubs]);
    }

    // @todo-by https://github.com/vimeo/psalm/issues/12075 remove queueStubbedClassesForScanning(), Psalm then merges stubs order-independently
    /**
     * Workaround for #1616 (reproduces on Psalm 6 and 7). Scanning a stub records it as the file of
     * every class it declares, after which Scanner::queueClassLikeForScanning() never queues the class's vendor
     * file. A stubbed class that nothing queues during the main scan (e.g. reached only through
     * `app('events')` narrowing) then holds only its stubbed members, and with `__call` every
     * other method silently resolves to `mixed`.
     *
     * Plugins initialize before Psalm's main scan and stubs load after it, so queueing here gets
     * the vendor file scanned first and the stub merges into it. `store_failure: false`: a
     * stubbed class absent from vendor must not be recorded as missing before its stub declares it.
     *
     * @param list<string> $stubs
     */
    private function queueStubbedClassesForScanning(RegistrationInterface $registration, array $stubs): void
    {
        if (!$registration instanceof \Psalm\PluginRegistrationSocket) {
            return;
        }

        foreach ($stubs as $stubFilePath) {
            foreach (StubFileFinder::declaredClassLikes($stubFilePath) as $classLike) {
                $registration->codebase->queueClassLikeForScanning($classLike, store_failure: false);
            }
        }
    }

    /**
     * Stubs for optional first/third-party AI packages. Each entry guards on
     * Composer's runtime metadata so absent packages contribute zero stubs and
     * we avoid triggering the project autoloader for a class lookup. The
     * version constraint additionally keeps the stubs off a laravel/ai release
     * whose declarations they no longer match (see
     * LaravelAiIntegration::CONSTRAINT).
     *
     * @return list<string>
     */
    private function optionalIntegrationStubs(string $stubsRoot, \Psalm\Progress\Progress $output): array
    {
        $stubs = [];

        if ($this->laravelAiIntegrationEnabled()) {
            \array_push($stubs, ...StubFileFinder::integrationStubs($stubsRoot, 'laravel-ai', $output));
        }

        return $stubs;
    }

    /**
     * Single gate for every laravel/ai call site (stubs, LlmOutputTaintHandler,
     * PromptInjectionIssuePolicy). They must move in lockstep: a stub loaded
     * without its handler, or an issue policy applied without the stubs that
     * feed it, is a silent half-integration. The range has no ceiling below the
     * next major, because disabling coverage on every minor is worse than the
     * rare drift FP that bin/ci/check-laravel-ai-stub-parity.php catches.
     */
    private function laravelAiIntegrationEnabled(): bool
    {
        return LaravelAiIntegration::isEnabled();
    }

    /**
     * @param bool $bladeActive whether {@see self::initBladeAnalysis()} actually put shadows into the analysis
     * @param Blade\Annotate\AnnotateRequest|null $annotate the annotate codemod's control file, null for an ordinary run
     */
    private function registerHandlers(
        RegistrationInterface $registration,
        PluginConfig $pluginConfig,
        bool $bladeActive,
        ?Blade\Annotate\AnnotateRequest $annotate,
    ): void {
        // Global stop-gap for vimeo/psalm#12252 (named arguments bound to a variadic).
        // Not domain-specific like the other taint handlers below, so it is registered
        // first rather than filed under any one Laravel feature directory.
        require_once __DIR__ . '/Handlers/Taint/NamedArgumentTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Taint\NamedArgumentTaintHandler::class);

        // Core removes only html from json_encode() with HEX flags and keeps has_quotes by design, so the Blade
        // @json directive would still report it. Global like the handler above, hence registered next to it.
        require_once __DIR__ . '/Handlers/Taint/JsonEncodeTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Taint\JsonEncodeTaintHandler::class);

        require_once __DIR__ . '/Handlers/Http/InsecureCookieHandler.php';
        $registration->registerHooksFromClass(Handlers\Http\InsecureCookieHandler::class);

        require_once __DIR__ . '/Handlers/Application/ContainerHandler.php';
        $registration->registerHooksFromClass(Handlers\Application\ContainerHandler::class);
        require_once __DIR__ . '/Handlers/Application/OffsetHandler.php';
        $registration->registerHooksFromClass(Handlers\Application\OffsetHandler::class);
        require_once __DIR__ . '/Handlers/Application/ContractMethodBridgeHandler.php';
        $registration->registerHooksFromClass(Handlers\Application\ContractMethodBridgeHandler::class);
        require_once __DIR__ . '/Handlers/Application/BootstrapAppIncludeHandler.php';
        $registration->registerHooksFromClass(Handlers\Application\BootstrapAppIncludeHandler::class);

        require_once __DIR__ . '/Handlers/Auth/AuthMethodHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\AuthMethodHandler::class);
        require_once __DIR__ . '/Handlers/Auth/AuthFunctionHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\AuthFunctionHandler::class);
        require_once __DIR__ . '/Handlers/Auth/GuardHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\GuardHandler::class);
        require_once __DIR__ . '/Handlers/Auth/AuthenticatedUserScopeHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\AuthenticatedUserScopeHandler::class);
        require_once __DIR__ . '/Handlers/Auth/RequestHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\RequestHandler::class);
        require_once __DIR__ . '/Handlers/Auth/SanctumTokenTemplateHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\SanctumTokenTemplateHandler::class);
        // Taint source/escape for the concrete guards. Lives in a handler, not a
        // `.phpstub`, because redeclaring the guard class to host a taint method
        // shadows every other method (see GuardTaintHandler / #1113).
        require_once __DIR__ . '/Handlers/Auth/GuardTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Auth\GuardTaintHandler::class);
        // Same shadowing trap as the guards (#1113): the encrypter is reached via container
        // narrowing (`app('encrypter')`) and carries no Macroable/__call to mask the strip, so a
        // taint `.phpstub` would break `app('encrypter')->getKey()`. Keep the taint in a handler.
        require_once __DIR__ . '/Handlers/Encryption/EncrypterTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Encryption\EncrypterTaintHandler::class);

        require_once __DIR__ . '/Handlers/Filesystem/StorageHandler.php';
        $registration->registerHooksFromClass(Handlers\Filesystem\StorageHandler::class);

        // Model property handlers are registered dynamically by ModelRegistrationHandler
        // after Psalm populates its codebase (AfterCodebasePopulated event).
        require_once __DIR__ . '/Handlers/Eloquent/CastContractUserDefinedHandler.php';
        require_once __DIR__ . '/Handlers/Magic/RedeclaredClassSealHandler.php';
        require_once __DIR__ . '/Handlers/Magic/FluentDescendantUnsealHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRegistrationHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/CustomCollectionHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationshipPropertyHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelFactoryTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelFactoryMethodTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryCountTypeProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryUserMethodCountProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryRelationMethodProvider.php';
        require_once __DIR__ . '/Handlers/Eloquent/FactoryModelBindingHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyAccessorHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelAttributeSubsetHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelOriginalAttributeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/ModelToArrayShapeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderNativeStaticReturnTypeHandler.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderFluentReturnHandler.php';
        // ModelPropertyHandler is loaded unconditionally because BuilderAggregateHandler
        // calls ModelPropertyHandler::resolveColumnType() to narrow aggregate returns
        // even when migrations are disabled (the @property branch still applies).
        // Schema population (ModelRegistrationHandler::enableMigrations) stays gated.
        require_once __DIR__ . '/Handlers/Eloquent/ModelPropertyHandler.php';
        if ($pluginConfig->shouldUseMigrations()) {
            Handlers\Eloquent\ModelRegistrationHandler::enableMigrations();
        }

        $registration->registerHooksFromClass(Handlers\Eloquent\CastContractUserDefinedHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\RedeclaredClassSealHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\FluentDescendantUnsealHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelRegistrationHandler::class);
        // Laravel's container and Eloquent relationship dispatch are invisible to Psalm's syntax
        // walker. Reference collection is only useful for dead-code reporting; collect_references is also enabled
        // by unused-variable-only mode. Do not skip it for partial runs too: they persist the
        // reference graph, so a later run could report a false UnusedMethod.
        if (!($registration instanceof \Psalm\PluginRegistrationSocket)
            || $registration->codebase->find_unused_code !== null
        ) {
            $registration->registerHooksFromClass(Handlers\References\IndirectMethodReferenceHandler::class);
            require_once __DIR__ . '/Blade/ReadSetResolver.php';
        }

        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderNativeStaticReturnTypeHandler::class);
        // Types `Model::freshTimestamp()` (`Date::now()` at runtime) as the app's configured date class.
        require_once __DIR__ . '/Handlers/Eloquent/FreshTimestampHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\FreshTimestampHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderFluentReturnHandler::class);
        // Types the closure-literal callback of whereHas()/has()/withWhereHas()/whereHasMorph()/... per call site.
        require_once __DIR__ . '/Handlers/Eloquent/RelationCallbackParamsHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\RelationCallbackParamsHandler::class);
        // Adds `withPivot()` columns to the BelongsToMany / MorphToMany pivot slot (#1944).
        require_once __DIR__ . '/Handlers/Eloquent/Support/PivotColumnResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/BelongsToManyWithPivotHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BelongsToManyWithPivotHandler::class);
        // Strips the `sql` taint from a where-family `$column` argument when it is a keyed-MAP
        // (`where(['col' => $v])` binds each value — #734/#733 false positive), scoped to the exact
        // argument nodes recorded by its Before-expression hook. See the handler docblock.
        require_once __DIR__ . '/Handlers/Eloquent/WhereColumnTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\WhereColumnTaintHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelFactoryMethodTypeProvider::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryCountTypeProvider::class);
        // Injects `@extends Factory<TModel>` on bare factory subclasses that follow Laravel's
        // naming convention but omit the docblock — binds TModel so create()/make() resolve the
        // concrete model (and silences the `MissingTemplateParam` for the omitted TModel). See #780.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryModelBindingHandler::class);
        // Registers the user-method count provider on every class the binding handler synthesized a `TCount` for,
        // so it MUST be registered after it: AfterCodebasePopulated handlers run in registration order.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryUserMethodCountProvider::class);
        // Serves `has{Relation}()` / `for{Relation}()` (Factory::__call) on `Factory` and, per class, on every
        // user factory subclass (providers dispatch on the receiver's exact class). See #2215.
        $registration->registerHooksFromClass(Handlers\Eloquent\FactoryRelationMethodProvider::class);
        // Serves `with{Key}()` (RedirectResponse::__call) on `RedirectResponse` and every descendant, the same shape.
        require_once __DIR__ . '/Handlers/Http/RedirectWithMethodProvider.php';
        $registration->registerHooksFromClass(Handlers\Http\RedirectWithMethodProvider::class);
        // Types `UserResource::collection()` (and `static::` / `self::` / `parent::`) as
        // `AnonymousResourceCollection<UserResource>`; a stub re-declaration of `JsonResource` would disable Psalm's
        // inheritance checks on every resource subclass.
        require_once __DIR__ . '/Handlers/Http/JsonResourceCollectionHandler.php';
        $registration->registerHooksFromClass(Handlers\Http\JsonResourceCollectionHandler::class);

        // Magic method forwarding: Relation -> Builder (decorated forwarding).
        require_once __DIR__ . '/Handlers/Eloquent/Support/DynamicWhereResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/ResolvedForwardedMethod.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/RelatedBuilderMethodResolver.php';
        require_once __DIR__ . '/Handlers/Magic/ForwardingRule.php';
        require_once __DIR__ . '/Handlers/Magic/ReturnTypeResolver.php';
        require_once __DIR__ . '/Handlers/Magic/MethodForwardingHandler.php';
        require_once __DIR__ . '/Handlers/Magic/MacroHandler.php';
        $registration->registerHooksFromClass(Handlers\Magic\MacroHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/ModelMethodHandler.php';
        Handlers\Eloquent\ModelMethodHandler::init();
        require_once __DIR__ . '/Handlers/Eloquent/ModelBuilderMixinHandler.php';
        Handlers\Magic\MethodForwardingHandler::init(new Handlers\Magic\ForwardingRule(
            sourceClass: \Illuminate\Database\Eloquent\Relations\Relation::class,
            searchClasses: [
                \Illuminate\Database\Eloquent\Builder::class,
                \Illuminate\Database\Query\Builder::class,
            ],
            selfReturnIndicators: [\Illuminate\Database\Eloquent\Builder::class],
            // Relation subclasses (concrete + abstract bases, since Psalm hook lookup
            // is exact-class). MorphPivot is in the Relations namespace but extends
            // Model (not Relation) — intentionally excluded.
            additionalSourceClasses: [
                \Illuminate\Database\Eloquent\Relations\BelongsTo::class,
                \Illuminate\Database\Eloquent\Relations\BelongsToMany::class,
                \Illuminate\Database\Eloquent\Relations\HasMany::class,
                \Illuminate\Database\Eloquent\Relations\HasManyThrough::class,
                \Illuminate\Database\Eloquent\Relations\HasOne::class,
                \Illuminate\Database\Eloquent\Relations\HasOneOrMany::class,
                \Illuminate\Database\Eloquent\Relations\HasOneOrManyThrough::class,
                \Illuminate\Database\Eloquent\Relations\HasOneThrough::class,
                \Illuminate\Database\Eloquent\Relations\MorphMany::class,
                \Illuminate\Database\Eloquent\Relations\MorphOne::class,
                \Illuminate\Database\Eloquent\Relations\MorphOneOrMany::class,
                \Illuminate\Database\Eloquent\Relations\MorphTo::class,
                \Illuminate\Database\Eloquent\Relations\MorphToMany::class,
            ],
        ));
        if ($pluginConfig->resolveDynamicWhereClauses) {
            Handlers\Eloquent\Support\DynamicWhereResolver::enable();
        }

        // Eloquent's Model -> Builder @mixin host correction is intentionally separate
        // from the rule-driven forwarding handler. If another forwarding domain needs
        // the same hook, this could become an optional ForwardingRule callback instead.
        Handlers\Eloquent\ModelBuilderMixinHandler::init();
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelBuilderMixinHandler::class);
        $registration->registerHooksFromClass(Handlers\Magic\MethodForwardingHandler::class);

        $registration->registerHooksFromClass(Handlers\Eloquent\ModelMethodHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/Support/ModelPropertyResolver.php';
        require_once __DIR__ . '/Handlers/Eloquent/BuilderScopeHandler.php';
        Handlers\Eloquent\BuilderScopeHandler::init();
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderScopeHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderPluckHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderPluckHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderValueHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderValueHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/BuilderAggregateHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\BuilderAggregateHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/ModelAttributeTaintSourceHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelAttributeTaintSourceHandler::class);
        require_once __DIR__ . '/Handlers/Eloquent/ModelAggregateLoadHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelAggregateLoadHandler::class);
        $registration->registerHooksFromClass(Handlers\Eloquent\CustomCollectionHandler::class);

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

        require_once __DIR__ . '/Handlers/Console/CommandArgumentHandler.php';
        $registration->registerHooksFromClass(Handlers\Console\CommandArgumentHandler::class);
        require_once __DIR__ . '/Handlers/Console/CliOnlyConsoleCodeHandler.php';
        $registration->registerHooksFromClass(Handlers\Console\CliOnlyConsoleCodeHandler::class);

        require_once __DIR__ . '/Handlers/Validation/ValidatedTypeHandler.php';
        $registration->registerHooksFromClass(Handlers\Validation\ValidatedTypeHandler::class);
        // FormRequest magic-property narrowing (#1016): `$this->email`, `$user->email`.
        // Registers its property providers per-subclass at AfterCodebasePopulated
        // because Psalm's property lookup is exact-class.
        require_once __DIR__ . '/Handlers/Validation/FormRequestPropertyHandler.php';
        $registration->registerHooksFromClass(Handlers\Validation\FormRequestPropertyHandler::class);
        // Collector populates its cache via AfterExpressionAnalysisEvent on
        // $request->validate([...]) and evicts it via AfterFunctionLikeAnalysisEvent.
        // ValidationTaintHandler::removeTaints consults the cache during
        // AddRemoveTaintsEvent on subsequent $request->input('key') reads.
        // Registration order between the two is not functionally significant —
        // they subscribe to different event types — but the two stay together
        // here to keep the feed/consume relationship obvious to readers.
        require_once __DIR__ . '/Handlers/Validation/InlineValidateRulesCollector.php';
        $registration->registerHooksFromClass(Handlers\Validation\InlineValidateRulesCollector::class);
        // ValidatedFieldReadResolver interprets every validated-read syntax
        // (keyed accessor, ValidatedInput accessor, magic property, tracked
        // variable) into one answer; ValidationTaintHandler applies it. The
        // resolver and its value object are plain collaborators (no hooks), so
        // they are require_once'd but not registered.
        require_once __DIR__ . '/Handlers/Validation/ValidatedFieldRead.php';
        require_once __DIR__ . '/Handlers/Validation/ValidatedFieldReadResolver.php';
        require_once __DIR__ . '/Handlers/Validation/ValidationTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Validation\ValidationTaintHandler::class);
        require_once __DIR__ . '/Handlers/Validation/ValidatorMakeTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Validation\ValidatorMakeTaintHandler::class);
        require_once __DIR__ . '/Handlers/Rules/UnexpectedValidationRuleParameterHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UnexpectedValidationRuleParameterHandler::class);

        require_once __DIR__ . '/Handlers/Helpers/CacheHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\CacheHandler::class);
        require_once __DIR__ . '/Handlers/Helpers/NowTodayHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\NowTodayHandler::class);
        require_once __DIR__ . '/Handlers/Helpers/PathHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\PathHandler::class);
        require_once __DIR__ . '/Handlers/Helpers/LiteralHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\LiteralHandler::class);
        require_once __DIR__ . '/Handlers/Helpers/TapHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\TapHandler::class);

        // config() helper + Repository::get() narrowing — reflect runtime config
        // values from the booted Laravel app. See
        // https://github.com/psalm/psalm-plugin-laravel/issues/752.
        // Opt-out via `<resolveConfigReturnTypes value="false" />` for apps that
        // construct ad-hoc Repository instances (false positives possible — the
        // handler can't tell a fresh `new Repository([])` apart from the booted
        // singleton at analysis time). Off by default on the Testbench fallback: the
        // app that uses a package overrides the package's config, so its values prove nothing (#2152).
        if ($pluginConfig->resolveConfigReturnTypes ?? ApplicationProvider::getBootMode() !== 'testbench_fallback') {
            require_once __DIR__ . '/Handlers/Config/ConfigValueReflector.php';
            require_once __DIR__ . '/Handlers/Config/ThrowingConfigRepository.php';
            require_once __DIR__ . '/Handlers/Config/ConfigKeyResolver.php';
            require_once __DIR__ . '/Handlers/Helpers/ConfigHelperHandler.php';
            $registration->registerHooksFromClass(Handlers\Helpers\ConfigHelperHandler::class);
            require_once __DIR__ . '/Handlers/Config/ConfigRepositoryMethodHandler.php';
            $registration->registerHooksFromClass(Handlers\Config\ConfigRepositoryMethodHandler::class);
        }

        require_once __DIR__ . '/Handlers/Translations/TranslationKeyHandler.php';
        $registration->registerHooksFromClass(Handlers\Translations\TranslationKeyHandler::class);

        require_once __DIR__ . '/Handlers/Diagnostics/SuppressHandler.php';
        $registration->registerHooksFromClass(Handlers\Diagnostics\SuppressHandler::class);

        require_once __DIR__ . '/Handlers/Diagnostics/StatsHandler.php';
        $registration->registerHooksFromClass(Handlers\Diagnostics\StatsHandler::class);

        require_once __DIR__ . '/Handlers/Jobs/DispatchableHandler.php';
        $registration->registerHooksFromClass(Handlers\Jobs\DispatchableHandler::class);

        // App-owned Facade subclasses: enumerate after codebase population and register
        // per-class method providers that resolve methods via a `getFacadeRoot()` runtime
        // probe. Covers the gap where FacadeMapProvider cannot discover a facade whose
        // accessor is a class-string or a container-resolvable binding that AliasLoader
        // never sees. See https://github.com/psalm/psalm-plugin-laravel/issues/787.
        require_once __DIR__ . '/Handlers/Facades/FacadeMethodHandler.php';
        require_once __DIR__ . '/Handlers/Facades/AppFacadeRegistrationHandler.php';
        require_once __DIR__ . '/Handlers/Facades/FacadeStubPrecedenceHandler.php';
        $registration->registerHooksFromClass(Handlers\Facades\AppFacadeRegistrationHandler::class);
        $registration->registerHooksFromClass(Handlers\Facades\FacadeStubPrecedenceHandler::class);

        // `App::make()`/`makeWith()`/`get()` class-string narrowing. Its getClassLikeNames() reads
        // FacadeMapProvider (for the `\App` alias), so it relies on init() having run above.
        require_once __DIR__ . '/Handlers/Facades/AppFacadeMakeHandler.php';
        $registration->registerHooksFromClass(Handlers\Facades\AppFacadeMakeHandler::class);

        // Date facade static calls (`Date::now()`, `Date::parse()`, `Date::create*()`, ...).
        // getClassLikeNames() reads FacadeMapProvider for the `\Date` alias, so it relies on
        // init() having run above. See https://github.com/psalm/psalm-plugin-laravel/issues/1154.
        require_once __DIR__ . '/Handlers/Facades/DateFacadeHandler.php';
        $registration->registerHooksFromClass(Handlers\Facades\DateFacadeHandler::class);

        require_once __DIR__ . '/Handlers/Session/SessionArrayTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Session\SessionArrayTaintHandler::class);

        // Copies taint sinks from each mapped facade's forwarding target onto the surviving
        // `@method` pseudo-methods, so `Storage::get($userInput)` is a sink like the
        // `Storage::disk()->get($userInput)` chain already is. FacadeStubPrecedenceHandler
        // intentionally runs first; real facade stubs carry their own sink metadata.
        require_once __DIR__ . '/Handlers/Facades/FacadeTaintForwardingHandler.php';
        $registration->registerHooksFromClass(Handlers\Facades\FacadeTaintForwardingHandler::class);

        // Drops the shell taint of a `Process` argument list with a fixed program, which runs without a shell (#2118).
        require_once __DIR__ . '/Handlers/Process/ProcessArgvTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Process\ProcessArgvTaintHandler::class);

        // Drops the TaintedHtml finding on `make($content, $status, $headers)` calls with literal
        // headers that prove the browser downloads the response instead of rendering it (#1345).
        // The ResponseFactory stubs retain their default sinks and the taint graph is never edited:
        // the exception is applied when the issue is emitted, so it cannot leak onto another flow.
        require_once __DIR__ . '/Handlers/Http/ResponseFactoryTaintHandler.php';
        $registration->registerHooksFromClass(Handlers\Http\ResponseFactoryTaintHandler::class);

        // What a `streamDownload()` callback prints is no HTML output. getClassLikeNames() reads
        // FacadeMapProvider, so it relies on init() above.
        require_once __DIR__ . '/Handlers/Http/StreamDownloadCallbackHandler.php';
        $registration->registerHooksFromClass(Handlers\Http\StreamDownloadCallbackHandler::class);

        // CacheManager::store()/driver()/memo() narrowed to the concrete Repository, on
        // both the real-manager and `Cache` facade paths (#1230). getClassLikeNames()
        // reads FacadeMapProvider for the `\Cache` alias, so it relies on init() above.
        require_once __DIR__ . '/Handlers/Cache/CacheManagerReturnTypeHandler.php';
        $registration->registerHooksFromClass(Handlers\Cache\CacheManagerReturnTypeHandler::class);

        // Userland `Illuminate\Support\Manager` subclasses: narrows driver()/driver('x')
        // to the DECLARED return type of the matching create{Studly}Driver() (#1392).
        require_once __DIR__ . '/Handlers/Support/ManagerDriverHandler.php';
        $registration->registerHooksFromClass(Handlers\Support\ManagerDriverHandler::class);

        require_once __DIR__ . '/Handlers/Rules/ModelMakeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\ModelMakeHandler::class);

        // laravel/ai integration: LLM output as taint source. Stubs cover the prompt
        // sinks declaratively; this handler covers the property-level `$response->text`
        // source because one map there covers each property with its subclasses.
        // Guarded the same way as the matching stubs in optionalIntegrationStubs().
        if ($this->laravelAiIntegrationEnabled()) {
            require_once __DIR__ . '/Handlers/Ai/LlmOutputTaintHandler.php';
            $registration->registerHooksFromClass(Handlers\Ai\LlmOutputTaintHandler::class);

            // Exempts prompt()/stream() call sites whose receiver declares a middleware
            // stack containing a guard that annotates `@psalm-taint-escape llm_prompt` on
            // its handle() method (the only one laravel/ai 1.x dispatches). Emission-time
            // only, never a graph write.
            require_once __DIR__ . '/Handlers/Ai/PromptGuardTaintHandler.php';
            $registration->registerHooksFromClass(Handlers\Ai\PromptGuardTaintHandler::class);
        }

        // Flags unknown attribute keys passed to mass-assignment methods (create/forceCreate/fill/
        // forceFill/update) — the #699 typo case. It is always registered and self-silences on any
        // model whose column schema is unknown (migrations disabled), so it never floods.
        require_once __DIR__ . '/Handlers/Rules/UnknownModelAttributeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UnknownModelAttributeHandler::class);

        require_once __DIR__ . '/Handlers/Rules/UndefinedBuilderMethodHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UndefinedBuilderMethodHandler::class);

        // RelationResolver depends on RelationMethodParser. Load both collaborators and the handler
        // before registration: registerHooksFromClass() requires the handler to be preloaded.
        require_once __DIR__ . '/Handlers/Eloquent/RelationMethodParser.php';
        require_once __DIR__ . '/Handlers/Eloquent/Support/RelationResolver.php';
        require_once __DIR__ . '/Handlers/Rules/UndefinedModelRelationHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UndefinedModelRelationHandler::class);

        // Opt-in: forbid Laravel's __callStatic/__call magic forwarding on models and require
        // the explicit Model::query()->... entry point. Off by default — the forwarding is
        // idiomatic Laravel, so this only registers when the user asks for it.
        if ($pluginConfig->reportImplicitQueryBuilderCalls) {
            require_once __DIR__ . '/Handlers/Rules/ImplicitQueryBuilderCallHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\ImplicitQueryBuilderCallHandler::class);
        }

        // Flag queued classes that hold an Eloquent model without reaching SerializesModels.
        if ($pluginConfig->findSerializedQueuedModels) {
            require_once __DIR__ . '/Handlers/Rules/SerializedQueuedModelHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\SerializedQueuedModelHandler::class);
        }

        // Flag Arr::get() / Arr::pull() with a literal key that a sealed array shape cannot hold.
        if ($pluginConfig->findArrKeyNotFound) {
            require_once __DIR__ . '/Handlers/Rules/ArrKeyNotFoundHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\ArrKeyNotFoundHandler::class);
        }

        // Flag route() / to_route() / URL::route() / Redirect::route() calls naming an unregistered route.
        if ($pluginConfig->findUnregisteredRouteNames) {
            require_once __DIR__ . '/Handlers/Rules/UnregisteredRouteNameHandler.php';
            Handlers\Rules\UnregisteredRouteNameHandler::init(ApplicationProvider::getApp());
            $registration->registerHooksFromClass(Handlers\Rules\UnregisteredRouteNameHandler::class);
        }

        // Tri-state gate for the OctaneIncompatibleBinding rule:
        //   findOctaneIncompatibleBinding === null  → auto-detect via class_exists()
        //   findOctaneIncompatibleBinding === true  → force enabled
        //   findOctaneIncompatibleBinding === false → force disabled (opt-out, even if laravel/octane is installed)
        // Auto-detect uses class_exists(), which triggers the project autoloader. The
        // autoloader is already active here because ApplicationProvider booted the
        // Laravel app earlier in __invoke().
        $shouldRegisterOctaneRule = $pluginConfig->findOctaneIncompatibleBinding
            ?? \class_exists('Laravel\\Octane\\Octane');

        if ($shouldRegisterOctaneRule) {
            require_once __DIR__ . '/Handlers/Rules/OctaneIncompatibleBindingHandler.php';
            $registration->registerHooksFromClass(Handlers\Rules\OctaneIncompatibleBindingHandler::class);
        }

        // NoEnvOutsideConfigHandler must be registered BEFORE EnvHandler.
        // Both handle 'env()' via FunctionReturnTypeProviderInterface; Psalm dispatches handlers
        // in registration order and stops at the first non-null return. NoEnvOutsideConfigHandler
        // always returns null (it only emits an issue), so the chain continues to EnvHandler for
        // type narrowing. Reversing the order would silently suppress the NoEnvOutsideConfig issue.
        // The initialization helper establishes the earlier static-init source order;
        // repeat the idempotent require_once because Psalm requires this class to be loaded.
        require_once __DIR__ . '/Handlers/Rules/NoEnvOutsideConfigHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\NoEnvOutsideConfigHandler::class);
        require_once __DIR__ . '/Handlers/Helpers/EnvHandler.php';
        $registration->registerHooksFromClass(Handlers\Helpers\EnvHandler::class);

        // Always registered (like TranslationKeyHandler): the view() helper's type
        // narrowing runs regardless of findMissingViews — only the MissingView
        // diagnostic itself is opt-in, gated internally by self::$enabled
        // (set only when initMissingViewHandler() ran, i.e. findMissingViews is true).
        require_once __DIR__ . '/Handlers/Views/ViewNameSignatures.php';
        // Rebuild the role index from this invocation's FacadeMapProvider aliases
        // (a reused process may have booted a different app). Must precede registration
        // so the reverse index and getClassLikeNames() agree — same reasoning as
        // ProducerReturnTypeHandler::reset() below.
        Handlers\Views\ViewNameSignatures::reset();
        require_once __DIR__ . '/Handlers/Views/MissingViewHandler.php';
        $registration->registerHooksFromClass(Handlers\Views\MissingViewHandler::class);

        // Must come AFTER MissingViewHandler: MissingViewHandler's method provider on
        // Factory/View-facade make() AND first() (also in ProducerReturnTypeHandler's
        // FAMILIES below) always returns null after emitting its diagnostic, but Psalm
        // dispatches return-type providers in registration order and stops at the first
        // non-null result. Registering the narrowing provider first would let it answer
        // before MissingViewHandler runs, silently dropping the MissingView issue on
        // View::make()/first(). Reads FacadeMapProvider, so it relies on init() (above)
        // having already run.
        require_once __DIR__ . '/Handlers/Producers/ProducerReturnTypeHandler.php';
        // Rebuild the family index from this invocation's FacadeMapProvider aliases
        // (a reused process may have booted a different app). Must precede registration
        // so the reverse index and getClassLikeNames() agree.
        Handlers\Producers\ProducerReturnTypeHandler::reset();
        $registration->registerHooksFromClass(Handlers\Producers\ProducerReturnTypeHandler::class);

        // Flag `public` Eloquent scopes / legacy accessors (Laravel's convention is `protected` — they
        // are dispatched indirectly, never called by name). Enabled by default; silence per project via
        // the issueHandlers config (PublicModelScope / PublicModelAccessor).
        require_once __DIR__ . '/Handlers/Rules/PublicScopeAccessorVisibilityHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\PublicScopeAccessorVisibilityHandler::class);

        // Flag an Eloquent `$appends` entry with no backing accessor / class cast (#694) — a runtime
        // BadMethodCallException on toArray()/toJson(). Reads ModelMetadataRegistry, so it MUST be
        // registered AFTER ModelRegistrationHandler (warm-up); AfterCodebasePopulated handlers run in
        // registration order. Enabled by default; silence via the issueHandlers config.
        require_once __DIR__ . '/Handlers/Rules/UnresolvableAppendedModelAttributeHandler.php';
        $registration->registerHooksFromClass(Handlers\Rules\UnresolvableAppendedModelAttributeHandler::class);

        // Drops the `expects never` argument issues of read-only lookups on an empty collection (#1814).
        // Registered BEFORE the Blade remap on purpose: Psalm's dispatcher stops at the first handler
        // that returns a bool, so a drop here spares the remap the cost of rebuilding the issue.
        require_once __DIR__ . '/Handlers/Collections/EmptyCollectionLookupIssueHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\EmptyCollectionLookupIssueHandler::class);

        require_once __DIR__ . '/Handlers/Collections/NestedEloquentCollectionBoundHandler.php';
        $registration->registerHooksFromClass(Handlers\Collections\NestedEloquentCollectionBoundHandler::class);

        require_once __DIR__ . '/Handlers/Eloquent/ModelRelationMissingTypeArgumentsHandler.php';
        $registration->registerHooksFromClass(Handlers\Eloquent\ModelRelationMissingTypeArgumentsHandler::class);

        // Reports the templates the compiler threw on. Registered only when the boot recorded a failure,
        // which can happen when it activated nothing (every template failed), so not behind $bladeActive.
        if (Blade\CompileFailureReporter::hasFailures()) {
            require_once __DIR__ . '/Blade/CompileFailureReporter.php';
            $registration->registerHooksFromClass(Blade\CompileFailureReporter::class);
        }

        // Moves issues found in a compiled Blade shadow onto the `.blade.php` line they came from;
        // nothing the shadow analysis finds is visible without it. Registered LAST of the
        // BeforeAddIssue handlers on purpose: Psalm's dispatcher stops at the first handler that
        // returns a bool, so the taint exemptions above get to drop an issue before the remap pays
        // to rebuild it. Only meaningful when templates were compiled, hence the same gate as
        // initBladeAnalysis() — without an active boot the shadow registry is empty and every issue
        // would take the (cheap, but pointless) miss path. RuntimeHelperVisibility shares the gate
        // for the same reason — with no compiled templates there are no shadows to patch — and its
        // init() already ran in initBladeAnalysis(), where the boot's own capture is in scope.
        if ($bladeActive) {
            require_once __DIR__ . '/Blade/BladeIssueRemapHandler.php';
            $registration->registerHooksFromClass(Blade\BladeIssueRemapHandler::class);
            require_once __DIR__ . '/Blade/RuntimeHelperVisibility.php';
            $registration->registerHooksFromClass(Blade\RuntimeHelperVisibility::class);
            // Types a class component's own view from its class (#1804). Needs the boot's shadow and
            // tag facts, hence the same gate.
            require_once __DIR__ . '/Blade/ComponentViewSeedHandler.php';
            $registration->registerHooksFromClass(Blade\ComponentViewSeedHandler::class);
            require_once __DIR__ . '/Blade/RawDeclarationHandler.php';
            $registration->registerHooksFromClass(Blade\RawDeclarationHandler::class);
            // Carries taint from the data `view()` calls pass into the template that receives it (#2031).
            // Registered AFTER ComponentViewSeedHandler on purpose: both act on the prelude sentinel, and
            // the seed replaces a variable's whole type, which would drop the taint nodes attached here.
            // Not for an annotate-only run, which analyses nothing for findings.
            if (!$annotate instanceof Blade\Annotate\AnnotateRequest) {
                require_once __DIR__ . '/Handlers/Views/ViewCallChain.php';
                require_once __DIR__ . '/Blade/ViewTaintBridge.php';
                $registration->registerHooksFromClass(Blade\ViewTaintBridge::class);

                if ($pluginConfig->bladePlainTextViews !== []) {
                    require_once __DIR__ . '/Blade/PlainTextViewHandler.php';
                    Blade\PlainTextViewHandler::init($pluginConfig->bladePlainTextViews);
                    $registration->registerHooksFromClass(Blade\PlainTextViewHandler::class);
                }
            }
        }

        // Checks view() call sites against the contracts the compiled templates declare, and reports
        // data keys the template never reads (#1478); needs ContractRegistry populated. No flag of
        // its own: ExperimentalIssuePolicy sets the severity of its issues (#1985). Not for a run
        // where only the annotate codemod switched Blade on: that run skips initMissingViewHandler(),
        // which `@includeFirst` candidates resolve through.
        if ($bladeActive && $pluginConfig->bladeEnabled) {
            require_once __DIR__ . '/Blade/ComposerKeyResolver.php';
            require_once __DIR__ . '/Blade/ReadSetResolver.php';
            require_once __DIR__ . '/Handlers/Views/ViewCallChain.php';
            require_once __DIR__ . '/Handlers/Views/ViewContractHandler.php';
            $registration->registerHooksFromClass(Handlers\Views\ViewContractHandler::class);
        }


        // Writes `@var` docblock declarations into the analysed templates (#1524). Registered only
        // when `psalm-laravel blade:annotate` put its control file in the environment — that gate,
        // not a config flag, is what keeps an ordinary psalm run from touching the source tree.
        // The two hooks are one pass in two halves: the collector fills a static that only survives
        // to the writer's AfterAnalysis because annotate mode pins the analysis to this process.
        if ($bladeActive && $annotate instanceof Blade\Annotate\AnnotateRequest) {
            require_once __DIR__ . '/Handlers/Views/ViewCallChain.php';
            require_once __DIR__ . '/Blade/Annotate/AnnotationCollector.php';
            require_once __DIR__ . '/Blade/Annotate/AnnotationWriter.php';
            Blade\Annotate\AnnotationCollector::init();
            Blade\Annotate\AnnotationWriter::init($annotate);
            // A forked analysis worker never hands the collector's statics back, so analysis must run
            // in this process. Psalm reads `$threads` only when analysis starts, after this init,
            // while the scan already took its count from `--threads`: the caller's value sizes the scan.
            ProjectAnalyzer::getInstance()->threads = 1;
            $registration->registerHooksFromClass(Blade\Annotate\AnnotationCollector::class);
            $registration->registerHooksFromClass(Blade\Annotate\AnnotationWriter::class);
        }
    }

    /**
     * Resolve config directory paths and pass them to NoEnvOutsideConfigHandler.
     *
     * When the user has not configured any `<configDirectory>` elements, fall back to
     * the booted Laravel app's `config_path()`. Relative paths and glob patterns are
     * left as-is — the handler resolves them via glob() + realpath() at this boot step.
     *
     * The handler emits a warning via $output if the resolution produces zero directories
     * for a non-empty input — that's the typo case where every env() call would be flagged.
     */
    private function initNoEnvOutsideConfigHandler(PluginConfig $pluginConfig, \Psalm\Progress\Progress $output): void
    {
        $directories = $pluginConfig->configDirectories;

        if ($directories === []) {
            $directories = [ApplicationProvider::getApp()->configPath()];
        }

        Handlers\Rules\NoEnvOutsideConfigHandler::init($directories, $output);
    }

    /**
     * Get the Translator instance from the booted Laravel app and pass it to the handler.
     *
     * Uses Laravel's Translator::has() for key resolution, which handles PHP array files,
     * JSON files, vendor/package namespaces, and fallback locales automatically.
     *
     * Always called to enable precise type narrowing (string vs array) for translation
     * keys. The $reportMissing flag controls only whether MissingTranslation issues
     * are emitted for keys that don't exist.
     */
    private function initTranslationKeyHandler(\Psalm\Progress\Progress $output, bool $reportMissing, Config\TranslationKeys $translationKeys): void
    {
        $app = ApplicationProvider::getApp();

        if (!$app->bound('translator')) {
            // Only warn when the user explicitly opted into missing translation detection —
            // without it, they just lose the bonus type narrowing, which isn't worth a warning
            if ($reportMissing) {
                PluginWarning::emit(
                    $output,
                    'Laravel plugin: findMissingTranslations is enabled but the translator service is not bound. '
                    . 'The MissingTranslation check will be skipped.',
                );
            }

            return;
        }

        // ContainerHandler types this as Translator, but an application may rebind 'translator' to any class.
        /** @psalm-var mixed $translator */
        $translator = $app->make('translator');

        if (!$translator instanceof \Illuminate\Translation\Translator) {
            if ($reportMissing) {
                PluginWarning::emit(
                    $output,
                    'Laravel plugin: findMissingTranslations is enabled but the translator is not an instance of '
                    . 'Illuminate\Translation\Translator. The MissingTranslation check will be skipped.',
                );
            }

            return;
        }

        Handlers\Translations\TranslationKeyHandler::init(
            $translator,
            $reportMissing,
            $reportMissing && $translationKeys !== Config\TranslationKeys::All ? $translationKeys->shouldReport(...) : null,
        );
    }

    /**
     * Read view paths from the booted Laravel app and pass them to the handler.
     *
     * Uses the app's FileViewFinder which reflects config('view.paths') plus
     * any paths added by service providers during bootstrap.
     *
     * Also runs without findMissingViews ($report false) for Blade's view-data checks, which need
     * to know which `@includeFirst` candidate exists; a finder it cannot read then just leaves that
     * unknown, so only the MissingView diagnostic warns.
     */
    private function initMissingViewHandler(Application $app, \Psalm\Progress\Progress $output, ?\Illuminate\View\Factory $factory, bool $report): void
    {
        $finder = null;
        $problem = null;

        // Prefer the pre-resolved Factory's finder, the one views render through: 'view.finder' is
        // bound transiently, so a fresh one lacks the locations and extensions added on the factory.
        if ($factory instanceof \Illuminate\View\Factory) {
            $finder = $factory->getFinder();
        } elseif ($app->bound('view.finder')) {
            try {
                $finder = $app->make('view.finder');
            } catch (\Throwable $throwable) {
                // Degrades this one lookup, not the whole plugin (same policy as resolveViewFactory()).
                $output->debug("Laravel plugin: resolving the 'view.finder' binding threw: {$throwable->getMessage()}\n");
                $problem = 'the view finder could not be resolved (run with --debug for the underlying cause).';
            }
        } elseif ($app->bound('view')) {
            // 'view' is bound but resolveViewFactory() returned null: the binding
            // threw (swallowed to a --debug line rather than disabling the plugin)
            // or resolved to a non-standard implementation.
            $problem = 'the view factory could not be resolved to a standard instance (run with --debug for the underlying cause).';
        } else {
            $problem = 'the view finder service is not bound.';
        }

        if (!$finder instanceof \Illuminate\View\FileViewFinder) {
            if ($report) {
                PluginWarning::emit(
                    $output,
                    'Laravel plugin: findMissingViews is enabled but '
                    . ($problem ?? 'the view finder is not an instance of Illuminate\View\FileViewFinder.')
                    . ' The MissingView check will be skipped.',
                );
            }

            return;
        }

        /** @var list<string> $paths */
        $paths = $finder->getPaths();

        /** @var list<string> $extensions */
        $extensions = $finder->getExtensions();

        Handlers\Views\MissingViewHandler::init($paths, $extensions, $report);
    }

    /**
     * Resolve the booted app's view factory class and hand it to MissingViewHandler
     * so the view() helper can narrow past the stub's contract fallback.
     *
     * Passes the resolved class or null (unbound / threw / non-standard) so the
     * handler always overwrites — never leaks — a prior app's binding in a reused
     * process. Null falls back to the stub's contract type. Unlike
     * initMissingViewHandler(), no warning is emitted: this is bonus type narrowing,
     * not an opt-in diagnostic.
     */
    private function initViewFactoryHandler(?\Illuminate\View\Factory $factory): void
    {
        Handlers\Views\MissingViewHandler::initViewFactory($factory instanceof \Illuminate\View\Factory ? $factory::class : null);
    }

    /**
     * Compile the analyzed application's Blade templates into shadow PHP files and add them to this
     * run: the shadows for analysis, the templates for reporting.
     *
     * Runs synchronously inside `__invoke()` because that is the only window in which a file can
     * still join the analysis — Psalm calls `Config::initializePlugins()` before it scans. The
     * templates join it as reportable files (`Codebase::addReportableFiles()`), which Psalm applies
     * to scan-time and analysis-time issues in every process.
     *
     * Its per-run state (the Blade registries, `RuntimeHelperVisibility`) is reset in
     * `resetInvocationState()`; the compile itself starts from the manifest on disk, whose
     * fingerprints carry the Laravel version, the plugin version, and the booted `BladeCompiler`'s own
     * registration surface (see `Blade\CompilerEnvironment::describe()`).
     *
     * @param Blade\Annotate\AnnotateRequest|null $annotate the annotate codemod driving this run, told why
     *                                                Blade disabled itself
     *
     * @return bool whether the boot actually activated: false means it degraded with a warning and
     *              published nothing, so no Blade handler may register
     *
     * @throws Blade\BladeDisabledException when Blade disabled itself and `failOnInternalError` is on
     */
    private function initBladeAnalysis(PluginConfig $pluginConfig, \Psalm\Progress\Progress $output, ?Blade\Annotate\AnnotateRequest $annotate): bool
    {
        $registrar = new Blade\PsalmShadowRegistrar(ProjectAnalyzer::getInstance());

        $bootstrapper = new Blade\BladeBootstrapper(
            ApplicationProvider::getApp(),
            $registrar,
            $output,
            $pluginConfig->bladeCacheDir,
            collectDataIncludes: true,
            failOnInternalError: $pluginConfig->failOnInternalError,
        );

        if (!$bootstrapper->boot()) {
            $disabled = $bootstrapper->disabled();

            if ($disabled instanceof \Psalm\LaravelPlugin\Blade\BladeDisabledException) {
                $annotate?->publishError($disabled->getMessage());
            }

            // Blade is opt-in: a run that silently lost it would pass CI with zero template findings.
            if ($disabled instanceof \Psalm\LaravelPlugin\Blade\BladeDisabledException && $pluginConfig->failOnInternalError) {
                throw $disabled;
            }

            return false;
        }

        // #1551: the helper files the boot `include`d are reachable from no project file, so Psalm
        // would never scan them and RuntimeHelperVisibility would have no storage to read. Queued
        // here rather than inside BladeBootstrapper to keep the bootstrapper free of a Bootstrap\
        // dependency; both halves are needed, the deep scan alone changes nothing.
        $helperFiles = ApplicationProvider::runtimeDeclaredFunctionFiles();
        $registrar->queueFilesForScanning($helperFiles);
        Blade\RuntimeHelperVisibility::init(
            $helperFiles,
            ApplicationProvider::runtimeDeclaredFunctionIds(),
            ApplicationProvider::runtimeDeclaredConstants(),
        );


        return true;
    }

    /**
     * Single call site for `$app->make('view')`, resolved once in __invoke() and
     * shared by initMissingViewHandler() (opt-in diagnostics) and
     * initViewFactoryHandler() (always-on type narrowing).
     */
    private function resolveViewFactory(Application $app, \Psalm\Progress\Progress $output): ?\Illuminate\View\Factory
    {
        if (!$app->bound('view')) {
            return null;
        }

        try {
            // ContainerHandler types this as Factory, but an application may rebind 'view' to any class.
            /** @psalm-var mixed $factory */
            $factory = $app->make('view');
        } catch (\Throwable $throwable) {
            // A throwing 'view' binding (e.g. a closure needing runtime-only state a
            // degraded boot never prepared) must degrade this one feature, not escape
            // to __invoke()'s outer catch and disable the whole plugin — the same
            // per-probe policy FacadeMapProvider::init() applies to facade roots.
            // Keep the real cause reachable for --debug runs.
            $output->debug("Laravel plugin: resolving the 'view' binding threw: {$throwable->getMessage()}\n");

            return null;
        }

        if (!$factory instanceof \Illuminate\View\Factory) {
            return null;
        }

        return $factory;
    }

    private function buildSchema(PluginConfig $pluginConfig): void
    {
        // Laravel Zero boots an application, and illuminate/database is optional there.
        if (!\class_exists(\Illuminate\Database\Schema\Builder::class)) {
            return;
        }

        $app = ApplicationProvider::getApp();

        // Defensive guard: getApp() is typed as Illuminate\Foundation\Application, but
        // alternative bootstraps (e.g. trimmed-down Testbench builds) may return an
        // implementation that lacks databasePath(). Skip the migration build rather
        // than fatal-erroring inside MigrationSchemaBuilder.
        if (!\method_exists($app, 'databasePath')) {
            return;
        }

        $codebase = ProjectAnalyzer::getInstance()->getCodebase();
        $cache = new Handlers\Eloquent\Schema\MigrationCache(self::getCacheLocation($pluginConfig));

        $aggregator = (new Handlers\Eloquent\Schema\MigrationSchemaBuilder($app, $codebase, $cache))->build();

        SchemaStateProvider::setSchema($aggregator);
    }

    public static function getAliasStubLocation(PluginConfig $pluginConfig): string
    {
        return self::getCacheLocation($pluginConfig) . \DIRECTORY_SEPARATOR . 'aliases.phpstub';
    }

    public static function getCacheLocation(PluginConfig $pluginConfig): string
    {
        $dir = $pluginConfig->cachePath;

        if (!\is_dir($dir) && !\mkdir($dir, 0777, true) && !\is_dir($dir)) {
            throw new \RuntimeException("Cache directory '{$dir}' does not exist and could not be created.");
        }

        return $dir;
    }

    /** @psalm-mutation-free */
    private function getProgress(RegistrationInterface $registration): \Psalm\Progress\Progress
    {
        // $registration->codebase is available/public from Psalm v6.7
        // see https://github.com/vimeo/psalm/pull/11297 and https://github.com/vimeo/psalm/releases/tag/6.7.0
        if ($registration instanceof \Psalm\PluginRegistrationSocket) {
            return $registration->codebase->progress;
        }

        return new \Psalm\Progress\DefaultProgress();
    }
}
