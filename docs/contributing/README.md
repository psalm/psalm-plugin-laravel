---
title: Contributing
nav_order: 7
has_children: true
---

# Contributing

## How the plugin works

The plugin boots a Laravel application, then hooks into Psalm's event system to override type inference for Laravel APIs.

The app is needed at boot time to read config values (e.g. `auth.php` guards), resolve facade aliases via `AliasLoader`, and load service providers.
When run inside a Laravel project, the plugin loads the project's own `bootstrap/app.php`, so it sees the real config, routes, and providers.
When no `bootstrap/app.php` is found (e.g. analyzing a Laravel package, or running the plugin's own tests), it falls back to [Orchestra Testbench](https://github.com/orchestral/testbench) which provides a minimal Laravel app skeleton.

The skeleton is not the app that will use the package, so on the fallback (`ApplicationProvider::getBootMode() === 'testbench_fallback'`) the plugin does not type:

- config values: the two config handlers are not registered unless [`resolveConfigReturnTypes`](../config.md#resolveconfigreturntypes) is `true`
- the auth user model: `Auth::user()` and the guards' `user()` are typed as `Illuminate\Contracts\Auth\Authenticatable|null`, `Request::user()` stays `mixed`

Guard classes (`auth('web')`) and container bindings are still read from the skeleton. In every boot mode, a contract bound to another vendor's `@internal` class resolves to the contract itself. Rationale: [decisions](decisions.md#a-package-boot-types-no-config-values-and-no-user-model-2152).

See `ApplicationProvider::doGetApp()` for the resolution logic.

```mermaid
flowchart TD
    A["Plugin::__invoke"] --> B["Parse PluginConfig from psalm.xml"]
    B --> C["Boot Laravel app\n(ApplicationProvider::bootApp)"]
    C --> D["Build migration schema\n(only if columnFallback=migrations)"]
    D --> E["Init facade→service map\n(FacadeMapProvider)"]
    E --> F["Init translation / view / env handlers\n(from booted app state)"]
    F --> BL["Compile Blade templates into shadow files\n(only if &lt;blade /&gt;)"]
    BL --> G["Register handlers\n(Plugin::registerHandlers)"]
    G --> H["Register stubs\n(Plugin::registerStubs)"]

    H --- stubs["
        stubs/common/ (types + taint annotations)
        versioned dirs, ascending (e.g. stubs/12.42.0/, stubs/13.5.0/, stubs/13.8.0/)
        stubs/gated/mail-address-sinks/ (only when no installed CRLF guard covers mail addresses)
        stubs/integrations/carbon/ (when nesbot/carbon is installed)
        aliases.phpstub (generated here from AliasLoader: one class_alias() line per alias)
    "]

    I["Psalm scans all project files"] -.->|afterCodebasePopulated| J["ModelRegistrationHandler"]
    I -.->|afterCodebasePopulated| K["Eloquent Builder subclass fix-ups:\nBuilderNativeStaticReturnTypeHandler (native ': static' return on Eloquent Builder subclasses becomes docblock 'static')\nBuilderFluentReturnHandler (sets probably_fluent on self/static-returning builder methods, #1448)"]
    I -.->|afterCodebasePopulated| RCP["RelationCallbackParamsHandler (registers a params provider per Eloquent Builder, Model and Eloquent Collection subclass, #1676, #1945, #1778)"]
    I -.->|afterCodebasePopulated| FMB["FactoryModelBindingHandler (injects @extends Factory&lt;TModel&gt; on bare factory subclasses, #780, then synthesizes a TCount template on every user factory subclass that keeps Laravel count semantics, so the count rides the concrete class, and marks it in the shared FactoryCount service, #2188)"]
    I -.->|afterCodebasePopulated| FUM["FactoryUserMethodCountProvider (registered after FactoryModelBindingHandler, so it sees the marks: attaches the user-method count answers to every marked class, #2188)"]
    I -.->|afterCodebasePopulated| FRM["FactoryRelationMethodProvider (registers its has{Relation}() / for{Relation}() return-type + params closures on Factory and every descendant, #2215)"]
    I -.->|afterCodebasePopulated| RWM["RedirectWithMethodProvider (registers its with{Key}() return-type + params closures on RedirectResponse and every descendant)"]
    I -.->|afterCodebasePopulated| JRC["JsonResourceCollectionHandler (registers its collection() return-type closure on JsonResource and its direct subclasses)"]
    I -.->|afterCodebasePopulated| FSP["FacadeStubPrecedenceHandler (drops conflicting facade @method pseudos when the plugin ships a real stubbed static method, or when the stub's @mixin target has that public method)"]
    I -.->|afterCodebasePopulated| FTF["FacadeTaintForwardingHandler (copies taint sinks from a facade's forwarding target onto its @method pseudo-methods)"]
    I -.->|afterCodebasePopulated| RCS["RedeclaredClassSealHandler (restores the sealAllMethods / sealAllProperties defaults on stub-re-declared classes whose __call / __get rejects unknown names)"]
    I -.->|afterCodebasePopulated| FDU["FluentDescendantUnsealHandler (lifts the sealAllMethods default from untagged Fluent descendants, vendor packages included, that still run Fluent::__call)"]
    I -.->|afterCodebasePopulated| CLI["CliOnlyConsoleCodeHandler (sets Psalm's cli_only on Command, Migration and Seeder and every subclass of them; at beforeAnalyzeFile it also marks migration files and routes/console.php CLI-only, #2298)"]
    I -.->|afterCodebasePopulated| BCF["Blade CompileFailureReporter (only if a template failed to compile: reports BladeCompileError once Psalm knows the files passed on the command line, which it does not at plugin boot)"]
    J --- models["
        Discover Model subclasses
        Register per-model property/method closures:
        relationship > factory > accessor > column
    "]
```

The whole `__invoke` body is wrapped in a try/catch: on any internal error the plugin reports a warning and disables itself for the run (or rethrows when `failOnInternalError` is set). See `src/Internal/InternalErrorReporter.php`.

Bootstrap failures are a special case: `ApplicationProvider` swallows a `bootstrap()` throw to keep the run alive (one bad `config/*.php` must not disable the plugin), so they never reach the try/catch above. `Plugin::__invoke` checks `ApplicationProvider::getBootstrapError()` right after boot and routes it through `InternalErrorReporter::reportDegradedBoot()`: a "degraded mode" warning by default, or escalation to the regular internal-error path when `failOnInternalError` is set (issue #1096). Note that Psalm's `--no-progress` flag installs a `VoidProgress`, which silences all `Progress::warning()` output, including these.

### Blade template analysis

Behind [`<blade />`](../config.md#blade), `Plugin::initBladeAnalysis()` compiles every `*.blade.php` file under the booted app's view paths into a PHP shadow file and registers the result with the run. Handlers then type the shadows, check `view()` call sites against template contracts, carry taint into templates and relocate shadow issues onto the template. [Blade Analysis Internals](blade.md) documents each stage:

| Stage | Where |
|---|---|
| Discovery, compilation, registration, degradation, worker ownership | [Pipeline and lifecycle](blade.md#pipeline-and-lifecycle) |
| Which Blade handler registers on which gate | [Handler registration](blade.md#handler-registration) |
| Shadow cache, invalidation, inspecting a shadow | [Shadow cache](blade.md#shadow-cache) |
| Ambient variables, class component seeding, runtime helpers | [Template typing](blade.md#template-typing) |
| Contracts, composer keys, read sets | [Contracts and read sets](blade.md#contracts-and-read-sets) |
| `view()` data and component properties as taint | [Taint bridge](blade.md#taint-bridge) |
| Plain text output taint exemption | [Plain-text output](blade.md#plain-text-output) |
| Shadow issue to template issue | [Issue remapping](blade.md#issue-remapping) |
| `blade:annotate` | [Annotation implementation](blade.md#annotation-implementation) |

Changing which Blade handlers `Plugin::registerHandlers()` registers, or their gates, updates the table under [Handler registration](blade.md#handler-registration) in the same PR.

## Getting started

```bash
git clone git@github.com:psalm/psalm-plugin-laravel.git
cd psalm-plugin-laravel
composer install
composer test        # lint + psalm + unit + type tests
```

## Running tests

```bash
composer test          # full suite (lint + psalm + unit + type)
composer test:unit     # PHPUnit unit tests only
composer test:type     # type tests only (psalm-tester)
composer psalm         # self-analysis of plugin source
composer test:app      # creates a fresh Laravel project, scaffolds common class types (`make:xxx`), installs the plugin, and runs Psalm on the result
LARAVEL_INSTALLER_VERSION=12.12.2 composer test:app # run over a specific Laravel version

# single test file
./vendor/bin/phpunit tests/Unit/PluginConfigTest.php
./vendor/bin/phpunit --filter=AuthTest tests/Type/
```

### Measuring a PR on real-world apps (`/psalm-delta`)

Maintainers can comment `/psalm-delta` on a PR to run the plugin's base and head on the apps in [`bin/ci/test-apps.yml`](../../bin/ci/test-apps.yml) and get a sticky comment with the per-app issue delta. It is informational and never fails the PR.

- `/psalm-delta` runs the `default` group plus the groups and flags that `paths:` in the registry declares for the files the PR changes: a change in `src/Handlers/Eloquent/` adds the `eloquent` group, a change in `src/Blade/` adds `blade --blade`. `/psalm-delta default` runs only the `default` group.
- A zero delta proves something only if the selected apps use the feature. Search the apps for the changed method first, and name the ones that call it: `/psalm-delta unit3d skuul`.
- `/psalm-delta octane vito` adds group tags and app names to `default` (spaces or commas). Pick the groups that exercise your change, e.g. `ai` for `laravel/ai` stubs, `blade` for view resolution or view taint, or `filament` for Filament-heavy code.
- `/psalm-delta all` runs every app; `/psalm-delta help` replies with the groups and their apps.
- A token starting with `--` is a flag for `psalm-laravel analyze` on both sides of every selected app, e.g. `/psalm-delta blade --blade` runs `default` plus the `blade` group with Blade template analysis on, and `/psalm-delta --find-dead-code` reports unused code (`UnusedClass`, `PossiblyUnusedMethod`, ...) that `psalm.xml` disables. `--find-unused-psalm-suppress` and `--find-unused-variables` likewise turn on Psalm reports that `psalm.xml` disables (suppressions made redundant, unused variables and params). `--experimental` enables the [experimental opt-in rules](../config.md#experimental) to measure their false-positive rate, and `--plugin-option=modelProperties.columnFallback=none` shows how much model typing depends on migration parsing. Flags are case-sensitive; group and app names are not. Accepted flags are those declared under `flags:` in `bin/ci/test-apps.yml` (add one there to allow it) plus any `--plugin-option=KEY=VALUE`, e.g. `/psalm-delta blade --blade --plugin-option=findMissingViews=true`. A flag the base plugin predates crashes the base side.

To reproduce locally (needs `yq`), run `bash bin/ci/delta.sh --apps "octane vito" <pr-branch>` (flags go in the same string: `--apps "blade --blade"`).

## Code style

- PER Coding Style 3.0 (powered by php-cs-fixer: run `composer cs` to apply fixes)
- Explain decisions and ideas in comments

```bash
composer cs     # auto-fix style issues
composer rector # run rector refactoring
```

## How to add a stub

Stubs override Laravel's type signatures. Place them in:

- `stubs/common/`: shared across Laravel versions (includes both type stubs and taint annotations)
- `stubs/<version>/`: version-specific overrides, loaded when the installed Laravel is `>=` the dir name (`version_compare`). Both major-only (`stubs/13/`) and patch-level (`stubs/13.8.0/`) names work
- `stubs/gated/<name>/`: declarations loaded only when the plugin decides so at registration time. `mail-address-sinks/` holds the `header` sinks on mail address arguments (`Mailable` and `MailMessage`), loaded only while neither laravel/framework (12.60+, 13.10+) nor symfony/mime (6.4.40+, 7.4.12+, 8.0.12+) rejects CR/LF in addresses (`src/Internal/MailAddressGuard.php`, CVE-2026-45067). A version dir cannot do this, because a later stub cannot remove a sink from a same-named parameter. The gated files repeat the full class header and the identical signatures and docblocks of their `stubs/common/` twin, plus the sinks; `MailAddressSinkStubParityTest` fails on any drift.
- `stubs/integrations/<package>/`: optional stubs for third-party packages, gated on the package being installed. Carbon's stubs load on every installed Carbon version (`src/Stubs/CarbonStubProvider.php`); `laravel-ai/` is one flat directory, see [the gate](#the-laravelai-integration-gate).

Rules:
- Verify signatures against actual Laravel code (not against Laravel PHPDoc or method signatures)
- Add a type test in `tests/Type/tests/` to prevent regression
- For taint annotations, see [Taint Analysis Stubs](taint-analysis.md)
- A closure parameter whose callback runs bound to another object (`Artisan::command('x', function () { $this->comment(); })`) is typed with `@param-closure-this \Foo $callback` on the stubbed method, not a handler. A facade needs a real static method in its stub for this: `@method static` cannot carry the tag, and `FacadeStubPrecedenceHandler` drops the generated pseudo-method when the stub declares a real one. A `static` closure stays `InvalidScope`, which matches runtime.

### The `laravel/ai` integration gate

`LaravelAiIntegration::isEnabled()` (laravel/ai `>=1.0.0 <2.0.0`) is the only version check. `stubs/integrations/laravel-ai/` is one flat tree of namespace subdirectories mirroring `Laravel\Ai\` (`Contracts/`, `Responses/`, ...): a new stub goes at the path of the class it redeclares. Four things load behind `Plugin::laravelAiIntegrationEnabled()` and must stay in lockstep, because a partial set is a silent half-integration:

1. The stubs, via `Plugin::optionalIntegrationStubs()` / `StubFileFinder::integrationStubs()`.
2. `Handlers\Ai\LlmOutputTaintHandler` (`Plugin::registerHandlers()`): property-read sources that docblocks cannot express ([why](taint-analysis.md#property-source-pattern-response-text-handler-required)).
3. `Handlers\Ai\PromptGuardTaintHandler` (`Plugin::registerHandlers()`): exempts a `prompt()` / `stream()` call site whose agent middleware `handle()` carries `@psalm-taint-escape llm_prompt` ([mechanics](taint-analysis.md#how-the-prompt-guard-exemption-reads-an-escape-annotation)). Emission-time and stateless, so it needs no `resetInvocationState()` entry.
4. `Internal\PromptInjectionIssuePolicy` (`Plugin::__invoke()`): keeps Psalm's `TaintedLlmPrompt` error by default and suppresses it only for `<findPromptInjection value="false" />`. Without the stubs it could suppress a project's own `llm_prompt` annotations.

A new gated site calls `laravelAiIntegrationEnabled()` instead of copying the version check. A new integration follows the same shape: one shared `isInstalled()` + `satisfies()` gate used at every call site, stubs under a new `stubs/integrations/<package>/`. `LaravelAiIntegration::diagnostic()` reports the state, e.g. `enabled (laravel/ai 1.0.0; requires >=1.0.0 <2.0.0)`.

### Stub merging: how Psalm combines annotations

When **multiple stub files declare the same method on the same class**, Psalm reuses a single MethodStorage object and re-applies docblock parsing. The merging rules differ by annotation kind:

- **Type annotations** (`@return`, `@param`): last-loaded file wins (direct assignment `=`).
- **Parameter-level taint annotations** (`@psalm-taint-sink`, `@psalm-assert-untainted`): carry over for a re-declared method only onto a parameter of the SAME NAME (vimeo/psalm#12479). `FunctionLikeNodeScanner` rebuilds the parameter storages (`setParams([])`) and copies `sinks`, `value_sinks` and `assert_untainted` from the earlier declaration, keyed by parameter name, so an `html` sink in one stub plus an `sql` sink on the same parameter in a later stub reports both `TaintedHtml` and `TaintedSql`, and a later stub that omits the annotation keeps the sink. A parameter renamed in the later stub starts empty: the earlier sink and `@psalm-assert-untainted` are dropped (probed on Psalm 7.2.1). A re-declared free function is not merged this way: its last-loaded declaration replaces the earlier sinks.
- **Method-level taint annotations** (`@psalm-taint-source`, `@psalm-taint-escape`, `@psalm-taint-unescape`): all files accumulate (bitwise OR `|=` on the reused MethodStorage).

Splitting annotations for the same method across two stub files is therefore fragile: which type survives depends on load order, and a later stub cannot drop a parameter sink of an earlier one unless it renames the parameter. Always put all of them in the same file, and restate every `@psalm-taint-sink` and `@psalm-assert-untainted` when a re-declaration renames a parameter and for every re-declared free function.

When a **class stub and a trait stub** both declare the same method, Psalm creates **separate** MethodStorage objects, one per class/trait. There is no cross-merging: if `Connection.phpstub` overrides a method defined in `ManagesTransactions.phpstub`, the trait's annotations (including taints) are ignored for that method. To keep both type and taint annotations, put them on the class stub.

Registration order (`Plugin::registerStubs()`): all `common` files, then version dirs ascending, then `gated/mail-address-sinks` when `MailAddressGuard::isGuarded()` is false, then the optional integrations (`array_merge`). Since type annotations are last-loaded-wins, this order (not alphabetical path) decides overrides.

A stub that re-declares a class merges into the class's vendor file only when Psalm scans the vendor file first. Psalm records a scanned stub as the class's file and then never queues the vendor file. A class that nothing names before stubs load therefore ends up with only its stubbed members (#1616, upstream vimeo/psalm#12075). `Plugin::registerStubs()` queues every class a plugin stub declares (`StubFileFinder::declaredClassLikes()`) during plugin init, which runs before Psalm's main scan, so a partial stub can rely on its unstubbed vendor members resolving. The same init window queues the classes the container's bindings resolve to (`ContainerResolver::queueBoundClassesForScanning()`, once, after stub registration, results discarded so analysis reads the live container), because `app()` narrowing names them; the former scan hook on the Application/Container interfaces re-ran every `make()` on each visit (2-5 times per run) and queued the classes while stubs were registering, so Psalm scanned them as stubs. <!-- @todo-by https://github.com/vimeo/psalm/issues/12075 drop the class-queueing workaround description once Psalm queues the vendor file itself -->

#### `laravel/ai` parity checker, `@since` and `@stub-waive`

Psalm cannot see stub-versus-vendor drift ([why](taint-analysis.md#optional-third-party-integrations-stubsintegrationspackage)), so `bin/ci/check-laravel-ai-stub-parity.php` diffs the stubs against the installed package (no argument scans all of `stubs/integrations/laravel-ai/`). `tests/Unit/Ci/LaravelAiStubParityCheckerTest.php` pins the script's own checks.

- It compares native parameter/return types and each class's `implements` list (minus what the real parent supplies). Docblock narrowing beyond native types is expected, not drift.
- A real member the stub omits is reported as a taint-review tripwire, not a correctness failure: Psalm merges it in from the vendor class, but with no taint annotations.
- Properties need no gate: a stub property the installed class lacks is never reported, and a trait-provided property is covered by mirroring the class's `use` clause (see `Tools/SimilaritySearch.phpstub`).
- A real member the stub omits fails the run unless the class docblock waives it with `@stub-waive` (below); nothing is allow-listed in the script.

**`@since X.Y.Z`** tags anything a 1.x minor added after the `1.0.0` floor, so the checker skips it while the installed release is older. Method: tag its docblock. The tag also gates a method the older release already has but whose signature a later minor changed (e.g. an appended parameter): the checker skips that method's whole signature diff, and does not count it as compared, while installed < tag. `implements` / interface `extends` entry: one `@since X.Y.Z implements \Fully\Qualified\Interface` line per interface in the class docblock. Whole class: a standalone `@since X.Y.Z` line in its class docblock (reported as version-gated, not compared). A name or class the installed release lacks, or a class with no tag, is still reported.

**`@stub-waive`** lets a stub leave out a member that carries no taint or type value instead of restating it. In the class docblock, one line per member: `@stub-waive withMaxTokens() <reason>`, `@stub-waive $runtimeTools <reason>` or `@stub-waive implements \Fully\Qualified\Interface <reason>`. A trailing `*` waives a family by name prefix: `@stub-waive assert*() <reason>` (or `$prefix*` for properties). The `*` is a prefix marker only at the very end of a name (`*Timeout()` and `get*Timeout()` are not targets), and a bare `*` is an error, because a blanket waiver would delete the tripwire this tag exists to keep. Wildcards belong to the class docblock; in a docblock of a member the stub does declare, a bare `@stub-waive <reason>` instead waives drift of that member's own signature. The reason is mandatory (a tag without one fails the run), every waived member is still printed on its own line with its reason under "Waived by @stub-waive" (also when a wildcard covered it), and a waiver or wildcard that matches nothing (the member reappeared in the stub or left the vendor class) is reported as a `::warning::` so it gets deleted.

**Waive sparingly: the stubs are deliberately NOT partial.** The completeness rule is what found the real gaps in this integration's security review (`Promptable::withMessages()`, the classification question criteria and `AssistantMessage::__construct()` were each missing, and each was caught because a member was absent or unstubbed). A new member of a prompt-facing or response class is where a new sink or source lands, so those classes must keep failing CI until someone has reviewed the member. Waive a member only when its parameters cannot carry text toward a model and its return cannot carry text from one. Test doubles qualify (`fake()`, `isFaked()`, `assert*()` on `Audio`, `Image`, `Embeddings`, `Reranking`, `Classification` and `Promptable`), and so do builder setters that take only scalars or enums (`timeout()`, `limit()`, `withMaxTokens()`). Anything touching prompts, messages, tools, documents or responses does not qualify, even when it carries no annotation today: restate it. Do not widen a wildcard to cover a family you have not read member by member, and check each matched member against `vendor/laravel/ai/src` first, since a prefix also matches methods added later.

### Version-specific overrides (conditional stub loading)

A file in a version dir (`stubs/13.16.0/...`, loaded when installed Laravel `>=` that version) overrides the same-named `common` file **per method**. Multiple version dirs cascade ascending: per method, the highest dir `<=` the installed version wins; a method it doesn't redeclare falls through to lower dirs, then `common`. (Verified: with `common` + `12.6.0` + `12.8.0` all declaring `MessageBag::has`, `12.8.0` won; `missing()` declared only in `12.6.0` survived; `isEmpty()` came from `common`.)

Authoring an override:

- Declare only the changed methods; the rest merge from `common`.
- Repeat the `implements` clause (interface stubs: the `extends` list) verbatim, because a re-declaration resets Psalm's `class_implements` / `parent_interfaces` and silently strips contracts. Class `extends` and trait `use` survive, but copy the full header anyway to stay diffable against Laravel source.
- Types replace, parameter sinks and method-level taints accumulate (see "Stub merging"), so a version-dir override keeps the sinks of the method it overrides on parameters that keep their name; restate every `@psalm-taint-sink` and `@psalm-assert-untainted` when the override renames a parameter, and for a free function.

**Common vs version dir.** Return narrowing that holds across all versions (Laravel only improved its annotation) goes in `common`. A parameter widened by behavior present only in a newer Laravel (e.g. `firstOrNew`'s `values` taking `\Closure|array` only on 13) must go in the version dir: widening `common` would tell Psalm a call is valid that fatals at runtime on older versions (silent false negative).

### Testing version-specific stubs

A type test that asserts a `stubs/<version>/` override would fail on the lower cells of the CI matrix (`.github/workflows/tests.yml` runs `test:type` over the highest 12.x and 13.x), because the override does not load on the older Laravel. Gate such a test with a `--SKIPIF--` section so it runs only where the stub applies:

```
--SKIPIF--
<?php
require getcwd() . '/vendor/autoload.php';
\Tests\Psalm\LaravelPlugin\Type\LaravelVersion::skipBelow('12.42.0');
--FILE--
... assertion of the version-specific behavior ...
```

`LaravelVersion::skipBelow($version)` skips when the installed Laravel is older than the stub dir (`skipFrom($version)` does the reverse for behavior only on older lines). The `--SKIPIF--` script runs in a bare process from the project root, so it requires the autoloader via `getcwd()`. See `tests/Type/tests/Http/PendingRequestTest.phpt` for a worked example (the async HTTP client types are 12.42+).

## How to add a handler

Handlers implement Psalm event interfaces to override type inference.
Create the handler class in the appropriate `src/Handlers/` subdirectory, then register it in `Plugin::registerHandlers()`.
`CollectionGroupByKeyByHandler` specializes literal model attributes for collection `groupBy()` and `keyBy()` calls, nests `groupBy()` one level per selector of a literal list, and types the groups of a collection subclass without templates; unsupported forms defer to the stubs.
`BuilderValueHandler` types `Eloquent\Builder::value()`, `valueOrFail()` and `soleValue()` as the model attribute the literal column names (`@property`, accessor, cast or schema column). It shares the model lookup `ModelPropertyResolver::resolveQueriedModel()` with `BuilderPluckHandler`.
`ConditionableWhenHandler` narrows the return type of `Conditionable::when()`/`unless()`. `ConditionableCallbackParamsHandler` types their closure-literal callback params from the receiver and the `$value` narrowed to truthy/falsy. It is a params provider registered per host class, because params providers dispatch on the called class, not on the declaring trait.
Most taint handlers live under the Laravel feature directory whose API they cover (e.g. `Handlers/Eloquent/WhereColumnTaintHandler`); a stop-gap for an upstream Psalm bug that applies to every call site regardless of Laravel domain goes in `Handlers/Taint/` instead (e.g. `NamedArgumentTaintHandler`, vimeo/psalm#12252).
Comparisons of secrets (CWE-208) have no handler: Psalm's `TaintedTimingComparison` checks them, and the stubs only mark Laravel's secrets `secret_key` ([decision](decisions.md#timing-unsafe-comparisons-are-left-to-psalm-2396)).
`Tappable::tap()` has no handler: its `$callback is null` conditional return lives in `stubs/common/Support/Traits/Tappable.phpstub`. Older Psalm collapsed such a conditional return in a stub that re-declares a reflected method to a single branch (vimeo/psalm#11837; the issue's reproducer no longer collapses on Psalm 7.2); `CollectionRandomTest.phpt` and the `tap()` type tests pin that the stub resolves both branches.

`RelationCallbackParamsHandler` types the closure-literal callback of Eloquent relation-query methods (`whereHas()`, `has()`, `whereRelation()`, `withWhereHas()`, `whereHasMorph()`, ...):

- Registration and receiver: a params provider per Eloquent `Builder` subclass (params providers dispatch on the called class and carry no receiver). The receiver's model is recovered from the call node via a `beforeExpressionAnalysis` stash keyed by the first arg, as in `ConditionableCallbackParamsHandler`, for builder, custom-builder, static (`Model::whereHas()`) and Relation receivers.
- Contracts: plain slots get the related model's builder (its custom builder when it has one); `withWhere*()` slots get `Builder|Relation` (the closure also runs as the eager-load constraint); morph slots get `($q, $type)` over the literal types.
- Eager-load constraints (#1945): a literal `['posts' => fn ($q) => ...]` entry of `with()`, `withOnly()`, `Model::with()`, `load()` and `loadMissing()` (model or Eloquent Collection receivers, which is why providers are also registered per Model and Collection subclass) gets the Relation its dot-path key resolves to through a params answer that mirrors the literal: Psalm infers an untyped param from it (vimeo/psalm#17293) and checks a typed one against it, and the handler restores the param's declaration on every pass. Closure-valued `:columns` keys, repeated flattened paths, nested `loadMissing()` arrays and overridden `with()` delegates decline. See decisions.md.
- Aggregate constraints (#1778): the same params answer types a literal `['posts' => fn ($q) => ...]` (or `'posts as alias'`) entry of `withCount()`, `withSum()`, `withMax()`, `withMin()`, `withAvg()`, `withExists()`, `withAggregate()` and their `load*()` counterparts as the related model's builder, like a plain `whereHas()` slot. Dot paths, `:columns` keys and nested arrays decline.
- Declines: anything not provably one model's builder keeps the stub signature (union receivers, userland overrides of the method or of a method it delegates to, a related or owner model whose `newEloquentBuilder()` override yields no registered custom builder (docblock-only, interface or union return type), non-literal names or types, MorphTo on a dot path, a possible `static::class` leak, ...); the handler docblock lists them.

`BelongsToManyWithPivotHandler` adds the literal `withPivot()` and `withTimestamps()` columns to TPivotModel (`Pivot&object{role: string}`), typed from the pivot table's migration (`mixed` when unknown) through `Support\PivotColumnResolver`, which `RelationMethodParser` shares so callers of a relation method see the same shape. The parent's timestamp columns are dates only when the chain provably keeps the plain pivot and the app's `Date::use()` class is known. Behind `using(X::class)` it builds `X&object{...}` from X's own types first (#1998). It declines for a union receiver, a `$table` argument that may name a model class, and a factory called on another model (#1944). `ModelRelationReturnTypeHandler` keeps a relation method's own declared pivot shape for its callers.

`ArrGetHandler` types `Arr::get()` and `Arr::pull()` on a sealed array shape with a string-literal key, and after `Arr::pull()` drops the pulled key from a by-reference plain variable. The opt-in `ArrKeyNotFound` rule lives in `Rules\ArrKeyNotFoundHandler`, registered only under `findArrKeyNotFound`; both resolve the key through `Support\ArrKeyLookup`, so the rule and the inferred type cannot disagree.

`ArrSubsetHandler` keeps a sealed array shape through `Arr::except()`, `Arr::only()`, `Arr::exceptValues()` and `Arr::onlyValues()`, which the generic stubs in `stubs/common/Support/Arr.phpstub` and `stubs/12.46.0/Support/Arr.phpstub` would flatten into `array<TKey, TValue>`. Literal keys remove or keep exactly those shape keys (a list stays a list while its keys are still `0..k-1`); other keys and the `*Values()` methods make every key optional. `except()` deletes through `forget()`'s dot walk, so it declines for a dotted literal key and for keys that may be dotted while a shape value may hold an array. It answers only for a static call written with the class name on `Arr` itself (not an instance, `$class::`, `self::`/`static::`/`parent::` or a subclass), and only when the installed Laravel declares the method. An unpacked argument, an unsealed shape or a union of shapes, and a float or bool key literal also decline to the stub's generic answer.

`JsonResourceCollectionHandler` types `UserResource::collection($x)` as `AnonymousResourceCollection<UserResource>`, and `static::`, `self::`, `parent::` calls as the caller's class. Only a static call that names its class is answered; instances, class strings, other expression operands, dynamic method names and first-class callables keep Laravel's declared type, as does a resource that overrides `collection()` or `newCollection()`. It registers its return-type closure on `JsonResource` and its direct subclasses after population: Psalm asks the declaring class for an inherited `collection()`, but only the caller's class for `parent::collection()` from a direct subclass. `JsonResource` itself has no stub, since a re-declaration would turn off Psalm's inheritance checks on every resource subclass (decisions.md).

`ModelRelationMissingTypeArgumentsHandler` drops `MissingTypeArguments` on a registered model's native instance method return when the existing provider proves the exact relation and all its template arguments. It also accepts a bare PHPDoc return that names the same relation and matches native nullability in both its written and effective types. An analyzed trait declaration shares one diagnostic across its consumers, so every effective host and alias must pass the same proof. Delegation through a typed property retains the proven factory owner's model. A chained call keeps the proof when Laravel declares it fluent on the relation or the stock builder, unless a relation macro has its name; scopes, macros and unknown calls do not (`withTrashed()` and its siblings excepted). A custom builder that returns something else from a stock fluent method is not detected. Static methods, unproven receivers and unresolved pivot arguments also keep the diagnostic. The handler runs before Blade issue remapping and leaves unrelated PHPDoc, parameters and properties alone.

`FreshTimestampHandler` types `Model::freshTimestamp()` (`Date::now()` at runtime) as the app's configured date class (`Internal\ConfiguredDateClass`, shared with model casts, pivot timestamps and the `Date` facade), `mixed` when that class is no Carbon. It is registered for `Model` and the `HasTimestamps` trait (Psalm asks for the class declaring the method, which is the trait for a model), so a model that overrides the method keeps its own declared type.

`JsonEncodeTaintHandler` is a second `Handlers/Taint/` handler: core Psalm clears html from `json_encode()` with `JSON_HEX_TAG | JSON_HEX_AMP` but keeps the quoted-text taint by design, so this handler clears it for literal `JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP` (including the Blade `@json` directive's defaults). It is permanent, not a stop-gap: core rejected the has_quotes half (vimeo/psalm#12453).

### Experimental issue lifecycle

Experimental status changes an issue's default severity, never whether its handler or type inference runs. Keep the experimental policy list in `ExperimentalIssuePolicy` as the single source of truth; `PromptInjectionIssuePolicy` is a separate, integration-gated opt-out for the stable `TaintedLlmPrompt` issue. Both policies delegate to `Internal\DefaultIssueLevels`, which implements the safe setter Psalm lacks: it applies a default only when the project has no handler for that issue, and recognizes its own earlier default by object identity so a later invocation can refresh it when the flag flips. Any explicit issue handler owns the complete reporting policy, including its base level and scoped filters.

1. Introduce an experimental issue: register its handler normally, add its issue type to that internal list, and let the policy default it to `info` (or `error` when `<experimental value="true" />` is configured). Set `ERROR_LEVEL` on the issue class now, choosing the nearest Psalm core analogue and naming it in a one-line comment: the level is dormant while the policy owns the default, and applies unchanged at graduation.
2. Graduate an issue: remove it from the internal list. Psalm then gates it on its `ERROR_LEVEL` like its own issues: an `error` for projects at that level or stricter, `info` for looser ones. `tests/Unit/Internal/IssueErrorLevelTest.php` pins each level.
3. Withdraw an issue: remove its handler and issue class.

Do not add user-facing feature names or handler-registration gates. Do not overwrite or merge explicit issue handlers.

### Psalm hooks used by the plugin

Psalm processes code in phases. Each hook fires at a specific phase and has different data available.
Analysis hooks are hot paths, they fire on every matching expression. Scanning hooks fire once per class or once total.
Source of truth for which handler implements which hook: `Plugin::registerHandlers()` plus each handler's `implements` clause.

```mermaid
flowchart TD
    subgraph P1["Phase 1: Scanning (per class/trait/interface)"]
        A1["AfterClassLikeVisitInterface"]
    end

    subgraph P2["Phase 2: Codebase populated (fires once)"]
        B1["AfterCodebasePopulatedInterface"]
    end

    subgraph P3["Phase 3: Analysis (hot path, per file)"]
        direction TB
        C1["BeforeFileAnalysisInterface"] --> C2

        subgraph LOOP["repeats per statement / expression"]
            direction TB
            C2["BeforeStatementAnalysisInterface"] --> C3["BeforeExpressionAnalysisInterface"]
            C3 --> C4["Type/taint providers on the matched expression:
            FunctionReturnTypeProviderInterface
            MethodReturnTypeProviderInterface
            MethodParamsProviderInterface
            MethodExistenceProviderInterface
            MethodVisibilityProviderInterface
            property existence/type/visibility providers
            AddTaintsInterface / RemoveTaintsInterface
            RemoveCallTaintsInterface (call arguments and returns)"]
            C4 --> C5["AfterExpressionAnalysisInterface"]
            C5 --> C6["AfterMethodCallAnalysisInterface"]
        end

        C6 --> C7["AfterFunctionLikeAnalysisInterface"]
        C7 --> C8["AfterFileAnalysisInterface"]
    end

    subgraph P3B["Phase 3b: Taint graph resolved (main process, after the workers exit)"]
        E1["BeforeAddIssueInterface
        fires here for every taint issue,
        and inside the workers above for every type issue"]
    end

    subgraph P4["Phase 4: Run complete (fires once)"]
        D1["AfterAnalysisInterface"]
    end

    P1 --> P2 --> P3 --> P3B --> P4
```

### Registering handlers

There are two ways to register:

1. **Class-level** (most handlers): implement the interface, register via `$registration->registerHooksFromClass(MyHandler::class)` in `Plugin::registerHandlers()`
2. **Closure-level** (model property handlers): register via `$providers->property_type_provider->registerClosure(...)`, used by `ModelRegistrationHandler` to bind property handlers per-model after codebase is populated

Every class registration keeps the matching `require_once` beside
`registerHooksFromClass()`. For example, `PlainTextViewHandler` is registered
beside `ViewTaintBridge` only for an active Blade analysis with at least one
`<plainTextView>` selector, and never for annotation.

`ModelAggregateLoadHandler` (`AfterExpressionAnalysisInterface`) is the reference for flow facts: after a literal `$m->loadCount('x')` or `$m = M::withCount('x')->firstOrFail()` it writes `$context->vars_in_scope['$m->x_count']`, which Psalm's property fetch reads before any property provider, and it overrides the node type of a directly fetched chain (`M::withCount('x')->firstOrFail()->x_count`). Its only state is the set of aliases it recorded per variable id, so `$m->refresh()` can drop those facts without touching user narrowings; `reset()` clears it from `Plugin::resetInvocationState()`. It gates on the node class and method name before touching the codebase and declines (`null`) on anything not proven. See [Architecture Decisions](decisions.md), "Aggregate accessor proof".

`ModelAttributeTaintSourceHandler` (`AfterClassLikeVisitInterface` + `AfterExpressionAnalysisInterface`) turns a class-level `@psalm-taint-source <kind> $attribute` on a model into a source on every read of that attribute. At scan it stores the marks in `ClassLikeStorage::$custom_metadata`, which Psalm caches with the storage, so it holds no static state and needs no `reset()`. After a property read of a model it adds the nearest mark in the receiver's hierarchy to that read with `Codebase::addTaintSource()` ([why not `AddTaintsInterface`](taint-analysis.md#property-source-pattern-response-text-handler-required)).

#### Exempting one call site from a stub's taint sink

Prefer `RemoveCallTaintsInterface` when the call argument edge identifies the sink,
as for [plain text Blade output](blade.md#plain-text-output). For a finding
that needs sink context not exposed by the hook, narrow at emission time.
`ResponseFactoryTaintHandler` implements only `BeforeAddIssueInterface`,
matches the issue's journey tail against the sink's labels, checks the call
site again, and returns `false` to drop the finding. Expression level removal
(`RemoveTaintsInterface`) cannot express "this call site only" and leaks onto
shared flow edges. See [Architecture Decisions](decisions.md).

Such a handler has to be stateless, because the analysis hooks run in the worker
processes and taint issues are emitted only after those exit. Re-derive every fact
from the issue plus `Codebase::getStatementsForFile()`, which reads the parser
cache. The hook fires for every issue in the run, so bail on the issue class first
and only then do anything expensive. Every uncertain path returns `null` and keeps
the finding.

#### Dropping a false positive Psalm raises per receiver atomic

`Collections\EmptyCollectionLookupIssueHandler` (`BeforeAddIssueInterface`, registered from `registerHooksFromClass()` before `Blade\BladeIssueRemapHandler`) drops the `expects never` argument issue a lookup (`get`/`has`/`contains`/...) raises on an empty `Collection<never, never>` (#1814). It bails on the issue class, the method id and the message before it touches storage, then resolves the declaring method from storage (Laravel's collections only) and compares the quoted expected type with its parameter whose class templates are replaced by `never`; every miss returns `null` and keeps the issue. Stateless, so no `reset()`. Rationale and the rejected stub widenings: [Architecture Decisions](decisions.md), "Lookups on an empty collection".

See [Architecture Decisions](decisions.md) for design rationale, [Laravel Magic Call Patterns](laravel-magic-call-patterns.md) for how Laravel's __call/__callStatic chains work, [Psalm Type Syntax](types.md), [Docblock Annotations](annotations.md) and [Purity and Capabilities](purity.md) for Psalm references, [Blade Analysis Internals](blade.md) for template analysis behaviour, and [Debugging with Xdebug](xdebug.md) for stepping through handler code.

## External resources

- [Authoring Psalm Plugins](https://psalm.dev/docs/running_psalm/plugins/authoring_plugins/)
