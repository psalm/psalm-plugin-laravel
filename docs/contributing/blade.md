---
title: Blade Analysis Internals
parent: Contributing
nav_order: 10
---

# Blade Analysis Internals

Maintainer's overview of Blade template analysis. What users see, configure and can declare is in the user guide, [Blade Template Analysis](../blade.md). How one class works, and why, is in its docblock under `src/Blade/` and `src/Handlers/Views/`.

## Pipeline and lifecycle

`Plugin::initBladeAnalysis()` runs `BladeBootstrapper::boot()` during plugin init:

1. **Discover** every `*.blade.php` under `config('view.paths')` and the `loadViewsFrom()` namespaces outside `vendor/`.
2. **Compile** each template with the application's own Blade compiler into a standalone PHP file, the **shadow**. `MarkerPrePass` first puts a marker comment on each template line, which gives the line map. `PreludeBuilder` puts `@var` docblocks in front of the compiled output, so every variable the template mentions has a type.
3. **Collect facts**: declarations (`ContractParser`), variables the template reads, and includes that pass the scope on (`ViewReferenceCollector`).
4. **Register** the shadow for analysis and the template for reporting (`PsalmShadowRegistrar`).

Psalm then scans and analyzes the shadows, and the handlers below type them, carry taint into them and move their issues onto the template.

Rules that keep this working:

- **Boot is synchronous, inside `Plugin::__invoke()`.** A file can only join the analysis while Psalm initializes its plugins, before it scans.
- **The shadow is analyzed but never reportable.** Psalm's `TaintFlowGraph` drops flows that start in a reportable file that suppresses `TaintedInput`.
- **The template is reportable but never analyzed.** It is not PHP. Use `Codebase::addReportableFiles()`; a template added to Psalm's project files is scanned as raw PHP and reports twice.
- **Parse compiled output once.** `ParsedTemplate` is shared by the prelude, the contract and the include collector, and none of them may modify its statements.
- **Fill registries before Psalm forks.** Compilation runs before the scan, and the component and composer registries are built at `AfterCodebasePopulated`, so every worker inherits a complete copy. A static written during analysis never reaches the parent process.
- **Registries are static** because Psalm calls handlers statically. Each one needs a `reset()` in `Plugin::resetInvocationState()`.
- **Cast view names back to string.** A view name is used as an array key, and PHP turns `'123'` into an int, which a `string` parameter rejects under `strict_types`.
- **Psalm internals that differ between Psalm 6 and 7 go through `PsalmBridge`**, so porting to the other line stays in one file.

### Handler registration

