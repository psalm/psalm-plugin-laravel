---
title: Contributing
nav_order: 7
has_children: true
---

# Contributing

## Getting started

```bash
git clone git@github.com:psalm/psalm-plugin-laravel.git
cd psalm-plugin-laravel
composer install
composer test        # code style + psalm + unit + type tests
```

A shallow clone of a feature branch needs the root version stated. Psalm itself requires `psalm/plugin-laravel`, and Composer cannot guess a matching version there:

```bash
COMPOSER_ROOT_VERSION=4.x-dev composer install
```

### Running tests

```bash
composer test:unit   # PHPUnit unit tests
composer test:type   # type tests (psalm/tester suites)
composer psalm       # self-analysis of the plugin source
composer test:app    # create a fresh Laravel app, install the plugin, run Psalm on it
LARAVEL_INSTALLER_VERSION=12.12.2 composer test:app

# one test
./vendor/bin/phpunit tests/Unit/PluginConfigTest.php
composer test:type -- tests/psalm/application/fixtures/Auth/AuthTest.php
composer test:type -- --filter=pivot   # by path or title
```

The `Base check` workflow runs the changed test files of a `fix` or `feat` PR against `src/` and `stubs/` of the base branch, and warns when none of them fails there. It never blocks a merge. Locally, after a commit: `PR_TITLE='fix: x' php bin/ci/base-check.php origin/4.x`.

The `Silence check` workflow lists what a PR silences: suppressions, taint escapes, skipped or deleted tests, looser Psalm configs and grown baselines. It warns about a suppression without a reason, so write one behind the issue name: `@psalm-suppress MixedAssignment untyped data from an included file`. It never blocks a merge. Locally, after a commit: `php bin/ci/silence-check.php origin/4.x`.

Which suite a test belongs to: [tests/README.md](../../tests/README.md). Type test format: [tests/psalm/README.md](../../tests/psalm/README.md).

### Code style

PER Coding Style 3.0. `composer cs` fixes style issues, `composer rector` applies refactorings. Run both before you push.

### Measuring a PR on real apps (`/ecosystem-diff`)

