---
title: Architecture Decisions
parent: Contributing
nav_order: 1
---

# Architecture Decisions

The decisions that set the strategy of the plugin. A decision belongs here only when it constrains work across features. The rationale, accepted gaps and dead ends of one handler or stub belong in its docblock, and an accepted gap is pinned by a `*KnownLimitation.phpt` test.

## Principles

1. **Silence over false positives.** Never report an issue, and never answer a type, the plugin is not certain about. Decline and leave Psalm's own inference in place.
2. **Cover the common patterns, not every edge case.** Laravel offers many ways to do the same thing.
3. **Developer experience over micro-optimization.** Complexity is fine when it is isolated.
4. **Permissive by default.** When a feature has a strictness spectrum, the least disruptive option is the default and stricter modes are opt-in.
5. **User declarations win.** A `@property`, `@method` or declared return type takes priority over plugin inference.

## Compatibility

- **Laravel:** the current and the previous major. A dropped major leaves in the next plugin major.
- **New errors in unchanged user code** need a major version or an opt-in config flag. Fixing a type that was wrong is exempt.
- **Types describe the current Laravel API.** A legacy form kept only for backward compatibility is not added to a type. A docblock that is wrong about current behavior is corrected.
- **Config names** describe what the user configures, not how the plugin works internally.

## Scope

- The plugin covers `laravel/framework` and the first-party packages of a default Laravel install. Magic of other packages belongs in their own plugins.
- Issues that Laravel conventions always cause are suppressed centrally in `SuppressHandler`. An issue that could be a real bug is never suppressed.
- Bugs of Psalm and Laravel are fixed upstream. A workaround is isolated, links its upstream issue and is removed when that closes.

## Mechanisms

- **Stubs first, handlers when a docblock cannot express the semantics.** A stub has no lifecycle, no state and no cost per call.
- **Static inference first.** The booted application is read only for what the code does not show: table names, casts, container bindings, facade aliases, macros.
- **Narrow by provenance, never by contract.** A method that always builds one concrete class may return that class. A value typed as a contract keeps the contract's surface.
- **Psalm decides reachability.** Entry points that Laravel calls by convention become references from their class, not suppressions, so dead classes are still reported.
- **Mutable collections stay invariant, paginators are covariant.** A collection is routinely written through, and an upcast to `Collection<int, Model>` would let the callee write another model into the caller's collection. Users declare `Collection<int, covariant Tag>` for a pivot result and `Collection<*, *>` for any collection. Covariant stubs were measured on 11 public apps: the value slot alone removed 32 reports and added 6, key and value removed 313 and added 15. Almost all of the difference is bare `Collection` parameters, which are Psalm's to accept (vimeo/psalm#13078).
- **Eloquent `diff()` and `intersect()` accept any model.** They match by primary key only, so comparing two different models is no longer reported.

## Taint

- **High confidence only.** A wrong escape hides real vulnerabilities and a wrong source teaches users to ignore reports. A missing annotation is better than either.
- **Sources are external input only.** Reads from cache, queue or session are not sources, because Psalm cannot follow data between requests.
- **Sinks are operations that are dangerous themselves.** Writing to a log or a cache is not a sink. Personal data in logs is the opt-in exception.
- **Exempt one call site when the issue is emitted, not in the taint graph.** A removal in the graph can land on an edge that unrelated calls share and hide their findings.

## Class Loading and Discovery

- **Every handler has a paired `require_once`** next to its registration in `Plugin`, `EloquentModule` or `CollectionsModule`. Psalm's `registerHooksFromClass()` calls `class_exists($handler, false)` and throws for a class that is not loaded yet.
- **Models are discovered from Psalm's codebase** in `AfterCodebasePopulated`, not from configured directories. Earlier hooks see only the direct parent of a class.
- **Per-run state has an idempotent `reset()`** called by `Plugin::resetInvocationState()`. Psalm reuses the PHP process, for example in the language server, and an `init()` that is skipped would leave the previous application's state in place.

## Per-Run Overrides

- **The transport between `psalm-laravel analyze` and the plugin is internal.** A public environment variable would silently change later runs, and it could not be withdrawn without a breaking change.
- **A setting must not change what Psalm persists in its cache**, because an override does not change the cache key. `blade` is the exception: it changes the set of analyzed files, so `analyze` adds `--no-reference-cache` whenever it is overridden. Classify a new key before adding it to `PluginOverrides::KEYS`.

## Performance

- The plugin stays within about 5% of the time and memory of a run without it.
- Work in a method or property handler does not grow with the size of the codebase: check the method name first and read storage last.
- Test time is the number of Psalm boots, not the number of tests. Share `--ARGS--` groups instead of deleting tests.
