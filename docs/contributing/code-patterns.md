---
title: Code Patterns
parent: Contributing
nav_order: 8
---

# Code patterns

Rules for writing handlers, stubs, and tests. Design principles: [Architecture Decisions](decisions.md).

## Choosing the mechanism

Stubs are the default: a stub has no lifecycle surface. Pick by failure shape:

| Failure shape | Mechanism |
|---|---|
| Static semantics, expressible in a docblock | stub in `stubs/common/` |
| Behavior valid only on newer Laravel | stub in `stubs/<version>/` (widening `common` is a silent false negative on the older floor) |
| Needs call-site context, argument flow, or config | handler |
| Whole-codebase per-model facts (schema, casts, relations) | `ModelMetadataRegistry` via `AfterCodebasePopulated` |

When an upstream Psalm limitation blocks every stub shape, record the probed alternatives and the chosen trade-off in the handler or stub docblock, and pin it with a regression test.

## Handlers

- **Decline with `null`, never emit a guessed type.** A non-null answer overrides Psalm's inference and issues, so a typo stops reaching `UndefinedMagicMethod` and a stub stops winning.
- **Gate a per-class method provider on the method name first.** Registration is per class, so Psalm offers the provider every method on that receiver (#1075).
- **A return type provider for a `@method` pseudo-method registers on the class declaring the tag, not on every subclass.** Psalm asks it with the subclass in `getCalledFqClasslikeName()`. Per-class registration is still needed for a mixin's `@method`, for a class without `__call`, for names served by `__call` with no `@method`, and for params providers.
- **Order per-expression bails cheapest first**: AST `instanceof`, `Identifier` name, `strtolower` lookup in a const map, then `$codebase`. Taint handlers also bail when `$codebase->taint_flow_graph === null` (never `instanceof` its `Psalm\Internal` class) and defer `Codebase::tracksTaintFlow()` until an expression matches, since it looks up suppressed issues on every call.
- **Resolve the receiver to exactly one known class or bail.** Union receivers, mixed atomics, and userland subclasses turn a narrowing into a false positive. Taint strips and sinks gate on the receiver, never only on the argument shape.
- **Answering for a facade `@method` pseudo-method needs BOTH the return type and params providers, gated on the same `methodExists()` lookup** (`with_pseudo: false` tells real from pseudo). A return type without params drives Psalm into `getMethodParams()` and fatals.
- **Static state holding booted-app or per-run facts gets `public static function reset(): void`, registered in `Plugin::resetInvocationState()`.** The plugin can be invoked again in one process (language server, tests), and the previous app's aliases and config would leak. Process-invariant caches need no reset. Per-file scratch state may clear inside its own hook.
- **Storage lookups that can run before a class is scanned or populated (`classlike_storage_provider->get()`, `classExtends()`, `getDeclaringMethodId()`) catch `\InvalidArgumentException|UnpopulatedClasslikeException`** and treat it as "not proven". An uncaught throw aborts the whole run.
- **Ancestry checks on a class name taken from an analyzed type use `ClassLineage::isA($codebase, $class, X::class)`; other storage lookups on it use `ClassLineage::storage()`.** Never `\is_a(..., true)` or autoloading `class_exists()` / `enum_exists()`: loading the analyzed file can turn a deprecation into an exception that crashes the run, drops model metadata, or disables the plugin (#1253, #1652). Both helpers also resolve a leading backslash and `class_alias()` names.
    - `\is_a()` is fine on a class the plugin already loaded itself.
    - Where a name may be unscanned (a string cast target), fall back to the runtime only when storage has no entry, autoload each name at most once per process, then check with `autoload: false` (`CastResolver::autoloadOnce()`). A second include of a half-loaded file is an uncatchable "Cannot redeclare" fatal.
    - Init-time code that runs before storage is populated wraps its autoloading check in `catch (\Throwable)`.
- **Register facade receivers three ways**: the service class, the canonical facade, and `FacadeMapProvider::getFacadeClasses()`. Psalm dispatches by exact FQCN, and apps that trim `Facade::defaultAliases()` would otherwise lose the handler.
- **Every `IssueBuffer::accepts()` passes the suppressed issues** (`$source->getSuppressedIssues()` in statement hooks, `$storage->suppressed_issues` in class-visit hooks), or `@psalm-suppress` cannot silence the issue.
- **Gate definitive negative judgments on `ModelMetadata::isComplete(SECTION_*)`.** An issue such as "this attribute does not exist" needs the section complete; positive enrichment may use partial metadata. A set section bit is authoritative even when the section is empty. Issue emitters also bail on an empty schema map, since dynamic migrations can hide columns.
- **Precompute lookup tables as `array<lowercase-string, true>` constants and memoize per-class results in a `reset()`-cleared static.** Hooks fire once per expression. See the [purity policy](purity.md#plugin-policy) for annotations.
- **A generic answer over the receiver's type arguments is built with `GenericReceiver::rebuild()`, never `new TGenericObject($class, $receiver->type_params)`.** A new object silently turns a `*` argument (`Relation<*, Post>`) into its bound and accepts writes the receiver rejects.
    - Pass the receiver atomic. In a return type provider get it from `GenericReceiver::of($event, $class)`, since the event hands over bare template params only.
    - Hand every pass-through slot the receiver's own Union, never a copy: `rebuild()` keeps a `*` only on identical Unions.
- **The class docblock says why this is a handler and not a stub**, cites the issue number, and adds "keep in sync" notes on hand-duplicated twin code.

## Stubs

- **Prefer a weak type over invented precision.** A confident wrong docblock is worse than `mixed`; leaving a method undeclared lets reflection fill it.
- **Fluent accumulators get fresh template parameters plus `@psalm-this-out`**, not the class's invariant templates: `collect()->push($x)` starts at `Collection<never, never>` and must widen per call.
- **Before generalizing a template return, dump what Psalm's Populator stores** (`template_extended_params` on a real fixture). Code keyed on the wrong storage silently does nothing.
- **After fixing one member of a family (Builder, Collections, relations), sweep the siblings by reusing the same resolver method.**

## Tests

- **A test of taint or an opt-in rule belongs in the suite that turns it on** ([tests/psalm/README.md](../../tests/psalm/README.md)). In `default` a `Safe*` test passes vacuously. Every new suite costs its own Psalm boot.
- **Write one "must stay silent" fixture per rule** listing every syntax shape that should defer, each line commented with the reason.
- **Name taint tests by outcome** (`Safe*`, `Tainted*`). Suffix an accepted soundness gap with `KnownLimitation`, with a docblock pointing at the source class's caveats.
- **Unit tests gate version-dependent behavior on a capability probe** (`class_exists(...)` or a behavior check, then `markTestSkipped()`), never a version number. Type tests use `// psalm-tester: requires laravel/framework ...` lines.
- **Behavior unobservable in process (issue emission, STDERR, whole-project rules) forks `vendor/bin/psalm` via Symfony Process** on a self-contained fixture:
    - `run()`, not `mustRun()`, with `--output-format=json --threads=1 --no-cache`.
    - The fixture ships a private-namespace `spl_autoload_register`, never the package autoloader.
    - Add a scenario to the shared `EmissionApp` fixture (one memoized run) before creating a new fixture project.
    - Put the captured output in assertion messages.
- **Reset handler statics via `ReflectionProperty` in `setUp()` / `tearDown()`, all interdependent statics together**, or tests become order dependent.
- **Pair every positive branch assertion with a negative one** for the other branch's output, or a fallback path can satisfy it.
- **Pure type-inference handlers are covered by type tests.** PHPUnit directories exist only for handlers with stateful internal logic.