A PR that changes the plugin (`src/`, `stubs/` or `composer.json`) is compared with its base automatically, on the `default` group of [`tests/ecosystem/apps.yml`](../../tests/ecosystem/apps.yml). A maintainer can comment `/ecosystem-diff` to run more apps. The result is one comment and never fails the PR. The tool is [psalm/ecosystem-diff](https://github.com/psalm/ecosystem-diff), its README explains the fields of the list and the report.

- `/ecosystem-diff` runs the `default` group plus what `paths:` in the list declares for the changed files. The automatic run skips `paths:` and so also Blade templates (`--blade`). Comment when the PR changes Blade or a feature that the default apps rarely use. `/ecosystem-diff octane vito` adds groups and apps to it. `/ecosystem-diff all` runs everything, `/ecosystem-diff help` lists the names.
- Flags go to `psalm-laravel analyze` on both sides, e.g. `/ecosystem-diff blade --blade`. Allowed are the ones under `flags:` in the list. A flag that the base does not know yet crashes the base side.
- Both sides run the newest Psalm release that their constraints allow. The report names it, so compare the counts of two reports only when it is the same.
- No difference proves something only if the selected apps use the feature. Search the apps for the changed method and name the ones that call it.
- Locally (needs `yq` 4): `tests/ecosystem/run --apps "octane vito" <pr-branch>`. `tests/ecosystem/run --self-check <ref>` runs one commit as both sides and must show no difference.

## How the plugin works

The plugin boots a Laravel application, then changes Psalm's inference through stubs and event handlers.

- In a Laravel project it loads the project's own `bootstrap/app.php`, so it sees the real config, providers and aliases.
- Without that file (a package, or the plugin's own tests) it uses an [Orchestra Testbench](https://github.com/orchestral/testbench) app. See `ApplicationProvider::doGetApp()`.
- The Testbench app is not the app that will use the package. There the plugin types no config values (unless [`resolveConfigReturnTypes`](../config.md#resolveconfigreturntypes) is `true`) and types the auth user as the `Authenticatable` contract. Gate new config or auth inference on `ApplicationProvider::getBootMode()`.

`Plugin::__invoke()` runs these steps in order:

1. Parse the config and set the default levels of experimental issues.
2. Reset all static state of a previous run (`resetInvocationState()`).
3. Boot the application.
4. Build the database schema from migrations, unless `columnFallback` turns it off or `illuminate/database` is not installed (Laravel Zero).
5. Build the facade map and initialize the handlers that read the application (translations, views, storage).
6. Compile Blade templates, with `<blade />` only. See [Blade Analysis Internals](blade.md).
7. Register handlers, then stubs.
8. Queue the classes behind container bindings for scanning. This runs last because it calls provider code.

Failures:

- An internal error disables the plugin for the run with a warning, or is rethrown under [`failOnInternalError`](../config.md#failoninternalerror) (`InternalErrorReporter`).
- Without an application to boot the same happens with a setup hint instead of the issue link (`TestbenchMissingException`): the class `Illuminate\Foundation\Application` does not exist, `bootstrap/app.php` returns something else, or there is no such file and no Testbench. The plugin does not include `bootstrap/app.php` when the class is missing: the file may belong to another framework.
- An application that fails to bootstrap does not disable the plugin. The run continues in degraded mode with a warning, or stops under `failOnInternalError`.
- `--no-progress` hides warnings sent only through Psalm's `Progress`. Do not rely on them for anything a user must see.

### Hook phases

| Phase | Hooks | Notes |
|---|---|---|
| Scan, once per class | `AfterClassLikeVisit` | parents and traits are not resolved yet; runs in scan workers |
| Codebase populated, once | `AfterCodebasePopulated` | all class storage is complete; runs in the main process before the analysis forks, so workers inherit what you set here |
| Analysis, per file and expression | `BeforeFileAnalysis`, `BeforeStatementAnalysis`, `BeforeExpressionAnalysis`, type, params, existence and visibility providers, taint hooks, `AfterExpressionAnalysis`, `AfterMethodCallAnalysis`, `AfterStatementAnalysis`, `AfterFunctionLikeAnalysis`, `AfterFileAnalysis` | hot path, in forked workers; static state does not reach the main process |
| Issue raised | `BeforeAddIssue` | in the worker for type issues, in the main process after the workers exit for taint issues |
| Run complete, once | `AfterAnalysis` | main process |

Which handler uses which hook: `Plugin::registerHandlers()` and the handler's `implements` clause.

## How to add a stub

A stub overrides Laravel's signatures. Prefer it over a handler whenever a docblock can express the behavior.

| Directory | Loaded |
|---|---|
| `stubs/common/` | always; types and taint annotations |
| `stubs/<version>/` | when the installed Laravel is at least that version (`stubs/13/`, `stubs/13.8.0/`) |
| `stubs/gated/<name>/` | when a check in `Plugin::registerStubs()` says so |
| `stubs/integrations/<package>/` | when the package is installed and supported |

Rules:

- Check signatures against Laravel's code, not against its PHPDoc.
- Add a type test in `tests/psalm/`.
- For taint annotations, read [Taint Analysis Stubs](taint-analysis.md).
- A callback that runs bound to another object gets `@param-closure-this \Foo $callback`, not a handler. A facade needs a real static method in its stub for this, because `@method static` cannot carry the tag.
- `stubs/gated/mail-address-sinks/` exists because a later stub cannot remove a sink. Its files repeat their `common` twins and add the sinks. Edit both; `MailAddressSinkStubParityTest` fails on drift.

### Stub merging: how Psalm combines annotations

Load order is `common`, version directories ascending, `gated`, integrations. When several stub files declare the same method of the same class:

- **Types** (`@param`, `@return`): the last file wins.
- **Parameter taint annotations** (`@psalm-taint-sink`, `@psalm-assert-untainted`): kept from the earlier file, but only for a parameter with the **same name** (vimeo/psalm#12479). They add up, so a later stub cannot remove a sink. A renamed parameter loses them.
- **Method taint annotations** (`@psalm-taint-source`, `@psalm-taint-escape`, `@psalm-taint-unescape`): all files add up.
- **A free function** is not merged. The last declaration replaces the earlier one with its sinks.
- **The `implements` list** of a class and the `extends` list of an interface: any re-declaration resets it, including what Laravel's own class declares.

Therefore:

- Copy the full class header from Laravel, above all the `implements` clause (for an interface, its `extends` list). Otherwise the class silently loses its contracts.
- Keep all annotations of one method in the same file.
- Restate every `@psalm-taint-sink` and `@psalm-assert-untainted` when a re-declaration renames a parameter, and for every re-declared free function.
- A class stub and a trait stub that declare the same method do **not** merge. The class wins and the trait's annotations are ignored, so annotate the class.
- A partial class stub is fine: members it leaves out come from the vendor class. The plugin queues every stubbed class for this, because Psalm otherwise never reads the vendor file of a class that has a stub (vimeo/psalm#12075). <!-- @todo-by https://github.com/vimeo/psalm/issues/12075 drop the queueing sentence once Psalm queues the vendor file itself -->

#### `laravel/ai` parity checker, `@since` and `@stub-waive`

Psalm does not compare a stub with the class it re-declares. `bin/ci/check-laravel-ai-stub-parity.php` does: it checks native types, `implements` lists and missing members against the installed package. A docblock that is narrower than the native type is expected.

- **`@since X.Y.Z`** marks what a release after `1.0.0` added or changed. The checker skips it on older versions. Put it in the docblock of the method or class. For an interface, use `@since X.Y.Z implements \Full\Name` in the class docblock.
- **`@stub-waive <member> <reason>`** in the class docblock allows a missing member: `name()`, `$name`, `implements \Full\Name`, or a prefix such as `assert*()`. In a member's own docblock, `@stub-waive <reason>` allows its signature to differ. The reason is required, and a waiver that matches nothing gives a warning.
- **Waive sparingly.** A missing member fails CI on purpose, because a new member is where a new sink or source appears. Waive one only when no parameter can carry text to the model and its return value cannot carry text from it, such as test doubles and scalar settings (`timeout()`). Never waive members that handle prompts, messages, tools, documents or responses.
- Check every member that a prefix matches. It also matches members added later.

### Version-specific overrides

A file in a version directory overrides `common` **per method**. For each method the highest directory that is not newer than the installed Laravel wins; methods it leaves out fall through to lower directories, then to `common`.

- Declare only the methods that changed, under the full class header.
- **`common` or version directory?** A more precise return type that is true on every version goes in `common`. A parameter that only a newer Laravel accepts goes in the version directory. In `common` it would accept a call that fails at runtime on older versions.

### Testing version-specific stubs

CI runs the type tests on the highest 12.x and 13.x, so a test for a `stubs/<version>/` override needs a gate:

```php
<?php
// psalm-tester: requires laravel/framework >=12.42.0

// ... assertion of the version-specific behavior ...
```

- `requires laravel/framework <12.42.0` does the reverse, for behavior of older versions only.
- Any Composer constraint works, also for PHP and other packages. See [Versions and optional packages](../../tests/psalm/README.md#versions-and-optional-packages).
- Example: `tests/psalm/default/fixtures/Http/PendingRequestQueryTest.php`.

### The `laravel/ai` integration gate

`LaravelAiIntegration::isEnabled()` is the only version check. These load together behind `Plugin::laravelAiIntegrationEnabled()`, because a partial set fails silently:

- the stubs in `stubs/integrations/laravel-ai/`, one tree that mirrors `Laravel\Ai\`;
- `LlmOutputTaintHandler` and `PromptGuardTaintHandler`;
- `PromptInjectionIssuePolicy`, the default level of `TaintedLlmPrompt`.

A new integration follows the same shape: one shared gate, used at every call site.

## How to add a handler

1. Create the class in `src/Handlers/<Feature>/` and implement the Psalm event interfaces. Read [Code Patterns](code-patterns.md) first.
2. Register it in `Plugin::registerHandlers()`: a `require_once` and `$registration->registerHooksFromClass()` side by side. Psalm does not autoload the class and throws without the `require_once`.
3. Give static state that depends on the application or the run a `reset()`, and call it from `Plugin::resetInvocationState()`.
4. Add type tests for what the handler answers and for what it declines.

- A taint workaround for a Psalm bug that affects every call site goes in `Handlers/Taint/`, not in a feature directory.
- Per-model property handlers are closures that `ModelRegistrationHandler` registers after the codebase is populated.
- Method params providers are called for the class of the receiver, not for the class or trait that declares the method. Register one per class after the codebase is populated, as `ConditionableCallbackParamsHandler` does.
- To record a fact about later code, such as "this relation count is loaded", write to `$context->vars_in_scope`. `ModelAggregateLoadHandler` is the example.
- A handler that changes which Blade handlers register, or when, also updates the [Blade handler table](blade.md#handler-registration).

### Exempting one call site from a taint sink

- Use `RemoveCallTaintsInterface` when the call argument identifies the sink, as [plain-text Blade output](blade.md#plain-text-output) does.
- Otherwise drop the finding in `BeforeAddIssueInterface`, as `ResponseFactoryTaintHandler` does. Do not use `RemoveTaintsInterface`: it works on an expression, and the removal leaks onto edges shared with other flows.
- Such a handler must be stateless. Taint issues are raised after the analysis workers exit, so nothing they stored is available. Derive every fact again from the issue and `Codebase::getStatementsForFile()`.
- The hook fires for every issue of the run. Check the issue class first, and return `null` (keep the finding) whenever something is uncertain.

### Experimental issue lifecycle

Experimental status changes only the default level of an issue. Its handler and type inference always run.

1. **Introduce:** register the handler as usual and add the issue to `ExperimentalIssuePolicy`. The default is then `info`, or `error` under `<experimental value="true" />`. Set `ERROR_LEVEL` on the issue class now, and name the closest Psalm issue in a comment. It takes effect at graduation.
2. **Graduate:** remove the issue from the policy. Psalm then applies its `ERROR_LEVEL`. `tests/Unit/Internal/IssueErrorLevelTest.php` pins the levels.
3. **Withdraw:** remove the handler and the issue class.

An issue handler in the user's `psalm.xml` always wins. Never merge with it or overwrite it, and do not add a config flag per experimental issue.

## Further reading

- [Architecture Decisions](decisions.md): the strategy behind the plugin
- [Code Patterns](code-patterns.md): how handlers, stubs and tests are written here
- [Laravel Magic Call Patterns](laravel-magic-call-patterns.md): how `__call` and `__callStatic` chains resolve
- [Psalm Type Syntax](types.md), [Docblock Annotations](annotations.md), [Purity and Capabilities](purity.md)
- [Debugging with Xdebug](xdebug.md)
- [Authoring Psalm Plugins](https://psalm.dev/docs/running_psalm/plugins/authoring_plugins/)