Registered from `Plugin::registerHandlers()`. `$bladeActive` means shadows actually joined the analysis, never config alone (see [Degradation](#degradation)).

| Handler | Hooks | Gate | Role |
|---|---|---|---|
| `Blade\CompileFailureReporter` | `AfterCodebasePopulated` | a compile failure was recorded, even when `$bladeActive` is false because every template failed | reports `BladeCompileError` |
| `Blade\BladeIssueRemapHandler` | `BeforeAddIssue` | `$bladeActive`; registered last of the `BeforeAddIssue` handlers | [Issue remapping](#issue-remapping) |
| `Blade\RuntimeHelperVisibility` | `AfterCodebasePopulated` | `$bladeActive`; `init()` runs in `initBladeAnalysis()` | makes functions and constants declared at boot visible to shadows |
| `Blade\ComponentViewSeedHandler` | `AfterCodebasePopulated`, `AfterStatementAnalysis` | `$bladeActive` | types the view of a class component or Livewire component |
| `Blade\RawDeclarationHandler` | `BeforeFileAnalysis` | `$bladeActive` | reports `@var T $x = null` whose type excludes null |
| `Blade\ViewTaintBridge` | `AfterExpressionAnalysis`, `AfterStatementAnalysis` | `$bladeActive`, not for an annotate run; registered after `ComponentViewSeedHandler` | [Taint bridge](#taint-bridge) |
| `Blade\PlainTextViewHandler` | `BeforeFileAnalysis`, `RemoveCallTaints` | as `ViewTaintBridge`, and at least one `<plainTextView>` selector | [Plain-text output](#plain-text-output) |
| `Handlers\Views\ViewContractHandler` | `AfterCodebasePopulated`, `AfterStatementAnalysis` | `$bladeActive` and the project's own config enables Blade | [View data checks](#contracts-and-read-sets) |
| `Blade\Annotate\AnnotationCollector`, `Blade\Annotate\AnnotationWriter` | `AfterStatementAnalysis`, `AfterAnalysis` | `$bladeActive` and a valid annotate control file | [Annotation implementation](#annotation-implementation) |

Two order constraints:

- `BladeIssueRemapHandler` is last because Psalm stops at the first handler that returns a bool. A handler that drops an issue has to run before the remap rebuilds it.
- `ViewTaintBridge` follows `ComponentViewSeedHandler` because the seed replaces a variable's whole type and would drop the taint node.

### Degradation

- A failure disables Blade for the run with one warning, mirrored to STDERR because `--no-progress` discards Psalm's own warnings. [`failOnInternalError`](../config.md#failoninternalerror) turns it into an error. Finding no templates is not a failure.
- Degradation is all or nothing. Template facts are buffered and published only after the shadows are registered, and `registerShadowsForAnalysis()` comes after every call that can fail. Keep that order: a partly published run reports on templates that were never analyzed.
- One bad template does not disable the run. A compile or parse failure becomes [`BladeCompileError`](../issues/BladeCompileError.md); an unreadable template goes into one summary warning, with the causes under `--debug`.
- Compile failures are reported at `AfterCodebasePopulated`, not at boot. At boot Psalm does not know the files passed on the command line yet, and reads the empty list as "no filter".

## Shadow cache

[`cacheDir`](../config.md#cachedir) holds one PHP file per template generation and a `manifest.php` with the facts collected from it. A fresh template skips Blade and the parser, so a stale entry gives wrong results without any sign.

### Invalidation

The fingerprint covers the template text, `ShadowManifest::MARKER_PASS_VERSION`, the Laravel version, the installed plugin build, `short_open_tag`, and everything registered on the Blade compiler: directives, conditions, precompilers, component aliases, echo formats and so on (`CompilerEnvironment::describe()`).

- **Bump `MARKER_PASS_VERSION`** when the plugin writes a different shadow for the same source (marker pass, prelude, suppression injection), collects different facts from it, or changes the layout of a manifest entry.
- **Clear the cache after editing `src/` or `stubs/` locally.** The plugin build is recorded by Composer at install time and does not see local edits. Use `--clear-cache`, or delete a custom `cacheDir`. `--no-cache` does not help: the plugin then uses a persistent temp directory.
- **A new compiler input belongs in `CompilerEnvironment`.** An input that cannot be hashed (an invokable object, a captured object, a compiler subclass) makes the environment untrusted: Blade recompiles every template, and an entry is reused only when Blade's output is identical. Results stay correct, and `--debug` lists the inputs responsible.
- **Not covered: state that a directive reads while it compiles**, such as `config()`, a global, a static property or a property of the service provider.
- **Not covered: component metadata.** Blade reads a component's constructor parameters and the existing anonymous component templates while it compiles a tag. After adding a constructor parameter or a component template, templates that use the tag keep their old shadow until the cache is cleared.

### Cleanup

- **A deleted template** loses its shadow in the same run (`ShadowManifest::prune()`).
- **A replaced shadow** only loses its manifest entry, because another run can still read the file. `deleteUnusedShadows()` deletes it after at least 7 days without use. It lists the directory at most once a day; `last-cleanup` holds the time of the last pass.
- **The mtime of a shadow is its last use**, accurate to two days. Reusing or replacing a shadow updates it, but to a day ago: `psalm-mcp` starts over when a file it scanned was modified after its own start.

### Debugging a shadow

The file name is `<xxh3 of the absolute template path>-<fingerprint>.php`:

```bash
php -r "echo hash('xxh3', realpath('resources/views/profile.blade.php')), \"\n\";"
```

It is plain PHP: the prelude, then the compiled template. Use `--threads=1` when you `var_dump()` in a handler, because forked workers swallow output.

## Template typing

| Variable | Type |
|---|---|
| `$__env` | `Illuminate\View\Factory` |
| `$errors` | `Illuminate\Support\ViewErrorBag` |
| `$loop` | an object shape; `$loop->parent` is the enclosing loop or `null` |
| `$attributes`, `$slot` | `ComponentAttributeBag`, `ComponentSlot`, only in a **component view**: one that writes `@props` or `@aware`, or mentions `$attributes` or `$slot` |
| `$component` | nullable `Component`, only from the bookkeeping code of a `<x-...>` tag |
| anything else | `mixed`, unless the template declares it, a literal `@props` default gives its type, or the view belongs to a component |

- **A component view is recognized by its source, never by its path.** `components/` proves nothing about how a view is rendered.
- **A variable whose first mention is a plain top-level assignment is not declared in the prelude.** `@var mixed` in front of it would make Psalm forget narrowings such as `$has = $x !== null`.
- **The ambient classes are queued for scanning explicitly.** Psalm reads only the last of several stacked docblocks, so a class named only in the prelude is otherwise `UndefinedDocblockClass`. The same applies to classes that a vendor directive writes as a string literal (`ClassLiteralCollector`).
- **Component views** are typed from the class (`ComponentViewRegistry`) only when exactly one component returns the view by a literal name and no template renders it by name (`@include`, `@extends`). A class component also needs a compiled `<x-...>` tag somewhere, because `Component::data()` applies only on that path.
- **The seed goes on the prelude's sentinel**, the `Nop` that its closing tag parses to. Earlier, the prelude's `@var mixed` overwrites it; later, it undoes the template's own assignments.
- **A public component method without parameters** is an `InvokableComponentVariable` in the view, not a `Closure`. Declare `@var \Illuminate\View\InvokableComponentVariable<bool> $isActive`.
- **`RuntimeHelperVisibility` merges into shadows only.** Merging into project files would hide real `UndefinedFunction` issues. It runs after the scan, because an earlier merge ends up in Psalm's file storage cache and leaks into runs without Blade.

## Contracts and read sets

A **contract** is what a template declares with raw `@var` docblocks and `@props`. A **read set** is what it reads. `ViewContractHandler` compares both with each `view()` call site.

- **Walk a chain from the outermost call.** Expression hooks are post-order, so a check on the inner `view('x')` of `view('x')->with(...)` would report every variable as missing. `ViewCallChain` declines on any link it does not know.
- **`supplied` and `passed` are different sets.** Keys that Laravel or Livewire adds are in `ViewCallChain::$frameworkData`. They satisfy a declaration and never count as unused.
- **An open data set** (a spread, a dynamic key, `$mergeData`, a component's `render()`, or a view built in a private or protected method) disables only `MissingViewData`. Keys that are known are still type-checked.
- **A lower bound cannot prove a key unused.** `$$name`, `extract()` or a dynamic `compact()` makes the read set unknown, and `UnusedViewData` declines for the whole include chain. `get_defined_vars()` is not on that list, because Blade compiles it into every `@include`.
- **`MissingViewData` errs the other way.** A declared variable that the chain never reads is skipped, and a dynamic or unregistered include counts as not reading it: a missed report is cheaper than advice to pass an unused variable.
- **An include passes its scope only through the exact shape** `array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1])`. `@includeIsolated` and `@each` do not have it.
- **Composers are read, never run.** `ComposerSourceReader` finds the class and `ComposerKeyResolver` reads its literal `with()` keys. A key set may be too large but never too small, so any other use of `$view` makes it unknown and the view is skipped.
- **Names the template binds itself** (a `@foreach` alias, an assignment, a closure parameter) are read but never declared, neither by the contract nor by `blade:annotate`.
- **The dead-code report uses the read sets too.** `Handlers\References\ComponentReferenceHandler` marks the constructor of a class component and the public members that its view reads as used. When the view or its read set is unknown, all public members count. The handler registers for every run that looks for unused code, also without Blade analysis.

## Taint bridge

`ViewTaintBridge` connects PHP call sites to templates with Psalm's keyed taint stores. All store naming and every `Codebase` taint call stay in this class.

- One store per view name, one key per variable. Store nodes have no location, so a write from one worker and a read from another are the same node after Psalm merges the graphs.
- Each link of a chain writes only its own arguments. A later `with()` cannot remove an earlier write, so an overwritten key still reports.
- Class component data goes through the constructor parameters into the property nodes, so sanitizing in the constructor works. Do not write to the property node directly.
- A property node belongs to the class that declares it. One tainted tag therefore reports in every render of that class, and in every subclass that shares the property.

What flows, what is skipped and what over-reports, from the user's side: [Security coverage](../blade.md#security-coverage).

### Plain-text output

`PlainTextViewHandler` removes only the HTML and quote taints, and only on the argument edge of an `echo` or `print` in the selected shadow. Functions and classes declared in the template are skipped because they can be called from elsewhere. The index is keyed by shadow path, so an included file does not inherit the setting.

## Issue remapping

`BladeIssueRemapHandler` is the only way a finding in a shadow becomes visible. It rebuilds the issue on the template line, emits it again and drops the original.

- `BeforeAddIssue` is the only usable hook: Psalm calls it before it checks whether the file is reportable and whether the issue is suppressed.
- Issues are rebuilt by reflection, because many issue classes have further required constructor parameters. A parameter that cannot be resolved declines with `null`. Never throw here: the finding would be lost silently.
- Psalm's own suppressions around synthetic calls are lost on the way. This is the usual cause of a false positive that only templates have.
- An issue on the prelude goes to line 1 with the suffix ` (unmapped)`. `Mixed*` issues are dropped.
- `JourneyRemapper` rewrites every step of a taint trace. A step that cannot be mapped declines the whole issue.

### Compiler-generated code

`ShadowIssueRelocator` drops issues about code that the author did not write. Rules for a new drop:

- **Match the smallest shape**: the issue class, plus the message, the position or the selected text. Never drop a class that can also be the author's bug.
- **Prove that the compiler wrote it** by checking that the expression does not occur in the template source (`TemplateSnippetMatcher`). Compare the expression, not the line, because Blade wraps expressions but keeps their inside. When unsure, keep the issue.
- **Put the reason and the accepted loss in a comment** next to the drop, and add a test that the author's own version still reports.

Drops that also hide code written by the author, with no way to opt out:

- `MissingClosureParamType`, `MissingClosureReturnType`, `MissingPureAnnotation` on closures, and `UnusedVariable`: always.
- `UnevaluatedCode` after `return`, `throw` or `continue`.
- `$this`, `self::` and `static::` outside a class.
- Redundant or impossible conditions on `$attributes` and `$slot` (component views only), `$component` and `$errors`.
- `PossiblyNullPropertyFetch` on `$loop->parent`.
- An undefined `$this->property` in a Livewire view, because `__get()` serves computed properties.

livewire/blaze is switched off before compilation (`BladeBootstrapper::disableBlaze()`), because its generated code reports on nearly every component tag. Its compile-time validation does not run either.

## Annotation implementation

`psalm-laravel blade:annotate` ([usage](../blade.md#annotating-templates)) is the only path that writes to the user's source.

- **The gate is a marked control file** named by an environment variable (`AnnotateRequest`), not a config flag. The marker is checked again before writing, so a leftover variable cannot arm a normal run.
- **Analysis runs in one process.** `AnnotationCollector` keeps call sites in statics, which a forked worker would lose. The writer refuses to run when it saw no analysis.
- **A type is written only when every call site agrees** or one declaration covers them all. A wrong declaration is a false positive at every call site.
- **Read existing declarations with `ContractParser::rawDeclaredNames()`.** A second parser that binds names differently adds a duplicate on every run.

## Known limits

In addition to the [limits in the user guide](../blade.md#known-limits):

- **Include directives:** `@each` and `@component` data is not checked, nor is data passed in a variable. `@includeFirst` is checked against the first candidate that exists, and only when all candidates are literals. `@includeIsolated` needs Laravel 12.47.
- **A closure parameter hides a declaration.** A template that declares `$title` and also contains `fn (string $title) => ...` has no contract for `$title`.
- **`$component` is overwritten by a `<x-...>` tag.** View data with that name has the tag's type after the tag. Pass it under another name.
- **A non-Blade file in an earlier view root is not seen.** Laravel renders `widget.php` from the first root, and the check uses `widget.blade.php` from the second.
- **Component typing assumes the tag path.** `<x-dynamic-component>` and `Blade::renderComponent()` are not seen, and a controller that renders the same view does not supply the component's data.
- **`@props` defaults that stand for "not set"** give a type that is too narrow: `'icon' => false` types `$icon` as `bool`, and `[]` types it as `array`. Declare the real type with a raw `@var`.
- **A malformed component tag is a real `ParseError`** (`:value=""`, a stray closing tag). Laravel fails on it too.
- **A suppression for a dropped issue** reports `UnusedPsalmSuppress` under `--find-unused-psalm-suppress`. Remove the comment.
- **Some vendor directives still report** on their compiled code: Inertia's `@inertia` and `@inertiaHead`, Filament's `@endcapture`. Suppress them per template.
