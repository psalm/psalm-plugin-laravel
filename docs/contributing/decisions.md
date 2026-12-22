---
title: Architecture Decisions
parent: Contributing
nav_order: 1
---

# Architecture Decisions

Decisions made during development of the plugin. Contributors should follow these to keep the codebase consistent.

---

## Principles and Compatibility Policy

1. Silence over false positives: never report an issue the plugin isn't certain about
2. Cover the 80%: Laravel offers many ways to do the same thing; support the common patterns, not every edge case
3. Complexity is fine when it's well isolated
4. Stubs vs. handlers: prefer stubs when they cover 95% of cases (incl. using [conditional types](https://github.com/vimeo/psalm/blob/master/docs/annotating_code/type_syntax/conditional_types.md))
5. DX > micro-optimisations

### Static inference over runtime reflection

**Decision:** Prefer deriving types from Psalm's `ClassLikeStorage` and source code analysis. Use runtime reflection (booting the Laravel app via Testbench) only when the needed information is unavailable statically.

**Currently runtime:** Model table names (`getTable()`), model casts (`getCasts()`), container bindings, facade alias resolution, macro discovery (`Macroable::$macros` reflection).

**Currently static:** Relationships, accessors, migration schema parsing, stub overrides.

**Why:** Runtime reflection requires booting a real Laravel app, which adds startup cost, can fail in misconfigured projects, and couples the plugin to the user's environment. Static inference is faster, more predictable, and works in CI without a running app. But some Laravel conventions (dynamic table names, programmatic casts, container bindings) are only knowable at runtime.

### Work around Psalm bugs only when there's no upstream fix path

**Decision:** Prefer fixing issues upstream in Psalm. Only add a workaround in the plugin when:
1. The Psalm bug is confirmed and unlikely to be fixed soon, AND
2. The workaround is isolated (not spread across multiple handlers)

Document every workaround with a comment linking to the upstream issue.

**Why:** Workarounds accumulate tech debt and can mask the root cause. They also break silently when the upstream behavior changes. But waiting indefinitely for upstream fixes blocks real users.

### Breaking type changes require a major version bump or config opt-in

**Decision:** If a change causes new Psalm errors in existing user code (stricter return types, removed suppressions, new issue types), it must either:
1. Ship in a major version, OR
2. Be gated behind a config option that users opt into

Bug fixes (where the previous type was demonstrably wrong) are exempt.

**Why:** Users pin plugin versions and integrate Psalm into CI. A minor update that suddenly fails their build breaks trust and creates churn. The plugin should be a safe upgrade.

### Support current and previous Laravel major versions only

**Decision:** The plugin supports the two most recent Laravel major versions (currently 12 and 13). When a new Laravel major is released, the previous-previous version is dropped in the next plugin major release.

**Why:** Each supported Laravel version adds maintenance cost: version-specific stubs, conditional behavior, test matrices. Laravel's annual major release cycle means two versions covers the vast majority of active projects. Older versions receive security-only patches from Laravel and have a shrinking user base.

### New features default to permissive

**Decision:** When a new feature has a strictness spectrum (e.g. sealed properties, migration inference), the default should be the least disruptive option. Stricter modes are opt-in via config.

**Example:** `columnFallback="migrations"` (migration inference) is the default because it only adds property types; stricter behavior (such as Psalm's `sealAllProperties`) stays opt-in on the Psalm side.

**Why:** Users who install or upgrade the plugin should not be greeted with a wall of new errors. The plugin should improve analysis incrementally. Users who want stricter checking can enable it when they're ready.

### Narrow types enforce the current API

**Decision:** When a library keeps a legacy form working only for backward compatibility, the stubs type the current API, not everything the runtime still accepts. Never widen a deliberately narrowed upstream docblock to admit the legacy form. Narrow further when the upstream type is wider than its documented API. Example: Carbon's `diffForHumans()` `$syntax` is typed as the `CarbonInterface::DIFF_*` constants. `true` / `false` (Carbon 1's `$absolute`, kept by the `(int)` cast, `Constants/DiffOptions.php:33-34`) and arbitrary ints are reported.

**Boundary:** this applies to legacy or BC-only forms. A docblock that is merely inaccurate about current behavior (Carbon's `$timestamp` read type) is still corrected to the runtime type. Each such narrowing is a deliberate new report, so note it in the PR body and release notes.

### Plugin covers Laravel framework only, not third-party packages

**Decision:** The plugin provides type support for `laravel/framework` (Illuminate namespace) and first-party packages that ship with a default Laravel install. Third-party packages (Sanctum, Cashier, Livewire, Filament, etc.) are out of scope unless their model subclasses are naturally discovered.

**Why:** Third-party packages evolve independently, have their own type stubs, and may ship their own Psalm plugins. Supporting them would multiply the maintenance surface. The plugin's model discovery will pick up any `Model` subclass in the scanned codebase (including vendor), and the generic handlers work for those. But package-specific magic (e.g. Livewire's component properties) belongs in a package-specific plugin.

### Naming: describe what is configured, not how it works internally

**Decision:** Config elements should be named from the user's perspective.

**Example:** `<modelProperties columnFallback="migrations" />` instead of `<modelDiscovery source="static" />`.

**Why:**
- `modelProperties` says what is being configured (properties on models), not an internal concept (discovery)
- `migrations` is concrete: a Laravel dev immediately knows what it means
- `static` was ambiguous in a static analysis tool context (static analysis? unchanging? parsed from code?)
- Config names should not collide with related concepts: "Model directories" config (which *is* about discovery) sits right below

## Class Loading and Discovery

Plugin lifecycle: per-invocation state, handler class loading, and how model and container classes are discovered.

### Plugin invocation state

**Decision:** Mutable static state derived from the Laravel application, plugin XML, aliases, filesystem, Psalm Codebase, or files under analysis must have an explicit idempotent `reset()` and be reset by `Plugin::resetInvocationState()` before boot or any optional initialization branch.

**Why:** Psalm can reuse a PHP process (notably in the language server). An `init()` call is not a substitute: an optional feature may be disabled or a service may be absent on the next invocation, leaving a previous application's state live. App-independent immutable values may survive only when the owning class documents why their meaning cannot vary between applications or Codebases. Event-handler scratch state may instead use a reliable file/function lifecycle hook, with that lifecycle documented beside the cache.

### Handler files are loaded with explicit `require_once`, not via Composer autoload

**Decision:** `Plugin::registerHandlers()` `require_once`s every handler file by absolute path (`__DIR__ . '/Handlers/...'`) immediately before calling `$registration->registerHooksFromClass($handler)`. Do not replace this with `class_exists($fqcn, true)` or rely on PSR-4 autoload alone.

**Why:** `Psalm\PluginRegistrationSocket::registerHooksFromClass()` calls `class_exists($handler, false)` and throws unless the handler is already loaded. The registration API therefore deliberately refuses to invoke Composer autoloading. The paired `require_once` is the direct, deterministic way to establish that precondition; do not replace it with a bare registration call.

Initialization has a different boundary. `PluginConfig::fromXml()` is called before any init helper, so this plugin already requires its own namespace to be autoloadable at invocation time. Direct static calls in an `init*Handler()` method can then use ordinary Composer autoloading. `loadInitializationHandlers()` is consequently a source-order convention: it makes the explicit loads happen before every optional init path, but it is not an autoloader bootstrap.

**Sister plugins follow the same pattern:** `psalm-plugin-symfony` keeps `require_once` for every handler. `psalm-plugin-phpunit` and `Lctrs/psalm-psr-container-plugin` use `class_exists($fqcn, true)` instead, but each has only one handler, the failure mode is harder to miss.

**Why PHAR CI does not remove this constraint:** [#895](https://github.com/psalm/psalm-plugin-laravel/issues/895) was closed as not planned. Installing this plugin pulls Psalm into `vendor/`, so running `psalm.phar` creates a dual-Psalm collision in the natural setup. The workaround still registers the project's autoloader, and would not change Psalm's current non-autoloading handler-registration API.

**Contributor rule:** every new handler added to `Plugin::registerHandlers()` MUST keep its paired `require_once` line. If `Plugin::__invoke()` or an `init*Handler()` method makes a static call before registration, add that file to `loadInitializationHandlers()` as well, before its first static touch, on every configuration branch. The latter maintains source order; the former satisfies Psalm's registration precondition.

### Event-driven model discovery via `AfterCodebasePopulated`

**Decision:** Models are discovered from Psalm's own codebase after it finishes scanning project files, using the `AfterCodebasePopulatedInterface` event.

**How it works:**
1. Psalm scans all `<projectFiles>` and populates `ClassLikeStorage` for every class (including full parent hierarchy)
2. `ModelRegistrationHandler::afterCodebasePopulated()` iterates all known classes
3. For each concrete `Model` subclass (checked via `$storage->parent_classes`), property handler closures are registered directly via `registerClosure()`
4. `class_exists($name, true)` is called to force-load the class for runtime reflection (needed by `getTable()`, `getCasts()`)

**Why not directory scanning + config (`model_locations`)?**
- Directory scanning required users to configure a list of directories
- Modular Laravel apps (e.g. `app/Modules/Foo/Models/`) were especially prone to this
- The plugin duplicated work Psalm already does (finding PHP classes in project files)

**Why `AfterCodebasePopulated` instead of `AfterClassLikeVisit`?**
- `AfterClassLikeVisit` fires during scanning: at that point, `parent_classes` only contains the **direct** parent, not the full ancestor chain
- A model extending `BaseModel extends Model` would be missed because `Model` isn't in `parent_classes` yet
- `AfterCodebasePopulated` fires after the populator resolves the full inheritance hierarchy

**Why not `get_declared_classes()` without scanning?**
- `get_declared_classes()` only returns classes already loaded into the PHP process
- Model classes are typically NOT loaded during Laravel bootstrap, they're autoloaded on demand
- Would require directory scanning anyway to force-load classes, defeating the purpose

**Trade-off:** Vendor Model subclasses (e.g. `Laravel\Sanctum\PersonalAccessToken`) will also be discovered if they appear in Psalm's scanned files.
This is acceptable: the handlers gracefully handle any Model subclass.

**Handler registration:** Property handlers (`ModelRelationshipPropertyHandler`, `ModelPropertyAccessorHandler`, etc.) no longer implement Psalm's `PropertyExistenceProviderInterface` etc.
Instead, `ModelRegistrationHandler` registers their static methods as closures via `registerClosure()`.
Registration order is preserved (relationship > factory > accessor > column).

### Why container-bound classes are queued eagerly at plugin init

**Decision:** `Plugin::__invoke()` calls `ContainerResolver::queueBoundClassesForScanning()` once, after `registerStubs()`: it `make()`s every binding except dev tooling (`DEV_TOOLING_ABSTRACT_PREFIXES`, laravel/boost, whose constructors do real work analysis never needs, #2240) and queues each resolved object class (`store_failure: false`) so `app('alias')` narrows to a class Psalm has storage for (#1797).

- **Why init:** plugins initialize before Psalm's scan and before stub registration, so the classes are scanned as ordinary vendor files, not as stubs (vimeo/psalm#12313). The former `AfterClassLikeVisit` hook on the Application/Container interfaces re-ran every `make()` on each visit (2-5 times per run).
- **Rejected, lazy only** (drop the queue, keep the resolver's storage guard): `app('encrypter')`, `app('cache')` and other string aliases become `mixed` whenever nothing else scans the concrete. The probe found 152 of 201 bound concretes that nothing else scans; `ContainerNarrowedMethodResolutionTest` fails.
- **Rejected, targeted pre-scan** (queue only classes whose literal abstracts the project names): the only scan-time hook, `AfterClassLikeVisit`, misses file-scope files and goes stale on cache replay after a binding changes. The workable form is an init-time AST pass over `ProjectAnalyzer::$project_files` (private, read by reflection) with a single-file/whole-run gate.
  - unopim (Laravel 13, 2331 files), single file: 4881 -> 4164-4319 scanned files, 8.8 -> 8.0-8.2 s cold; warm cache is slower (3.9 -> 4.4 s). Whole run: within noise.
  - Without also queuing alias-binding concretes, single-file results diverge, e.g. `Password::broker()` gives a false `InvalidReturnType`. Literals reached via variables, class constants or concatenation drop to `mixed`.
  - Cost: about 250 src and 350 test lines. Revisit only if PhpStorm warm-cache runs show a real cost (#1797 reports 574-668 extra classes per single-file run on a 19k-file app).
- **Rejected, non-instantiating discovery** (`getClosure()`'s captured `$concrete`, `$instances`): covers only 75 of 201 concretes. Core services (cache, encrypter, log) are bound with provider closures and need `make()`.

### `Request::user()` overrides: per-subclass registration, explicit guard only

**Decision:** `RequestHandler::afterCodebasePopulated()` registers the `Request::user()` return-type closure on every `Request` subclass whose `user()` resolves to an override (own, inherited from an overriding parent, or trait-imported), e.g. Laravel Nova's `NovaRequest`.

- **Why per subclass:** Psalm dispatches a return-type provider for the called class or the declaring class only (`MethodCallReturnTypeFetcher`), never an intermediate ancestor, so the `Request` registration never fires for an override and calls stay `mixed`. A trait override is dispatched under the trait, hence registration on the using class and its descendants.
- **Explicit guard only:** an override is assumed to forward an explicit guard to `parent::user($guard)` but may pick its own default (Nova reads `config('nova.guard')`). Only an explicit literal string or string-backed enum case guard narrows on an override; no-arg, `null`, dynamic, unknown and unpacked guards decline. Plain `Request` keeps the default-guard narrowing.
- **Declared return type wins, decided by Psalm itself:** registration takes every override; at call time the handler asks Psalm for its own return type of the called class's `user()` (`Methods::getMethodReturnType()` with the event's `StatementsAnalyzer`, the call `MethodCallReturnTypeFetcher` makes) and declines unless it is `mixed` or unresolved. Typed, docblock-typed, trait-aliased and ancestor-documented overrides keep Psalm's answer; an untyped `{@inheritDoc}` override narrows. Rejected: a registration-time gate mirroring Psalm's documenting/overridden-method resolution from storage, which diverged on trait aliases, child re-aliases, and a `: mixed` child under a docblock-typed parent. `Codebase::getMethodReturnType()` is not a substitute either: it passes no source analyzer, so it returns the documenting `mixed` over an override's own `?Admin`. The detailed trait, alias and inheritance cases are documented on `RequestHandler`.

### `user()` narrowing inside `@auth` / `check()` blocks is an AST tag, not flow state (#1875)

**Decision:** before Psalm analyzes an `if`, `AuthenticatedUserScopeHandler` reads the conditions of its `if` / `elseif` / `else` chain. For each branch the conditions prove authenticated (`check()` true, `guest()` false, through `!`, `&&`, `||`), `AuthenticatedUserMarker` tags its `user()` calls with the proven guards. `GuardHandler` and `AuthMethodHandler` drop `null` only from a tagged call of the same guard. This covers the Blade `@auth`, `@elseauth` and `@guest ... @else` blocks, which compile to such an `if`.

- **Why not Psalm's own machinery:** Psalm can narrow a memoized method result on one receiver, but `auth('member')`, `auth()->guard('member')` and `Auth::guard('member')` are different receivers, and `SessionGuard::user()` writes its cache, so it is not mutation-free.
- **Only `if` statements:** ternaries and `&&` / `||` operands are not narrowed. They would need a hook on every expression Psalm analyzes, and the remaining scope of #1875 is the Blade blocks.
- **Only Laravel's auth answers:** a `check()` or `guest()` counts only on `auth(...)`, `auth()->guard(...)`, `Auth::guard(...)` or the `Auth` facade; a `guard()->check()` on any other object proves nothing.
- **Guard identity is syntactic:** an explicit name matches the same name, and the default form (`auth()`, `auth()->guard()`, `Auth::check()`) matches the default form only. `auth()` and `auth('member')` never match, because the default can be switched at runtime (`shouldUse()`).
- **Scope is the AST of the branch:** nothing leaks past `@endauth` or into the `else`. The marker walks in evaluation order and stops after the first call that can log a user in or out or switch the default guard (any receiver, see `AuthenticatedUserMarker::SESSION_CHANGING_METHODS`), and a condition that makes such a call proves nothing. It never enters loops (the body runs again after its own logout), closures, functions or classes.
- **Not covered:** an early `return` on `guest()`, a `user()` stored in a variable before the check, route middleware.

## Eloquent Model

### SQL schema dump assumptions

**Accepted gaps (#2512):**

- The parser treats SQLite primary keys as non-null even where SQLite permits `NULL`.
- SQLite `--comment` without whitespace after `--` is not recognized. SQLite `[ident]` is unsupported, so a `;`, quote or comment marker inside it is lexed as SQL.
- Without the `-- PostgreSQL database dump` header, `#` starts a line comment and backslashes escape quotes, so SQLite strings ending in a backslash can be misread.
- `ALTER TABLE` leaves ambiguous bare `ADD fulltext`/`ADD spatial` and `DROP key`/`DROP index`/`DROP partition` alone. Use `COLUMN` to disambiguate.
- MySQL `ALTER TABLE` lookups fold ASCII case only.
- Tables with the same name in different schemas share one entry, even for schema-qualified `ALTER TABLE`.
- `ALTER TABLE` tracks primary keys sequentially. Column swaps, `MODIFY` before `DROP PRIMARY KEY`, dropping a PostgreSQL composite key member or named primary key constraint, and `PRIMARY KEY USING INDEX` are approximated.

### Property resolution

#### `@property` PHPDoc takes priority over plugin inference

**Decision:** When a user declares `@property` on their model class, plugin handlers must defer to it by returning `null`.

**Applies to:** All three model property handlers, `ModelPropertyHandler`, `ModelRelationshipPropertyHandler`, `ModelPropertyAccessorHandler`. Check `pseudo_property_get_types['$' . $propertyName]` before doing any inference.

**Why:** Users who write `@property` annotations are explicitly declaring the type they want.
The plugin should respect that consistently across all handlers rather than overriding it with inferred types.

#### Property handler priority: relationship > factory > accessor > column

**Decision:** When registering property handlers per model in `ModelRegistrationHandler`, the order is: relationship properties first, then factory, then accessor, then migration columns. The first handler that returns a non-null result wins.

**Why:** A method named `posts()` that returns a `HasMany` relation should always be treated as a relationship property, even if a migration column named `posts` also exists. Similarly, an accessor `getFullNameAttribute()` should take priority over a `full_name` column. The order reflects specificity: relationships and accessors are explicit code the developer wrote; columns are inferred from migrations and serve as the fallback.

#### Property writes use pseudo_property_set_types, not doesPropertyExist()

**Decision:** Migration-inferred columns are registered as `pseudo_property_set_types` on the model's `ClassLikeStorage` during `afterCodebasePopulated`. The property handlers (`doesPropertyExist`, `isPropertyVisible`, `getPropertyType`) remain read-only. The write type is `mixed` (permissive).

**Why:** Psalm's internal `InstancePropertyAssignmentAnalyzer` assumes that any property claimed as existing by a plugin has a `PropertyStorage` entry. Returning `true` from `doesPropertyExist()` for writes causes crashes because plugin-provided properties don't have backing storage. Using `pseudo_property_set_types` is Psalm's intended mechanism, it's how `@property` annotations work natively. The write type is `mixed` rather than the column type because the actual accepted type depends on casts (e.g., a `datetime`-cast column accepts `Carbon`, not just `string`), and casts from the `casts()` method are not fully resolvable during `afterCodebasePopulated`.

**See:** [#446](https://github.com/psalm/psalm-plugin-laravel/issues/446)

#### Write-type registration for accessors and relationships is unconditional

**Decision:** `registerWriteTypesForMethods` (which registers `pseudo_property_set_types` for relationship properties, legacy mutators, and new-style `Attribute` accessors) runs for all models regardless of the `modelProperties` config. Only `registerWriteTypesForColumns` (migration-inferred columns) is gated behind `useMigrations`.

**Why:** Accessor and relationship properties are discovered from the model's own method signatures, they don't depend on migration files. A user with `columnFallback="none"` still expects `$user->roles = $collection` to work when Psalm's own `sealAllProperties` option is enabled. This is consistent with the read-side handlers, which are also unconditional (see below).

**See:** [#446](https://github.com/psalm/psalm-plugin-laravel/issues/446)

#### Model property handlers always run, no per-handler config toggles

**Decision:** `ModelRelationshipPropertyHandler` and `ModelPropertyAccessorHandler` are always registered. Only `ModelPropertyHandler` (migration-based column inference) is gated by the `modelProperties` config.

**Why:** The relationship and accessor handlers use Psalm's own type inference with no external data source.
They produce no false positives, and there's no real-world scenario where a user would want one but not the other. Exposing per-handler toggles adds config complexity without value. The `@property` precedence rule (above) is the escape hatch for users who want to override specific properties.

#### Model dates follow the configured date class (#1999, #2001)

**Decision:** every Eloquent date has the type of `Internal\ConfiguredDateClass::type()`. That covers `date` / `datetime` / `custom_datetime` casts, the implicit `getDates()` columns, pivot timestamps, `Date::` facade calls and `Model::freshTimestamp()`. The rules for reading `Date::use()` are under "Pivot inference" below. `now()` / `today()` (`NowTodayHandler`) keep sampling the exact call.

- Implicit date casts: Eloquent converts every `getDates()` column through `asDateTime()`. `computeCasts()` therefore adds a `datetime` cast for each such column that has no explicit cast. It runs after the `$casts` / `casts()` merge, because Laravel checks casts before dates (`transformModelValue()`). Null entries (`const UPDATED_AT = null`) are skipped. `#[WithoutTimestamps]` / `#[Table(timestamps: false)]` hold because the trait initializers are replayed first.
- Pivot models (anything using `AsPivot`) are exempt: `AsPivot::fromRawAttributes()` rewrites `$timestamps` per row, so their dates are typed per relation call by `PivotColumnResolver`.
- `freshTimestamp()` returns `Date::now()`. Psalm asks a return-type provider for the receiver class, then for the declaring class, and for this trait method that is `HasTimestamps`, not `Model`, so the handler registers for both. An override declares the method on its own class, so the handler is never consulted for it.
- The facade root comes first: Eloquent builds dates through the `Date` facade, so a `Date::swap()` or a rebound `date` service decides them. If the root is the stock `DateFactory`, its `Date::use()` statics decide the type. If it is a stock Carbon factory, its `getClassName()` does. Any other root is `Carbon\CarbonInterface`.
- A `getDates()` column with a get accessor gets no implicit cast. `transformModelValue()` hands the accessor the raw value, so the date never surfaces through a read, and pluck, aggregates and `groupBy()` keep their accessor-free resolution. The check reads the registry's classified accessors, so no user `Attribute` factory runs. A set-only `Attribute<never, ...>` is no getter, so the date stays. If the methods section failed, the casts section is withheld. Rejected: an accessor-aware column resolver for those consumers, because it leaked relative accessor types (`static`) onto the collection receiver.
- `pluck()` keys of a date column: `Eloquent\Builder::pluck()` hydrates only the value column, so a query-path key whose cast type is a date reads the raw schema type. An in-memory date key stays `array-key`. `Arr::pluck()` stringifies the Carbon, and a numeric `toStringFormat` (`'U'`) then becomes an int key. Every other key keeps its previous resolution.

**Accepted limits:**
- Query-level `min()` / `max()` on a timestamp read the cast type, although the driver returns the raw string. This is the existing cast-aware aggregate decision (`BuilderAggregateHandler`), now reaching `created_at` / `updated_at`.
- `UnresolvableAppendedModelAttributeHandler` counts every cast key as backed. A timestamp listed in `$appends` without an accessor is therefore not flagged, the documented false-negative direction of that rule.

### Relations and aggregates

#### Aggregate accessor proof (`{relation}_count`, `{relation}_exists`)

**Decision:** An aggregate accessor is `int|null` / `bool|null` unless the code proves it was loaded; then it is `int<0, max>` / `bool`. min/max/sum/avg stay nullable even when proven (SQL NULL on an empty relation). Proof sources, all literal-only and validated against the FINAL model class with `ModelAggregatePropertyHandler::isRelationMethod()`:

1. Model `$withCount` defaults (optimistic, like migration columns; gated on `SECTION_RUNTIME_CONFIGURATION`). `rel as alias` entries make the alias exist.
2. `$m->loadCount(...)` & co. on a variable: `ModelAggregateLoadHandler` sets `vars_in_scope['$m->x_count']`, which Psalm reads before any property provider (so aliases work).
3. `$m = M::withCount('x')->...->firstOrFail()`: same facts for the assigned variable.
4. `M::withCount('x')->firstOrFail()->x_count` / `$m->loadCount('x')->x_count`: the PropertyFetch node type is overridden (conventional names only; an alias name fails the existence check first).

Chains are walked from the terminal call inward: past a retrieval method (`first`, `firstOrFail`, `sole`, `find`, `findOrFail`, `firstWhere`; never `firstOrNew`/`firstOrCreate`, whose new instances lack the attribute) only Builder/Relation-typed calls keep the query, and `select()`/`setQuery()` end the walk because they replace the aggregate columns (`selectRaw()`/`selectSub()`/`addSelect()` append and keep the proof). `$m->refresh()` drops only the `$m->…` facts this handler recorded; user narrowings on other `$m->…` entries stay. A user `@property` always wins.

**Precedence:** a real model attribute named like an aggregate shadows it: `@property`, then schema column, cast key, accessor, then aggregate (each source counts only from a complete registry section). `votes_count` as a migration column next to a `votes()` relation stays the column's type; after `loadCount('votes')` the proof fact still applies, as the alias column wins in the SELECT result.

**Dead end:** carrying the fact in the type (`Shop&object{x_count: int}`). The intersection flows through `Builder` (its `TModel` is covariant), but `Collection<int, Shop&object{…}>` is not assignable to `Collection<int, Shop>`, so `->get()` results then fail every `Collection<int, Shop>` parameter. Flow facts avoid changing any model type.

**Known limitations (reads stay nullable):** `->get()->first()` Collection hops, variable-held builders, closures, `foreach` over models, `getAttribute('x_count')`.

**Known imprecision (same class as Psalm keeping property facts after impure calls):**
- `refresh()` unsets the recorded `$m->…` facts, but a branch merge ignores a key missing from one side, so a `refresh()` inside only one branch leaves the pre-branch proof in place (`AggregateAccessorRefreshInBranchKnownLimitationTest`).
- One alias produced by different aggregate functions in a single chain records no fact (`withExists` casts the alias to bool for good). Across in-place loads, separate or chained, the latest write wins, so `loadExists('a as t')` then `loadCount('b as t')` reads `int<0, max>`.
- `refresh()` invalidates only receivers typed as exactly one Model; other objects keep their property facts.

**Column-aware min/max/sum/avg:** Laravel casts only the `exists` alias, so the attribute holds the raw PDO value. The type comes from the RELATED model's migration schema ONLY (not casts, not `@property`: `withMax('orders', 'created_at')` is a string, never Carbon). The schema maps `decimal` to float while PDO returns DECIMAL as a string (and MySQL `SUM`/`AVG` over exact values is DECIMAL), so float columns also admit `numeric-string`; `SUM(int)` is int on SQLite/PostgreSQL-bigint but a DECIMAL string on MySQL, `AVG(int)` a float (SQLite) or numeric string (MySQL, PostgreSQL). Cells and the unresolvable-column fallback: `ModelAggregatePropertyHandler` class docblock.

#### A macro called through a relation is answered as the receiver, from its declared return

**Decision:** "A bound macro that declares to return just the object it runs on returns the relation it is called through; a `Query\Builder` macro always does." `MethodForwardingHandler` (Path 2) answers such a macro with the receiver relation itself. "Declares its host": a single declared atomic that is `static`/`$this`, an Eloquent `Builder` or subclass for a Builder macro, or a relation class the receiver is an instance of for a Relation macro. "Bound": a non-static anonymous closure (`MacroDefinition::$bound`), the only callable Laravel binds to the object it runs on (a closure from `$obj->m(...)` counts as unbound, conservatively: a method closure rebinds only within its own class). A `Query\Builder` macro declared `never` is declined: its exception propagates (also through `MorphTo`, which catches only a `BadMethodCallException`). Everything else is declined, so Psalm types the macro's pseudo-method as before. A macro a step applies to ends the lookup either way, so a scope or dynamic where never claims a name Laravel gives to a macro.

**Why the receiver itself, never the declared type:** a provider answer skips Psalm's type expansion, and a macro's return type is the closure's raw signature. Answering only whole single-atomic host returns means no declared type is ever re-emitted; a `?Builder` keeps Psalm's own `Builder|null`.

**Lookup positions:** Relation macro first (`Relation::__call()`). Builder macro after the real Builder and Query\Builder methods (`ReturnTypeResolver`) and the model-trait builder methods, before scopes. `Query\Builder` macro after scopes and after every real Eloquent\Builder method, fluent or not: Psalm 7 asks the relation's provider first even for a real mixin method, and PHP calls `Eloquent\Builder::getModel()` without reaching `__call()`. Runtime checks local macros (the trait step) before global ones, and keeping the real-method step first leaves today's answer for a Builder macro named like a fluent Query\Builder method. A step applies only to the exact registered name (Laravel's macro lookup is case-sensitive, PHP's method and scope lookup is not). The Builder and `Query\Builder` steps need exactly one known related model: through `HasMany<*, X>`, the `Model` bound or a union of models, a model's custom builder or scopes may hold the name.

**Accepted approximations:**
- A macro declared `Builder` that returns another builder (`$this->getModel()->newQuery()`, `clone $this`) is the relation at analysis time and a builder at runtime (`RelationMacroNewBuilderKnownLimitation.phpt`). Custom builder methods (`decorateBuilderReturn()`) and scopes make the same call.
- A Builder macro named like a fluent Builder or Query\Builder method keeps that method's answer (the relation), whatever the macro declares; at runtime the global macro runs first.
- A Builder macro named like a stub-declared passthru method (`count`, `exists`) is argument-checked against the stub: Psalm checks a real mixin method's arguments before it asks the provider.
- An untyped Relation macro named like a fluent Builder method is `mixed`: the runtime order (Relation macro first) wins over today's relation answer, unlike the rejected early Builder-macro position below, because here the order is unambiguous and the macro is what runs.

**Dead ends:**
- Rewriting the macro's stored return to `static` in `MacroHandler` and letting Psalm bind it: cannot fix precedence (Psalm asks the relation's provider before the pseudo-method), and for a Builder macro the binding goes through `@mixin`, which Psalm may bind to the mixin instead (vimeo/psalm#16718 changes that area). With that binding simulated, `static` gave `Builder<Vehicle>`. It cannot express a `Query\Builder` macro either, which is the relation only when reached through one, and it changes every Builder receiver.
- Decorating the declared union branch by branch (as for custom builder methods): the remaining branches would bypass Psalm's expansion of `static` and templates.
- Proving `return $this` from the closure body: needs a per-link "keeps the receiver" predicate over the body's call chain (the rule set `RelationMethodParser::chainCallKeepsRelation()` took several review rounds to get right) for one rare shape. Untyped fluent macros stay `mixed`.
- The Builder macro lookup before the real Builder and Query\Builder methods: fixes a Builder macro shadowing a Query\Builder method, but turns an untyped one (`whereLike`-style, common before Laravel 11) from today's relation into `mixed`, and puts global macros before the model-trait (local) ones.
- A `null` in the params hand-off, not a second registry lookup in `getMethodParams()`: without it a macro named `where…` gets the dynamic-where variadic signature and loses its argument checks.

#### MorphTo relation generics use Psalm's declared type

**Decision:** The AST relation parser does not reconstruct a `MorphTo` related-model generic from raw PHPDoc. Since its target model is selected at runtime and the parser has no static factory class-string to resolve, `relationType()` declines it; Psalm's declared return type supplies a documented generic such as `MorphTo<Model&HasTitle, self>`.

**Why:** Psalm 7 preserves the declared intersection on external calls to an autoloaded model and resolves aliases, traits, inheritance, and receiver context. Reconstructing the first generic slot from raw PHPDoc produced `App\Models\Model&HasTitle` and an `UndefinedClass` issue in the #1753 regression. Property access already reads the generic from Psalm's effective relation type, so its separate raw-PHPDoc fallback duplicated the same broken resolution path.

**Rejected:** A broader provider gate that declined for all explicit generic relation returns. It changed established non-MorphTo behavior: partial generic declarations with defaulted slots and `$this` receiver cases rely on AST binding to preserve concrete relation templates.

**The `morphTo()` call itself:** the stub's `MorphTo<Model, static>` cannot satisfy a declared narrowing (`MorphTo<Comment|Article, self>`, `MorphTo<Model&HasTitle, $this>`) because the morph map is chosen at runtime. `ModelRelationReturnTypeHandler::morphToType()` types the call as `MorphTo<Related, Binding>`:

- **What is typed:** Related is the first generic argument of the enclosing method's declared `@return MorphTo<...>`; Binding is the receiver class, keeping `&static` for a non-final model. Without such a declaration (native `: MorphTo` only, a union with a second MorphTo, a non-class related side) the stub type stays.
- **Gate:** only `$this->morphTo()` written directly in the method body, under the written name `morphTo`. A closure or arrow function inside the method inherits `calling_method_id`, so the analyzer type (`MethodAnalyzer`) tells it apart; `$other->morphTo()`, `parent::morphTo()` and a trait alias (`morphTo as alternate`) keep the stub type. `self::morphTo()`, `static::morphTo()` and `Reaction::morphTo()` inside `Reaction` reach the provider as a virtual `$this` call (Psalm's forwarding) and are treated the same; `viaStatic()` in the phpt pins that dependency.
- **Exact `MorphTo`:** the declared class is compared by name, not `is_a()`: that autoloads userland classes during analysis.
- **Expansion:** the whole declared return goes through `TypeExpander::expandUnion()` against the analyzed class before the MorphTo is looked up, like Psalm's own return check. `static` means the analyzed class, not the flow-narrowed `$this` (an `instanceof` or `@psalm-if-this-is` narrowing is not the model). `self`/`static`/`$this` written in a trait method resolve to the using class, imported aliases (including an alias that is itself a `MorphTo`) resolve, and in a final class or final method `static` collapses to the class, so the related side matches the declaration instead of reporting `FinalModel&static`.
- **Declines:** a related side that is still not made of named classes, and a related slot written with a Psalm 7 projection (`contravariant X`, `covariant X`, `*`), which names the bound of an unknown type, not the model.
- **Dispatch:** `ModelMethodHandler` is registered for `Model` and the `HasRelationships` trait, because Psalm reports the trait-declared `morphTo()` under the trait.
- **Accepted gaps:** another unreturned `$this->morphTo()` in the same method body (including the `self::`/`static::` forms) takes the same declaration, because the call site cannot tell which one the method returns; a `MorphTo` subclass in the declaration (possibly with reordered templates) is not matched and keeps the stub type; a model or app base model that overrides `morphTo()` becomes the declaring class, so Psalm never asks this handler, and a narrowed `@return` still fails for that model and its subclasses.
- **Contract, not proof:** a wrong declared union is not reported at the call. Pinned by `MorphToDeclaredRelatedModelTest.phpt`.

**Callback consumers:** `RelationCallbackParamsHandler` keeps using the AST-only `relationType()` helper for relation objects passed to eager-load callbacks. It explicitly declines `MorphTo` before eager resolution, so removing raw MorphTo reconstruction does not change callback relation typing.

#### `resolveRelationUsing()` relations are typed from the registered closure (#2498)

**Decision:** a relation registered with `Model::resolveRelationUsing()` is typed like a declared relation method of the same kind: the property (`Collection<int, Related>`, the custom collection, `Related|null`), the call (`HasMany<Related, Receiver>`, 4-slot pivots, `&static` for `$this`), the factory `has{Rel}()` / `for{Rel}()` and the dotted eager-load walk. Always on, no flag, like `MacroRegistry`.

**Mechanism:**
- `RelationResolver::resolverRelation()` reads `Model::$relationResolvers` lazily (Psalm runs the config `autoloader` after plugin init), by exact name, cached per model and name, reset per invocation. The language server (`server_mode`) reloads storage without a reset, so there nothing is cached. A name nothing is registered under costs one `isset`; the factory derives no name while nothing is registered.
- `RelationMethodParser::parseResolver()` finds the closure with `CachedClosureTypeFactory::locate()` (one parse per file, names resolved by Psalm's `SimpleNameResolver`; anonymous closures only, the one closure starting on the reflected line, as for macros) and returns the shape `parse()` returns for a method, so the existing type builders serve every consumer.
- The call is answered by the per-model return-type provider, which Psalm asks on the `__call` / `__callStatic` path before pseudo-methods and the seal. The spelled name keeps Laravel's exact case.

**Gates (each one falls back to today's behavior):**
- Dispatch: no real method and no `@method` of the name (own, inherited, `@method static`, or on an implemented interface: Psalm answers those after the providers). The model shares `Model`'s registry: both the declaring and the appearing property id match, so a model that uses `HasRelationships` again (the trait's static property is per using class on PHP 8.5, shared on 8.2) is not typed. #2496's existence check keeps the declaring id only. Its `__call()` and `relationResolver()` are Laravel's. A static call counts only through a named class (`Customer::rel()`, not `parent::` / `self::` / `static::` / `$class::`, whose class is not the object Laravel passes), with Laravel's `__callStatic()` and the `isScopeMethodWithAttribute()` test it runs first. The nearest registration on the model or an ancestor wins.
- Subclasses: a non-final receiver may be any analysed subclass at runtime. It declines when one registers the name again, declares a method of the name, keeps its own registry, or overrides one of the dispatch methods above. One scan per model, only for registered names.
- Closure: the first parameter is declared, and the receiver satisfies it (`Model`, `object`, `mixed`, `self` / `parent` of the closure's scope class, a class the receiver is). An untyped one declines, as in Larastan. A closure that names `static` (body or declared return) declines: its called class may not be its scope class.
- Body: an arrow function or exactly one `return`, since a longer body may reassign the parameter. The relation factory is called on that parameter; chains follow the method rules; both arms of a `?:` must agree. The condition may only read: variables, property, static property and array reads, constants, scalars, non-assigning operators, `!`, casts, `isset` / `empty`, `instanceof`, and method calls not handed the bare parameter. Any function call, assignment, `new`, closure or nested `?:` declines. Closure path only: method bodies parse as before.
- Declared return: when the body proves nothing, a declared return that is exactly one relation class, expanded with `self` bound to the closure's scope class. The call returns it as declared, declaring model included (the body may build the relation on another model); every class it names must be scanned. With a body proof, the declaration only has to admit the relation (`?HasMany` does).
- Proof: the related model (and a through relation's intermediate, a `using()` pivot) is a scanned model. No bounded `Model` fallback: unknown closures stay `mixed`.
- Property: an `@property`, cast, accessor or schema column of the name wins (`getAttribute()` reads attributes before `isRelation()`), and a falsy name (`'0'`) gets nothing. The resolver tier runs after the declared-method tiers.
- Call: a builder method or scope of the name keeps the builder answer.
- Walk: a dotted segment continues past a resolver only when it is the exact registry key (not trimmed, no alias).

**Why no storage writes, no existence or params provider:** Psalm keys pseudo-methods and existence providers by lowercase name (`AtomicMethodCallAnalyzer`, `Methods::methodExists()`), so `ActiveVehicles()` and `with('ActiveVehicles')` would pass where Laravel's exact-key lookup fails. Storage writes also need propagation to descendants and per-pass revocation (#1945). On the `__call` path Psalm checks arguments through `checkMagicCallArgs()` without a params provider, and Laravel drops them.

**Dead ends:**
- Pseudo members injected at population (the `MacroHandler` shape): the case leak above, and a pseudo property would bypass the attribute precedence.
- Running the closure at analysis time: executes user code (real closures run queries) and proves one branch.
- Psalm analysis of the closure body: scan storage keeps no inferred closure return, and the closure's file may never be analysed (vendor, `autoloader` file).

**Accepted gaps:**
- A model that overrides `__get()` or `getAttribute()`, as for declared relations.
- A resolver named like a builder method or scope (`RelationResolverKnownLimitation.phpt`), a closure delegating to a declared relation without a declared return, and a first-class callable `$m->rel(...)` (Psalm reads only declared and `@method` methods there).
- A parent-typed receiver of a subclass-only registration: existence only (#2496).
- `parent::rel()`, `self::rel()`, `static::rel()` and `$class::rel()` stay untyped.
- `Customer::rel()` inside an instance method of a subclass binds `Customer` as the declaring model, although PHP forwards `$this` (the subclass) to `__call()`. The answer is a covariant supertype, so only precision is lost.
- The closure locator matches by start line. Reflection starts a closure whose `static` sits on its own line at the `fn` / `function` line, so another closure starting there can be read instead. Macro typing shares this on base.
- Chain links the parser cannot classify (relation macros, unknown methods) are accepted, as for relation methods. A macro that returns something other than the relation is not modeled.
- A subclass Psalm never scans (an unreferenced vendor class) is not seen by the subclass gate. A subclass overriding `__callStatic()` or `isScopeMethodWithAttribute()` declines instance and property typing too (over-declines, safe).
- A closure that starts on the same line as another closure declines.
- A docblock written right before the closure argument is not read: php-parser attaches it to the `Arg` node, and Psalm's own scanner ignores it too. A docblock on the registering statement types the closure.
- Under the language server, `ModelRelationshipPropertyHandler`'s own caches stay stale after `reloadFiles()`, as they do for declared relations.
- Registrations that neither the plugin's boot nor the `autoloader` file run, including ones behind runtime guards such as a database check.
- Psalm's result cache does not track the registering file, as for macros.

**Pinned by:** `RelationResolverTypesTest`, `RelationResolverDeclineTest`, `RelationResolverKnownLimitation`, `UndefinedModelRelationResolverTest`; start-line matching of a next-line arrow function by `MacroAstScanVendorClosureTest`.

#### Dynamic `where{Column}()` takes a variadic `mixed` (#2067)

**Decision:** `Model::whereTitle($v)`, `$model->whereTitle($v)` and `$relation->whereTitle($v)` take a variadic `mixed`, like `where()`'s `$value` and Larastan's `DynamicWhereParameterReflection`. Variadic because a multi-segment call takes one argument per segment while a single-segment call ignores extras. Only the column segments are validated (`@property`, then the complete migration schema); the argument is never checked against the column type.

**Why:** Laravel forwards the value to `Query\Builder::where()`, which accepts `null` (`whereNull`), `Closure`/`Builder` subqueries, `Expression`, `BackedEnum`, `DateTimeInterface` and arrays. A column-typed parameter reports such valid code.

**Rejected:**
- `scalar|null`: still rejects the forms above.
- A parameter derived from the analyzed argument: the return-type and params providers both fire before arguments are analyzed (`AtomicStaticCallAnalyzer` and `MissingMethodCallHandler` ask the return-type provider before `ArgumentsAnalyzer::analyze()`; `CallAnalyzer` calls `getMethodParams()` before it), and analyzing the argument inside the provider duplicates its data-flow nodes.
- A single `$value` parameter: builder macros (including a local `$builder->macro()` inside `newEloquentBuilder()` that `MacroRegistry` cannot see) run with their own parameter names, and it rejected names on every shape that stays variadic (multi-segment, object and array columns, untyped schema columns).

**Accepted limit:** named arguments are not checked. Laravel reads the values by position, so `whereName(name: $x)` fails at runtime (`DynamicWhereNamedArgumentKnownLimitation.phpt`).

**See:** [#2067](https://github.com/psalm/psalm-plugin-laravel/issues/2067), [#928](https://github.com/psalm/psalm-plugin-laravel/issues/928), `tests/Type/tests/Relation/DynamicWhereArgumentTypingTest.phpt`.

### Eager-load constraint closures: a params answer Psalm infers from, restored every pass (#1945)

**Decision:** `RelationCallbackParamsHandler` types the first param of a constraint closure written as a literal array value (`with(['posts' => fn ($q) => ...])`, same for `withOnly()`, `Model::with()`, `load()`, `loadMissing()` on a model or an Eloquent Collection) as the Relation its key resolves to. One params answer does it: it mirrors the literal (`array{posts?: Closure(HasMany<..>): mixed, ...<array-key, $element>}`, nested arrays recursively); `with('posts', fn)` gets a plain `Closure(HasMany<..>): mixed` callback slot.
- **Untyped param:** Psalm infers it from the mirrored shape. Since 7.40 (vimeo/psalm#17293) Psalm infers the params of a closure written in an array argument from the array type the param expects, as `ArgumentsAnalyzer::handleClosureArg()` already did for a closure that is itself the argument. The plugin requires Psalm 7.42, so the handler no longer writes an inferred type into the closure's storage; it only restores the param's own declaration on each pass (see below).
- **Typed param:** a declared type that is not the Relation is reported like a direct closure argument, and a compatible one is accepted (the stub's `callable(Relation)` reported a coercion for `fn (HasMany $q)`).
- **Unmirrored entries:** `$element` is read from the declared `$relations` param (`mixed` for a stub with none), so entries the literal does not mirror (a closure held in a variable, a declined key) keep the original contract. Under the Model and Collection stubs' `callable(Relation)` element, Psalm infers a bare `Relation<Model, Model, mixed>` for them; under `Builder::with()`'s `mixed $relations` the param stays `mixed` (`MissingClosureParamType`).
- **No shape for a partly dynamic literal:** a spread or computed key anywhere in the literal declines the whole call. It may hide a repeated path, and the provided type then carries a generic fallback (`...<string, string>`) that Psalm checks against the mirrored closure property (a probed false positive even for a compatible closure). Because Psalm infers from every mirrored closure, the shape is withheld too, including for a computed key inside a nested `loadMissing()` array, which the walk does not mirror.
- **Restore every pass:** Psalm writes the type it infers (and a declared type narrowed to the supplied Relation) into the closure's `FunctionLikeStorage`. It keeps that type on a later pass that supplies no closure type. Psalm re-analyzes loops (pass 2 can widen the receiver to a union, which declines) and a trait body once per consuming class (one the handler declines, or an unrelated class with its own `load()`), so the first pass's Relation would stick. `beforeExpressionAnalysis` runs for every eager-load call name, before any params provider dispatches (providers only exist on Builder, Model and Eloquent Collection classes) and before the args are analyzed. The first sight of a closure param records its declaration (`[type, type_inferred]`, in a `WeakMap` keyed by the param object, so storage replaced on a file reload is a new param), and each later pass puts it back. This is plain Psalm behavior on 7.42, probed without the framework: a trait closure in an array argument keeps the param type inferred for the first consumer (`int`) when a second consumer's method declares no closure type (expected `mixed` plus `MissingClosureParamType`). A direct closure argument behaves the same.

**Declines beyond the receiver rules (each probed against Laravel's runtime):**
- A closure-valued key with a `:columns` suffix (`['posts:id' => fn]`, `with('posts:id', fn)`): the suffix stays in the relation name and Laravel throws `RelationNotFoundException`. Only an array-valued key (`['posts:id' => ['comments' => fn]]`) or a plain name has the suffix parsed as a column selection.
- A flattened path that occurs more than once in the literal (`['a' => ['b' => fn], 'a.b' => fn]`): Laravel composes the constraints, so a closure may receive the previous constraint's return value instead of the Relation.
- A closure inside a nested array of `loadMissing()`: Laravel 13 flattens it through `Builder::with()` first, Laravel 12.20's `Collection::loadMissing()` ignores nested arrays. Version-gating was judged out of scope; declining is correct on both.
- Any class whose own code the constraint passes through that is not Laravel's. The path is enumerated from `vendor/laravel/framework` and each method must be declared by Laravel's class itself: Builder's `with`, `eagerLoadRelations`, `eagerLoadRelation`, `getRelation`, `getEagerLoads`, `relationsNestedUnder`, `isNestedUnder`, `parseWithRelations`, `prepareNestedWithRelationships`, `parseNameAndAttributeSelectionConstraint`, `createSelectWithConstraint`, `combineConstraints` and the helper that registers the nested dot paths (an override of any, `combineConstraints()` for one, may call the constraint with something else than the Relation); Model's `query`, `newQuery`, `newQueryWithoutScopes`, `newModelQuery`, `newQueryWithoutRelationships`, `registerGlobalScopes`, plus the dispatched `with`/`load`/`loadMissing`; Collection's `load`, `loadMissing`, `loadMissingRelation`, `loadMissingRelationshipChain`. One guard (`modelRunsLaravelsEagerLoad()`) serves the receiver, a static or Relation-forwarded call and every intermediate model of a dot path or nested array (Laravel hands the nested constraint to that model's builder). An intersection receiver on the Builder branch declines as well.
- A model whose builder is unknown (`newEloquentBuilder()` overridden with a docblock-only return type, so the plugin falls back to base `Builder` while the real builder may override `with()` and pass something else to the constraint), and, for `Model::loadMissing()`, a model whose collection is unknown (`newCollection()` overridden with a docblock-only return type: `CustomTypeDetector` ignores it, so the plugin falls back to the base collection, whose `loadMissing()` the real one may override). A legitimate base builder or collection (the override's effective declared type is Laravel's own class itself) is not unknown.
- A model with template params anywhere on the path (the receiver's model, an intermediate or the related one): the Relation types are rebuilt from bare class names, so `Builder<GenericOwner<int>>` would get `HasMany<Child, GenericOwner>` and reject a correctly annotated `HasMany<Child, GenericOwner<int>>` callback that `with()` accepted before. Declining keeps the stub's contract.
- A model that is an intersection (`Builder<Customer&Marker>`): the slot is rebuilt from the bare class, so the callback contract would drop `Marker`. Only the eager-load path declines; `whereHas()` keeps projecting such a model (`Customer&object{tag: string}` is covered by `RelationCallbackReceiverBindingTest`).
- A Relation receiver, intermediate relation or final relation that is not exactly one of Laravel's concrete relation classes (`HasOne`, `HasMany`, `BelongsTo`, `BelongsToMany`, `MorphOne`, `MorphMany`, `MorphTo`, `MorphToMany`, `HasOneThrough`, `HasManyThrough`): a userland subclass may override `getQuery()` (Laravel forwards a nested constraint through `$relation->getQuery()->with($nested)`), its forwarding (`__call()`), or its template order (`relatedModel()` reads the first template argument, which a swapped subclass binds to the declaring model), and an abstract base names no relation. This replaces a narrower `__call()` check. The same holds for a model's `__call()`/`__callStatic()` (a static `Model::withOnly()` reaches the builder through them, with no receiver atomic to inspect), checked with the model's other query methods.
- A by-reference first param (`function (HasMany &$q)`): valid for Laravel (`combineConstraints()` passes a local variable), but the expected `Closure(Relation)` is by-value and Psalm reports `CallableByReferenceMismatch`. Declining keeps the previous bare `Closure` contract; the param is neither typed nor checked.

**Shared path logic:** only the segmentation (`Support\RelationPath`) is shared with `UndefinedModelRelationHandler`. The walks differ (existence check that tolerates gaps vs an exact Relation type that declines on a `MorphTo`), so those guards stay at their consumer. `with('relation', fn)` on a Builder uses the plain slot mechanism; `Model::with('a', fn)` is `func_get_args()` at runtime (the closure lands under a numeric key and is never applied), so it declines.

**See:** [#1945](https://github.com/psalm/psalm-plugin-laravel/issues/1945), `tests/Type/tests/Relation/EagerLoadConstraintParam*Test.phpt`.

### Relation delegation through a typed model property (#2532)

`$this->book->publisher()` can infer the target's relation when a declared property read names one registered, non-null final model and PHP dispatches to a real public instance method. A private target in the caller's scope or an explicit pivot shape anywhere along a property-backed delegation keeps the wrapper's declared return instead. The factory owner fills `TDeclaringModel`, not the wrapping model. Each returned branch must agree on the owner. A related class that is a proper ancestor of that owner may come from `static::class`, so that case also keeps the declared return. Registration is checked when consuming the parsed relation, never while populating the registry. Forwarded builder calls do not prove relation identity: a relation macro can intercept them.

### Pivot inference

Pivot covariance of `TPivotModel` is a variance decision, recorded under [Variance](#variance).

#### `withPivot()` columns refine TPivotModel in a handler (#1944)

**Decision:** `BelongsToManyWithPivotHandler` answers `withPivot()` and `withTimestamps()` with the receiver whose TPivotModel gains `object{<column>: <type>}`; each type comes from the pivot table's migration, else `mixed`. `withTimestamps()` adds the columns Laravel selects: the parent's `CREATED_AT` / `UPDATED_AT`, or its literal arguments (a `false` argument adds none, as `withTimestamps(false)` means in Laravel 13 and names no column in 12.27). A selected column that already has a type in the receiver's shape keeps it: Laravel only appends columns.

Date columns. Laravel casts the parent's created/updated column as a date only once the pivot's timestamps switch on: a plain pivot (`Pivot::fromAttributes()`) checks its OWN `created_at` before the parent is attached, so selecting `created_at` is the gate, and `getDates()` then names the parent's columns, not the `withTimestamps()` arguments. The date type is emitted only when all of this is proven, else `mixed`:
- the chain is visible: every link between the `$this->belongsToMany(...)` call and the current call is one of `withPivot`, `withTimestamps`, `as`, `withPivotValue`, `orderByPivot` or the named `wherePivot*` / `orWherePivot*` family (`PivotColumnResolver::PIVOT_PRESERVING`; an exact list, so a macro with such a prefix is not trusted), which return the same relation and cannot change its pivot class. `when()` / `unless()`, `tap()`, macros, forwarded query calls and a `using()` with no literal class can replace the relation or its pivot class, so they make the chain invisible (a `using()` naming a literal class is a link too, see below), and then the factory's table is not used either: the columns the call adds are `mixed`. The same holds for a delegated relation method (`return $this->base()->withTimestamps()`), where the delegated body and every outer link must be visible, and a hidden receiver (a parameter) never is;
- the date class is known: `Psalm\LaravelPlugin\Internal\ConfiguredDateClass::type()` reads the `Date::use()` state from the booted app (`Illuminate\Support\DateFactory`). Unconfigured is `Illuminate\Support\Carbon` (no storage lookup); a class is its Psalm storage name when it is a `CarbonInterface` (its `static` returns bind overrides; another class's `createFromFormat()` may return anything), or `Carbon\CarbonInterface` when Psalm never scanned it but the app loaded it as a Carbon; a stock Carbon factory (the exact `Carbon\Factory` / `FactoryImmutable`) builds every date through its `getClassName()`, under the same rules; a callable, a factory subclass or any other factory is `Carbon\CarbonInterface`. That is a deliberate trust, not a proof: `DateFactory`'s `@method` tags declare Carbon returns, and the `date` and `immutable_*` casts call Carbon-only methods on the result (`startOfDay()`, `toImmutable()`), but a `datetime`-only app can run a callable returning a plain `DateTimeInterface`, which is then mistyped; `mixed` left every date of such an app untyped. Only a class known not to be a Carbon yields no type (`mixed`), and `Carbon\CarbonInterface` itself needs Psalm storage, else no type. One resolver serves the model `date` / `datetime` / `custom_datetime` casts (#1999, via `CastResolver::resolve()`), these pivot timestamps, the `Date` facade (`DateFacadeHandler` swaps the facade's `Carbon` return atomic for it) and `Model::freshTimestamp()`, so they cannot drift apart. `now()` / `today()` (`NowTodayHandler`) are not routed through it: they sample the exact call. Nothing is cached (the reads are cheap).
- `created_at` is among the selected columns, wherever in the chain, and the parent's `CREATED_AT` / `UPDATED_AT` are known (`mixed` for all of them when the model overrides `getCreatedAtColumn()` / `getUpdatedAtColumn()`).

A plain pivot's `forceFill()` runs before it has a parent, so a default-named `created_at` / `updated_at` that is not one of the parent's names holds a date-normalized string at runtime: `mixed`, never Carbon nor its raw schema type.

**Boundary:** a dynamic or class-string `$table` argument declines the refinement (the pivot class may change through `using()`), so a declared pivot shape on such a relation still reports `InvalidReturnType`; so does a factory called on another model than `$this` (it takes that model's timestamp names), including when only one of several returned branches does. Out of scope: the pivot key columns, `as()` accessor shapes, and the implicit `using` of `belongsToMany(X, PivotClass::class)`.

**`using(X::class)` pivots (#1998).** `using()` is answered too. A visible chain whose outermost `using()` names a resolvable class (the outermost runs last and wins; a non-literal one hides the chain) is rebuilt from scratch on that class, `X&object{<column>: <type>}`, whatever the call order. A hidden chain whose slot is exactly one custom `Pivot` subclass refines it like a plain pivot: only X's own answer (below) or `mixed`, no dates, no table; `using()` on a hidden receiver declines. The relation-method parser reads the same chain through the same resolver. Related-model `newPivot()` and parent `newBelongsToMany()` overrides are not modeled (pre-existing, both paths).

Why the shape repeats X's own answer. A native property or a plugin-provider-backed one (`doesPropertyExist` true: accessor, a column or cast of X's default table) is read BEFORE an object shape; an `@property`-only column and anything unknown reads the shape (`AtomicPropertyFetchAnalyzer` consults it only when `propertyExists()` is false). A shape that disagreed with X would override a user `@property` and misreport provider-backed columns, so a column's type is, first hit wins:
1. X's own answer in Psalm's read order: native property, `@property` / `@property-read`, accessor, then the cast or column of X's DEFAULT table. Exact precedence and the incomplete-registry `mixed` gate: `PivotColumnResolver::columnTypes()` and `ownType()`.
2. A cast on a column X's default table lacks: the cast's type, nullable when the relation table's column is nullable or unknown (casts pass `null` through).
3. The parent's created/updated column: the date type once the raw-hydration gate is proven, else `mixed`.
4. The relation table's raw schema type, only on a visible chain whose table is known. It is the raw driver value, not the cast-style mapping: bool is `bool|int` (SQLite and MySQL tinyint(1) return the stored int, not restricted to 0/1), decimal and float are `int|float|numeric-string`, year is `int|numeric-string` (MySQL YEAR is ZEROFILL, so pdo_mysql returns a 4-digit string; the other grammars store integer), vector is `string` (`ColumnTypeMapper::mapRawType()`). Accepted limits: SQL Server (pdo_sqlsrv without numeric fetching) and `PDO::ATTR_STRINGIFY_FETCHES` return strings, and PostgreSQL `NaN` / `Infinity` come back as non-numeric strings for `numeric` / `decimal` columns (for `real` / `double precision` only before PHP 8.4, where pdo_pgsql returns floats); these stay outside the type, as they already do for int columns and the aggregate rule (see "Column-aware min/max/sum/avg").
5. `mixed`.

Laravel's read order, probed on SQLite with Laravel 13.38 (same code on 12.20): accessor, then cast, then `getDates()` (`asDateTime`, non-null only), then the raw value. Any `using()`, `Pivot::class` included, hydrates through `AsPivot::fromRawAttributes()`: no `forceFill()` date normalization, and the timestamps switch on only when the PARENT's created column is selected (`hasTimestampAttributes()` with the parent already attached), so a default-named `created_at` / `updated_at` is no special case there (it reads its raw string when the parent renamed its timestamps). The gate (rule 3) is proven only on a visible chain with known parent timestamps, the parent's created column selected, and X keeping the stock `getDates`, `usesTimestamps`, `hasTimestampAttributes`, `getCreatedAtColumn`, `getUpdatedAtColumn`, `asDateTime`, `fromRawAttributes`, `fromAttributes`; a class overriding any of them gets `mixed` for rules 3 and 4. Probed but not emitted: with the parent's created column NOT selected the dates read as raw strings, yet the answer stays `mixed` (rule 3 is "proven or `mixed`").

Hardening (#1998).
- Relative types. Only types the pivot declares itself (native property, `@property`, accessor) are bound to X through `TypeExpander` (`self`, `static`, `$this`, `parent` become X): an unbound `static` made reads through the refined relation never settle. After binding, and for every cast-derived type (a provider-backed cast, the cast fallback), the type's atoms are inspected, never its rendered text: any `self` / `static` / `$this` / `parent` atom left, in generics, shapes or callables, gives `mixed` (a caster's `static` is the caster, not the pivot), while `'static'` as a literal or a shape key stays.
- A templated X (`GenericMembership<T>`) is declined: rebuilding from the class name drops its parameters.
- Hidden chains apply rule 1 only. The slot of a hidden receiver is an upper bound (TPivotModel is covariant), so a subclass overriding attribute reads may hydrate it; the cast fallback and everything after it are `mixed`. A visible chain names its exact class and keeps rule 2. On the `using()` path the relation table is read only on a visible chain, so a relation method and its in-body expression agree.
- Stock hydration (rules 2 to 4 need it). X, through its own body, ancestors or traits, overrides no method that `HasAttributes`, `HasTimestamps` or `AsPivot` declare (enumerated by reflection on the running Laravel), except `casts()`, and no `__get()` / `__call()`. Accessors, mutators (`getXAttribute`, `Attribute` methods), relation methods, `boot()` / `booted()` and the like are no Laravel methods, so they stay stock; X's own provider-backed answer (rule 1) is not gated.

Accepted gaps:
- `Model::withoutTimestamps()` / `withoutTimestampsOn()` suppress `getDates()` at runtime inside the callback, so a date column proven here reads as a string there. The plain-pivot path has the same gap.
- The `array` / `json` cast fallback inherits `CastResolver`'s plugin-wide `array` contract, although a JSON scalar or `null` decodes to something else.

**Rejected for `using()`:** typing X's columns from the relation table alone. An accessor `getScoreAttribute($v): ?int` on a NOT NULL string column reads `int|null` at runtime, a cast applies to a column X's own table lacks, and a provider-backed property beats the shape on read, so the table type would be wrong or ignored.

Known limitation: a date type inferred BEFORE an unproven link survives it. In `->withTimestamps()->when(true, fn ($r) => $r->using(Pivot::class))->withTimestamps()` the first call types `created_at` / `updated_at` as dates, `when()` returns the receiver's previous static type, and the plugin cannot tell its own earlier inference from a user-declared shape, so the dates stay although the `using()` pivot hydrates them as strings (`Issue1944WithTimestampsPivotKnownLimitation.phpt`).

**Rejected:**
- A stub-only refinement. The columns are call arguments and their types live in a migration; no docblock form maps a literal argument list to object-shape keys.
- Leaving the inferred `Pivot` and relying on Psalm accepting a declared shape. Psalm still compares two object shapes inside an intersection by name only (`ObjectComparator::isIntersectionShallowlyContainedBy`), so any `Pivot&object{...}` passes any declared one, but plain `Pivot` never does. The handler still types columns honestly so nothing breaks once Psalm compares the properties.

## Collections

### In-place writes widen through `@psalm-this-out`; two receiver shapes are an accepted limitation

**Decision:** `Support\Collection::push()`/`put()`/`prepend()`/`unshift()`/`add()`/`splice()`/`getOrPut()` take fresh value (and key) templates and declare `@psalm-this-out static<...>`, so writing a value outside the current `TValue` widens the receiver instead of reporting `InvalidArgument` (#1890). `$c[] = $v` (`offsetSet`) stays strict because `@psalm-this-out` does not apply to array-access writes. `transform()` already works through Laravel's own `@phpstan-this-out`.

**Accepted limitation:** the model misbehaves for two receiver shapes, and `push()`/`put()` share both defects:
- A generic subclass that reshapes the template list (`Bag<T> extends Collection<int, T>`): `static<TKey, TValue>` is applied positionally to `Bag`'s own templates, so `Bag<User>` becomes `Bag<int, User>` and `first()` turns into `int|null`. Psalm does not route the arguments through `template_extended_params`.
- A union of different receiver classes (`Support\Collection|Eloquent\Collection`): this-out replaces the whole variable type with one branch and discards the unaffected branches, so a later `instanceof` reports a redundant or impossible condition.

Both are Psalm-side defects. The stub does not work around them: a per-shape workaround would be spread across every in-place writer, and the common receivers (plain `Collection`, `Eloquent\Collection`, fixed-template subclasses) are correct for writes within their fixed types (a write outside the fixed `@extends` types widens beyond the subclass's declared parameters).

**Boundaries:** `splice()` keeps its receiver key type `TKey` (`array_splice()` renumbers integer keys, which is not modelled) and returns the removed slice, so only its this-out carries the replacement values. `getOrPut()` leaves the key unbounded because Laravel accepts `mixed`.

### Lookups on an empty collection: the `expects never` issue is dropped at emission, not widened in a stub

**Decision:** `Handlers\Collections\EmptyCollectionLookupIssueHandler` (`BeforeAddIssueInterface`) drops an `InvalidArgument`/`PossiblyInvalidArgument`/`ArgumentTypeCoercion`/`InvalidScalarArgument` on `get`, `has`, `hasAny`, `contains`, `containsStrict`, `doesntContain`, `doesntContainStrict`, `search`, `offsetGet` or `offsetExists` of `Support\Collection` / `Eloquent\Collection` only when the expected type quoted in its message equals the declaring method's declared parameter with every class template replaced by `never` (`never`, `array<array-key, never>`, `callable(never, never):bool|string`, ...). It is registered before the Blade remap, which stops the dispatcher at the first bool. Companion stub fixes: `get()` takes `TKey|null` like Laravel, and `except()`/`only()`/`hasAny()` are `@psalm-variadic` because Laravel reads `func_get_args()` (they used to report `TooManyArguments`) (#1814).

**Why:** `collect()`, `Collection::empty()` and a ternary / if-else merge with one give `Collection<never, never>`, which Psalm checks per receiver atomic. A lookup on an empty collection is valid and returns the default, but the `never` atomic rejects every key. The same union's populated atomic quotes its own substituted type (`int`, `array<array-key, int>|int`, ...), so `Collection<int, Item>->get('name')`, `->has('name')`, `->contains(1)` and the int-keyed atomic of `Collection<int, Item>|Collection<never, never>` keep reporting. The handler therefore drops an issue only when it proves an empty receiver and a valid argument: emptiness proves no entries exist, not that the argument is usable (`array_key_exists(new stdClass)` throws on an empty collection too, as does `contains(new NotAModel)` on an empty Eloquent collection, which keeps reporting). Its upper-bound and ambiguity guards, named-argument matching and storage-based declaring-method resolution are specified on `EmptyCollectionLookupIssueHandler`'s class docblock; a subclass that reshapes the templates (`Bag<T> extends Collection<int, T>`, quoting `int`) is declined. `offsetGet`/`offsetExists` take the same path, so `isset($empty['k'])` is clean. `offsetGet()` has no default and returns `never` for an empty receiver, so reading `$empty['k']` can still report `NoValue`.

**Dead ends (probed on Psalm 7.2.1):**
- **Conditional param `(TKey is never ? array-key : TKey)`.** Psalm unions both branches of a conditional parameter, so the param accepts `array-key` everywhere and `Collection<int, Item>->get('name')` stops reporting.
- **`@template T super TKey`.** Parsed, but unused by the argument check: `get('name')` on `Collection<int, Item>` still reports against `int`.
- **`MethodParamsProvider`.** The event carries no receiver, so it cannot tell an empty receiver from a populated one.
- **Widening every lookup parameter to `array-key`/`mixed`** (#1886). Silences the empty case and also every real wrong-key diagnostic on populated collections.

**Accepted limitation:** a typed closure argument on an empty receiver (`$flag ? $items : collect()` then `->contains(static fn (Item $i): bool => ...)`, same for `map()`/`filter()`) still reports `ParadoxicalCondition: Parameter cannot be never` and a `MixedPropertyFetch` on the parameter. Psalm's `ArgumentsAnalyzer::handleClosureArg()` narrows the closure's declared parameter to the empty atomic's `never`; it is not an argument issue and not specific to lookups, so this handler does not cover it.

### `groupBy()`/`keyBy()` with a `mixed`-returning callback is answered by a handler, not the stub

Laravel casts group/key values to array keys at runtime, but the stub's `TGroupKey`/`TNewKey` conditional keeps `mixed` in the outer key (`array-key|mixed`), so the next `static<TKey, ...>` call reports `InvalidTemplateParam` (#1884). Rewriting those conditionals did not help (two attempts, probed dead end); `CollectionGroupByKeyByHandler` answers `array-key` for callbacks whose return type contains `mixed` and declines for every other typed callback on a generic receiver (template-less receivers and selector lists: next entry).

### `groupBy()` on template-less collections and selector lists: a stub fallback plus handler-built levels

**Decision:** the stub's `groupBy()` types every array selector as `Support\Collection<array-key, Support\Collection<array-key, mixed>>`, and `CollectionGroupByKeyByHandler` builds the exact result, one level per selector, for a literal selector list and for any selector on a subclass without templates of its own (`@extends Collection<int, Rule>`). Laravel builds the result and every group with `newInstance()` (`new static` before 13.x) and nests a list through `$result->map->groupBy($rest)`. No conditional return can count a list, and Psalm resolves `static<K, static<...>>` on a template-less class to the class itself, so its groups read as items (vimeo/psalm#13988). A template-less collection gets its family base class outside (`Support\Collection` or `Eloquent\Collection`) and itself as the groups: `RuleCollection->groupBy('type')` is `Support\Collection<array-key, RuleCollection>`.

**Why the fallback holds:** every level Laravel builds is the receiver class, a `toBase()` result or an empty Eloquent result, all `Support\Collection` instances keyed by array keys, and any array selector produces at least one grouping level.

**Per-level rules:**
- Class: a Support-family receiver keeps its own class on every level (generic) or gets `Support\Collection` (template-less). Eloquent's `map()` returns `toBase()` for a collection of non-models, so only the two innermost levels keep the Eloquent class and every outer level is `Support\Collection`.
- Template-less groups: the innermost groups are the subclass only when their keys fit its fixed `TKey`. Unless `preserveKeys` is `true` the groups are renumbered, so `@extends Collection<string, Rule>` gets `Support\Collection<int, Rule>` groups.
- Keys: each level keys like `groupBy('column')` through `GroupKeyTypeResolver`: `int` when the column or closure value is proven an int, a bool or an int-backed enum, `array-key` otherwise, so `groupBy(['foreign_id'])` equals `groupBy('foreign_id')`. Only a `Closure` proves a callback: a `callable`-typed value may be a string, which `useAsCallable()` reads as a path. The leaf key follows `preserveKeys` (`int`, `TKey`, or both for a dynamic flag).
- A level whose class is the dispatched class keeps `&static` when the receiver may be late static; `*` arguments pass through `GenericReceiver::rebuild()`.

**Declines** (a non-array call keeps the stub's result, an array call gets the fallback):
- Lists Laravel calls as one callback (`useAsCallable()`): `[Foo::class, 'm']`, `[$obj, 'm']`, `[closure, 'call']`, a callable last pair of a longer list (`array_shift()` hands it over whole), and any target that may name a class.
- A lone `callable`-typed selector on a template-less receiver: it may be an array callable private to the caller, which `useAsCallable()` (checked from the collection's scope) groups by as a two-element list. Inside a literal list such an element keys its level by `array-key`.
- Arrays that are not literal lists: `list<string>`, keyed or optional-key shapes, `[]`, elements that are neither strings nor callables.
- Receivers: an override of `groupBy`, `newInstance`, `useAsCallable` or `valueRetriever` (for two or more selectors also `__get`, `map`, `toBase`, and on Eloquent `contains` and `all`, which its `map()` and `toBase()` call), a trait alias under one of those names, a `map` property, a template list other than `<TKey, TValue>` in order, intersections, template-bound receivers, unions with a declined branch, `@mixin` owners, and `$this` narrowed by `@psalm-if-this-is` inside another class.

**Accepted limitations:**
- A template-less Eloquent result chained into a closure method (`->each()`) reports the `InvalidTemplateParam` that base Eloquent receivers already report (#1229): `Eloquent\Collection<K, CollectionGroupingCollection>` breaks the `TModel of Model` bound.
- Overrides are read from the receiver's static class, so a runtime subclass instance with its own `map()` is not seen. Constructor and `offsetSet()` overrides are not gated, as for every `static` return in the stubs.
- A callback returning `string` or `Stringable` keys a handled level by `array-key`, since PHP casts a numeric string key to int. Single-level calls on generic receivers keep the stub's `string`.
- Template bounds of a subclass (`TKey of string`, `TValue of Row`) are not checked when its levels are rebuilt, as for the stub's `static<...>` and the same class of conflict as #1229 (`GroupByNestedSelectorsKnownLimitation.phpt`).
- Column types are trusted as for `groupBy('column')`: a missing attribute groups under `''` at runtime.
- A literal pair is a column pair unless Psalm knows a class by that name (facade aliases included), so a `class_alias()` registered at runtime only is not seen.

**Dead ends (probed on Psalm 7.45 and Laravel 13.48):**
- The intersection `RuleCollection&Support\Collection<array-key, RuleCollection>`, which would keep the custom methods on the result. Psalm intersects the two `TValue` projections (`Rule` and `RuleCollection`) into `never`: the `foreach` body is unreachable, `first()` is `null`, and `map(fn (RuleCollection $r) => ...)` reports `InvalidArgument`, in either member order. The Eloquent form adds `InvalidTemplateParam`. Type arguments on a template-less class (`RuleCollection<array-key, RuleCollection>`) are ignored with `TooManyTemplateParams`.
- The family base as the outer class in the stub: every generic subclass loses its own class on the result, and the template-less Eloquent result is still a plain `Support\Collection` without column keys.
- Delegating to Psalm through a fake call of the base method: Psalm analyses the arguments again and reports every argument issue twice.
- Checking only a two-element list for a callable: Laravel shifts one selector per level, so the last two elements of a longer list reach `useAsCallable()` as one callback.
- `array-key` on every nested level: `groupBy(['foreign_id'])` would no longer equal `groupBy('foreign_id')` on model collections.

### `filter()`/`reject()`/`where()` narrow TValue from a class-typed closure parameter (#1912)

**Decision:** `CollectionFilterHandler` narrows the result TValue of `filter(Closure)`, `where(Closure)` and `reject(Closure)` from the closure's first parameter. Laravel calls the callback for every element and keeps the original item, and PHP never coerces an object into a class type, so any non-instance throws `TypeError`: every surviving element is an instance of the parameter type. Return type only; `ArgumentTypeCoercion` / `MixedArgumentTypeCoercion` are still reported.

**Rules:** supported receiver and parameter shapes (literal one-argument closures, class/interface/enum-or-`null` native param types, declined `self`/`static`/`parent` params, because closures can be rebound and the lexical class is not what the callback receives) and the decline gates are documented on `CollectionFilterHandler`'s class docblock. The rules documented only here and in code comments:
- Gate: TValue is `mixed`, or the param's non-null part is contained by TValue without coercion. An unrelated param keeps today's result and Psalm's `InvalidArgument`. A template-derived atomic in TValue declines.
- Per TValue atomic: kept when the param accepts it (preserves generics such as `Dog<int>`), replaced by the param's classes it contains (`mixed`/`object`/supertype) otherwise, dropped if neither. `null` survives only when the param is nullable and TValue had `null`/`mixed`.
- Param narrowing needs an exact-base receiver: the dispatched class and every atomic of the receiver expression type are exactly `Support\Collection`, `LazyCollection` or `Eloquent\Collection`, with no intersection and no template (`C of Collection`). Subclasses with another template layout (`WithMetadata<V, M> extends Collection<int, V>`) would get the positional `(TKey, TValue)` result applied to their own templates. A receiver union of the three classes still narrows per branch.
- filter/where then run the existing predicate matcher on the narrowed TValue and fall back to the param-narrowed result when it yields nothing. `reject()` gets only param narrowing (predicate inversion is a separate matter).

**Limitation:** `reject()`/`where()` on an `Eloquent\Collection` receiver do not reach the handler (declared on `EnumeratesValues`; the handler stays registered for `Support\Collection` and `LazyCollection` only), so only `filter()` narrows there.

**Rejected (probed dead end): narrowing scalar params when the user's file declares `strict_types=1`.** The coercion mode of a call is decided by the CALLING file. The caller is `Arr::where()`/`array_filter()` (`Collection`), a generator in `LazyCollection::filter()`, or `EnumeratesValues::reject()`'s wrapper. None of those Laravel files declares `strict_types`, and `array_filter` is internal, so callbacks run in coercive mode regardless of the user's file: `fn (int $x)` accepts `"5"` and the original `"5"` stays in the result.

**Boundaries:** `first`, `each`, `every`, `contains`, `partition`, `sortBy`, `keyBy`, `groupBy` do not qualify (early exit, or the result is not a kept subset). The receiver variable is not narrowed, and `Enumerable`-typed receivers and higher-order proxies are not covered.

### Narrowing handlers read what reached a type variable

**Decision:** `collect()` (since Psalm 7.40, vimeo/psalm#17180) and `new Collection()` leave the invariant `TValue` open as a Psalm type variable (`` `_0 ``), so a handler that inspects TValue atomics sees one `TTypeVariable` and declines. `CollectionFilterHandler`, `CollectionFlattenHandler` and `CustomCollectionHandler` (the model behind a paginator's `getCollection()`) resolve the inspected TValue with Psalm's `TypeVariableResolver::resolveTopLevel()`, which also counts items added later (`push()`) and follows nested variables, the same way Psalm resolves a `foreach` item. TKey and every other forwarded argument stay the event's own Union, so `GenericReceiver` keeps its identity check (#2380).

**Why not in Psalm:** the variable has to stay open so later uses can widen it; resolving the event's template arguments for every provider would pin them. `Collection::make()` and `LazyCollection::make()` return `static<…>` and are pinned already.

### `toArray()` keeps Laravel's return type (probed dead end, Psalm 7.2.1)

**Rejected:** a conditional `toArray()` return that maps `Arrayable` items to `array<array-key, mixed>`.
- On the class stubs (`Support\Collection`) the conditional resolves a concrete `Arrayable` item class, but a generic `Arrayable<int, int>` item keeps the raw `Arrayable` next to the mapped array (`Arrayable<int, int>|array<array-key, mixed>`), and so does an `Arrayable`-plus-scalar union (`...|int`), which is unsound.
- A narrower `Eloquent\Collection` return (`array<TKey, array<array-key, mixed>>`) breaks custom serializer overrides that only satisfy `Arrayable<TKey, TValue>`: a subclass declaring `array<TKey, TValue>` reports `LessSpecificImplementedReturnType`.
- A trait-level conditional on `EnumeratesValues` no longer reports the earlier `InvalidReturnType` on a subclass `toArray(): array` override; that objection is dropped.

### `setCollection()` keeps `@return $this` for paginator subclasses (probed dead end)

**Rejected:** `@return static<TSetKey, TSetValue>` on `setCollection()`. It is applied positionally to subclasses that reshape the template list (`Page<T> extends AbstractPaginator<int, T>` types its items as `int`; extra templates such as `TMeta` are dropped), and a userland `@return $this` override reports `ImplementedReturnTypeMismatch`.

**Accepted limitation:** An analyzer that doesn't apply `@psalm-this-out` to chained calls can retain the receiver's old templates in `$p->setCollection($c)->items()`. A separate call (`$p->setCollection($c); $p->items()`) still rebinds. `PaginatorSetCollectionChainKnownLimitationTest` checks both forms.

### `HigherOrderCollectionProxy` uses Laravel 13.31+'s `<TMethod, TValue, TCollection>` on every version (#1920)

**Decision:** `stubs/common/Support/HigherOrderCollectionProxy.phpstub` declares `TMethod of string`, `TValue` (covariant) and `TCollection of Enumerable` (covariant); the `Collection`, `LazyCollection` and `Eloquent\Collection` stubs type `$map` as `HigherOrderCollectionProxy<'map', TValue, Collection<TKey, TValue>>`. The runtime proxy is identical on all supported Laravel versions (12.27-13.30 only lack the annotation), so the shape lives in `common`, and user code written against Laravel's 3-argument type checks on every cell. `HigherOrderCollectionProxyHandler` reads TValue at index 1 and takes the `Enumerable` fallback key from TCollection (index 2), `array-key` otherwise.

**Rejected (probed dead ends, Psalm 7.2.1):**
- **Laravel's verbatim `static` as the third argument.** In a class-stub `@property-read` it resolves to `Collection&static`, an unparameterized object: TKey/TValue are lost for `Collection<int, X>`, `LazyCollection` and `Eloquent\Collection`, so the `HigherOrderCollectionProxy<'map', X, Collection<int, X>>` parameter reports `MixedArgumentTypeCoercion`. Each stub spells its own class out instead.
- **Laravel's bound `TCollection of Enumerable<array-key, TValue>`.** The stub `Enumerable` declares an invariant `TKey`, so `Collection<int, X>` violates the bound and a user `@param` with the 3-argument shape reports `InvalidTemplateParam`. `Enumerable<array-key, mixed>` fails the same way; only the bare `Enumerable` bound passes.
- **Invariant `TCollection`.** `HigherOrderCollectionProxy<string, X, Enumerable<int, X>>` then rejects `$collection->map` (`InvalidArgument`); covariance accepts it. `TMethod` stays invariant (as in Laravel): a `'map'` proxy given to a `'filter'` parameter is reported.

**Accepted limitation:** a non-generic subclass (`final class UserCollection extends Eloquent\Collection` with `@extends`) and a template-bound receiver (`@template C of Collection<int, X>`) still resolve their proxy from the vendor trait annotation or lose TValue; this is unchanged by the 3-argument shape. The handler keeps a `count >= 2` guard because that vendor annotation is still `<TKey, TValue>` on Laravel 12.27-13.30, where dropping the guard turns `$subclass->each->method()` into `mixed`.

### Property fetch through `HigherOrderCollectionProxy` (#2176)

**Decision:** Psalm types `$c->{proxy}->{prop}` through the item (`@mixin TValue`, or a stand-in `$proxy->__get('prop')` call when no item declares the property), and `HigherOrderCollectionProxyHandler::afterExpressionAnalysis()` wraps that item-level type with the method path's proxy mapping (`$c->map->id` is `Collection<int, string>`). The item type stays Psalm's own, so pseudo `@property`, model property providers, relations, item-level issues and item taint keep working. A `BeforeExpressionAnalysis` hook marks the fetch node (a node attribute, no static state) when Psalm will analyse it afresh instead of reading it from scope. Only marked fetches are retyped: the hook copies the taint `parent_nodes`, keeps the `?->` short-circuit null apart from the item's null (`NullsafeChainState`) and overwrites the scope entry, so a re-read is never wrapped twice and a narrowing (`if ($p->max->n !== null)`) keeps working. Psalm also analyses some fetch nodes twice in the same node data (the `getIterator()` stand-in of a `foreach`, ArrayAccess `offsetGet()`) and combines the new type with the node's current one; the Before hook puts the item-level type back on a node that still holds the retyped one, so a call receiver without a scope entry (`foreach (collect($rows)->map->id as $id)`) is wrapped once too. The `__get` stand-in answers the item-level value only (the array-shape offset for array items), so wrapping happens in one place. The proxy's type is recorded as a node attribute when the `$c->{proxy}` fetch itself finishes, because the stand-in overwrites that node's type with a single non-null atomic (it writes to a shallow copy of the node data, which shares the type storage), dropping a nullable receiver's null and the other branches of a union. Receivers: one plain two-slot collection, or a union of collections branch by branch, as for a method call. Any other receiver whose proxy type is known (a template, including one bound by a union of collections, a non-generic or template-reshaping subclass) gets the mapping over `Enumerable` for each proxy branch, and a fetched object that is not only the proxy declines. Psalm 7 has no property-fetch result event (the counterpart of `AfterMethodCallAnalysis`); once it ships one, the Before hooks, the node attributes and the scope write can go.

**Accepted limitations:**
- A fetch that is the direct operand of isset(), empty() or unset() keeps the item-level type. The proxy has no `__isset()`, so PHP's property check there finds nothing (isset() is false, empty() true); a never-null collection type would report "always isset". The scope entry Psalm writes there also keeps a later plain read of the same fetch item-level, and isset() on a fetch already read reports "always isset". Pinned by `HigherOrderProxyPropertyFetchIssetKnownLimitation`. Everywhere else PHP reads the fetch through `__get`, so it is wrapped: the left side of `??` (`$c->map->x ?? $d` is the collection) and a fetch behind an array dim, a property or a method call inside isset()/empty()/unset()/`??`.
- The wrap is only as precise as Psalm's item-level type: a union of collections gets the combined item type in every branch. Pinned by `HigherOrderProxyPropertyFetchItemTypeKnownLimitation`.

**Rejected (probed dead ends):**
- **`PropertyTypeProvider` on the proxy.** `PropertyTypeProviderEvent` has neither the fetch node nor the receiver's type params, so it cannot tell `map` from `filter` or read TKey.
- **A stub fix.** Stubs merge `@mixin` annotations, so the proxy's `@mixin TValue` cannot be removed and the item-level result cannot be replaced at declaration level.
- **Retyping the node only.** Psalm has already cached the item-level type under the fetch's scope key, and `$c->map->id->all()` then reads that cached `string` as the receiver and throws `AssertionError: We must have some types here!` (`MethodCallAnalyzer.php`). The scope write is mandatory, and with it, freshness detection: wrapping every read wraps a scoped re-read twice.
- **An independent item resolver** (keyed-array offsets plus `Properties::getPropertyType()`, or stripping the proxy's templated mixins so every fetch takes `__get`). Recomputing on every read overwrites a narrowed scope entry, and it re-derives Eloquent magic (accessors, casts, columns, relation properties) with a narrower resolver than the providers Psalm already ran, widening to `mixed` where it cannot; stripping the mixin also loses item-level method analysis and item property taint.
- **Desugaring to the runtime call** (analysing a synthesized `$c->map(fn ($v) => $v->prop)`). It swaps `StatementsAnalyzer` node data and analyses a closure from inside a hook, emits item-level issues a second time at the same location, costs a closure analysis per fetch, and still needs the `__get` decline and the scope write.
- **An upstream property-fetch result event.** Absent in Psalm 7.2; it would replace the Before hook and the scope write, but needs a Psalm release and a raised floor first.

### `tap()`/`pipe()`/`chunkWhile()`/`whenEmpty()` callback params are typed by class stubs, not a handler (#1900)

**Decision:** the `Collection`, `LazyCollection` and `Eloquent\Collection` stubs re-declare `tap()`, `pipe()` and the `whenEmpty()` family with the class and its templates as the callback param (`callable(\Illuminate\Support\Collection<TKey, TValue>)`) instead of Laravel's `callable($this)`, and `chunkWhile()` passes a plain `Collection<TKey, TValue>` chunk, which is what `LazyCollection::chunkWhile()` builds. Laravel's `callable($this)` gives an untyped closure param the unresolved `static` (the enclosing class inside a class body), so every untyped closure was rejected. The `whenEmpty()` family declares its callable return as `T|null` and returns `(T is void ? $this : (T is null ? $this : $this|T))`, matching `$callback(...) ?? $this`.

**Rejected (probed, Psalm 7.2.1):**
- **A per-call-site params handler** (~320 code lines, #1901): same result for the three classes, plus subclasses, at the cost of receiver-shape modeling (template-mapped chunk keys, unions, defaulted and declared slot params), a large surface to keep correct.
- **Trait-level `callable(static<TKey, TValue>)` or `callable(\Illuminate\Support\Enumerable<TKey, TValue>)`** in `EnumeratesValues`: the first still infers an unresolved `static`, the second rejects `fn (Collection $c)` with `ArgumentTypeCoercion`. `callable(self<...>)` in a trait stub no longer crashes Psalm, but it leaves an untyped closure param an unresolved `self<int, string>` that the call then rejects.
- **`@return $this|T` with a plain `T` callable return** in the `whenEmpty()` family: a `void` or `null` callback leaves `|null` in the result although Laravel returns `$this` then.

**Subclasses:** a user subclass keeps Laravel's `EnumeratesValues` declaration, because a stub override of a trait method does not reach subclasses (vimeo/psalm#12158). Its `callable($this)` params resolve to the subclass: `tap()`/`pipe()` since Psalm 7.3 (vimeo/psalm#13494), the `whenEmpty()` family since Psalm 7.13. `chunkWhile()` is a `Collection` method and is typed there too. Pinned by the `subclass()` case of `CollectionCallbackParamsTest.phpt`. Once Psalm inherits the override, a subclass callback param becomes the base class, and a closure typed with the subclass (`fn (UserCollection $c)`) would be reported. <!-- @todo-by https://github.com/vimeo/psalm/issues/12158 check the subclass() case once stub trait-method overrides reach subclasses -->

### `diff()`/`intersect()` inputs are widened; `union()`/`replace()` widen the result (#1892)

**Decision:** on `Collection`, `LazyCollection` and `Enumerable`, `diff`/`intersect` take `Arrayable<K, V>|iterable<K, V>` with method templates `K of array-key` and `V of TValue|scalar|null|\Stringable|resource`. `union`/`replace` return `(Collection<TKey|K, TValue|V> is Collection<TKey, TValue> ? static : Collection<TKey|K, TValue|V>)`, with the declaring class in each stub: `static` while the input's key and value fit `TKey`/`TValue`, otherwise the widened declaring class. Laravel binds the input to `TKey`/`TValue`, which rejects `$dogs->diff($cats)` although the input is only compared against.

**Why method templates:** `Arrayable` is invariant, so a fixed `Arrayable<array-key, mixed>` rejects an `Arrayable<int, string>`. The value bound keeps what `array_diff()`/`array_intersect()` can compare: they compare string representations and fail on a value without one (an array or a plain object).

**Why not `static<TKey|K, TValue|V>`:** the arguments are positional, so on `Bag<T> extends Collection<int, T>` they would land on `T` and turn `Bag<string>::union(['abc'])` into `Bag<int>`.

**Why the condition is on the whole collection:** Psalm decides a conditional per member of the type it is on. `(V is TValue ? …)` with `int|string` for a `string` receiver gives `static|Collection<string, int|string>`, which an invariant `Collection<string, int|string>` declared return rejects. One generic type is a single member.

**Accepted limitations:** a receiver built from literals (`collect(['abc'])`) holds open type variables, which Psalm takes any input to fit, so `collect(['abc'])->replace([1])` stays `Collection<0, 'abc'>`. Laravel's own `iterable<TKey, TValue>` param infers the same, so this is no worse than without the override (`CollectionUnionReplaceOpenReceiverKnownLimitation.phpt`). A non-fitting input loses the subclass: `Eloquent\Collection<int, Customer>::union($vehicles)` is a Support `Collection<int, Customer|Vehicle>`, although Laravel returns an Eloquent one. `Eloquent\Collection`'s own `diff()`/`intersect()` keep Laravel's `iterable<array-key, TModel>` (they compare model keys). A user subclass of a collection keeps the inherited Support declaration (vimeo/psalm#12158).

## Factories

### The count lives on the concrete factory class, as a synthesized `TCount` template (#2188)

**Decision:** the Factory stub declares `@template-covariant TCount of int|null = int|null` and returns `TCount is null ? TModel : Collection<int, TModel>` from `create()`, `make()`, `createQuietly()` and `lazy()`. `FactoryModelBindingHandler` gives every user `Factory` subclass written as `@extends Factory<User>` (or no docblock) its OWN `TCount` template, and remaps `template_extended_params[Factory]['TCount']` to it (and through every synthesized ancestor, `Factory` listed first because Psalm's `new` resolves the first entry that names the template). Every call that sets the count then returns the CONCRETE class carrying it, so custom methods such as `admin()` stay callable:

| Call | Type |
|---|---|
| `User::factory()`, `factory(null)`, `factory([...])`, `factory(fn ...)`, `factory(state: [...])` | `UserFactory<null>` |
| `User::factory(3)`, `factory('3')`, `factory(count: 3)`, `factory(0)`, `factory(1)` | `UserFactory<int<2, max>>` |
| `new UserFactory(3)`, `UserFactory::times(3)`, `->count(3)`, `->forEachSequence(...)` | `UserFactory<3>` / `<int<2, max>>` |
| `new UserFactory()`, `UserFactory::new()`, `->count(null)` | `UserFactory<null>` |
| an argument that is not decidable, or any unpack | `UserFactory` with the count `null` or `int<2, max>` (the union) |

"Some non-null count" is the sentinel `int<2, max>`. Laravel returns a `Collection` for EVERY non-null count (`0` and `1` included), so the conditional is `TCount is null`. A literal sentinel (`2`) is rejected: passing `UserFactory<3>` to a `Factory<User, int>` parameter makes Psalm's `GenericTypeComparator` rewrite the variable to `UserFactory<3, int>` (it indexes the input's type params by the container's slot), which then fails the next call. A range never takes that branch.

**Where each piece lives:** `Handlers\Eloquent\Support\FactoryCount` is the shared contract: the hierarchy gate and descendant index, the synthesis marker, the body rule, the count classification, the single / plural / unknown unions and `withCount()`. The four handlers below depend on it and NEVER on each other (no handler calls another handler's static method), and its `reset()` is the only per-run state they share (`Plugin::resetInvocationState()`). `FactoryModelBindingHandler` (synthesis, strictly AFTER its binding pass: a template on a bare `class TaskFactory extends Factory` makes `template_types` non-empty, which the binding pass reads as a user `@template` and skips); `FactoryCountTypeProvider` (`count()`, `times()`, `forEachSequence()`, `new()`, plus the shared count classification); `ModelFactoryMethodTypeProvider` (`Model::factory()`, including an explicit `@use HasFactory<XFactory>`, whose declared `TFactory` it re-types with the count); the stub constructor `@param TCount|int|null $count` (`new UserFactory(3)` infers `UserFactory<3>` with no expression hook; `|int|null` keeps `new SoloFactory(3)` legal for `@extends Factory<User, null>`).

**`factory()` count:** the first positional or `count:` argument, classified by Laravel's `is_numeric()`. int, float and numeric-string are plural; null, array, callable and bool are a state or nothing; any other type is the union. Any unpack, or a named argument other than `count:` / `state:`, is the union.

**Declines (the union or the declared return stands):**
- **One gate, hierarchy-wide:** `FactoryCount::runsLaravelCountPath()` decides every definite count: the synthesis, `count()`, `times()`, `forEachSequence()`, `new()`, `Model::factory()`, the user-method answers, and Laravel's own fluent methods (`set()`, `state()`, `has()`, ...). A class qualifies only when neither it, nor any known descendant, nor a user ancestor between it and Laravel's `Factory`, declares a method that `Factory` declares.
- "Laravel declares" is read from `Factory`'s storage (its own methods plus those of `Macroable`, `ForwardsCalls` and `Conditionable`), never from a hand list. The declaring class must be `Factory` or one of its traits, never a namespace prefix.
- Exempt: `definition()` (abstract in Laravel) and a `configure()` whose body passes the keep rule below (`return $this;` passes).
- Why so wide: any such method can set a count (`__construct`, `count()`, `state()`, `newInstance()`) or run before a rebuild captures it (`modelName()`, `newModel()` and `guessRelationship()` run inside `has()` before `newInstance()`). An `F<null>` parameter may also hold a descendant whose `set()` or `state()` override changes the count, so a Laravel fluent method answers the unknown count when any descendant declares one.
- A class that declares one is not synthesized, so its count stays the default `int|null` (`factory(3)`, `new X(3)`, `X::new()`, `times()` and `forEachSequence()` answer the union; `new X(n)` goes through the stub constructor, which cannot be gated per class). A literal `Class::times()` / `Class::new()` or a `final` class names the exact class, so only its own declarations count. A bare `Factory` type is the user's own contract and stays trusted. The descendants come from `indexDescendants()`, rebuilt at every population.
- If it also leaves `TCount` at the default, `count()`, `times()` and `forEachSequence()` return a receiver of exactly that class unchanged, keeping its class, `&static` and `TModel` (#2313). Rejected: declining onto a stub `@return static`, which also retypes first-class callables, intersections and mixin proxies.
- No concrete factory discovered (a broad `newFactory(): Factory` return): the factory class and its count semantics are unproven, so `factory()` with ANY argument is the union (`factory(3)` counts the factory, an array or callable is a state), as on 4.x; `factory()` with no argument stays a single model (4.x behavior, a bare `Factory<Model>` contract).
- A user override of the model's `factory()`: the override owns its return type.
- An explicit second template argument (`@extends Factory<User, null>`, `<User, int>`), and every class extending one, or a class that already declares its own `TCount`: a user contract the plugin does not rewrite. `@extends Factory<User, null>` therefore still types `new SingleFactory(3)->make()` as `User` (the constructor cannot be gated per class). The calls that SET a count still answer the base `Factory<User, count>`, as `count()` and `times()` do: `forEachSequence()` (Laravel's `state(...)->count(count($sequence))` is always plural), and `Model::factory($n)` through an explicit `@use HasFactory<XFactory>` or a discovered factory, unless the argument is definitely a state or absent (`factory()`, `factory([...])`, `factory(fn ...)`, which keep the declared class). An undecidable argument is the unknown count. A class that declares a Laravel method (the gate above) has no explicit contract, its count is the default `int|null` already, and it stays the concrete class so its custom methods remain callable.
- `static::factory()`, `$class::factory()`, `$class::new()` on a NON-final class: a subclass may override the method and preset a count, so the count is unknown. A `final` model or factory, and a literal `User::factory()`, are exact.
- A `: self`, `@return self`, bare `Factory` or own-class return on a custom method whose body FAILS the rule below drops the count (the declared type reads the default `int|null`). With a body that passes it, the receiver comes back (next section).
- A union of receivers: the providers fire per atomic, so `UserFactory|OtherFactory` gives one answer per member. A receiver intersection (`UserFactory<null>&Marker`) keeps every member other than the factory atomic, and `&static`; only the factory's count is widened or replaced.
- A factory held in a variable, property or parameter typed as the bare class keeps the default `int|null`, so `create()` is the union.

**User methods (rule over the WHOLE body):** Psalm's own `static` substitution carries the receiver's count into the result, which is only true if the body keeps it. `FactoryUserMethodCountProvider` (registered per marked class in its own `AfterCodebasePopulated` hook, which `Plugin::registerHandlers()` registers AFTER `FactoryModelBindingHandler` so the marks exist; it fires whatever the analysis order) asks `FactoryCount::keepsCount()`, which reads the method AST. The rule holds only when every statement of the body is `return <expr>;` (a property write, assignment, call statement, `unset`, `if`, loop, etc. fails it) and each returned expression is `$this` or a call chain rooted at `$this` where:
- each call is one of `state`, `sequence`, `crossJoinSequence`, `set`, `for`, `has`, `hasAttached`, `afterMaking`, `afterCreating`, `connection`, `recycle`, or `withoutParents`, each resolving on the class to the very method Laravel's `Factory` declares (an override or a trait method aliased over the name, such as `use Conditionable { when as state; }`, fails). A call served by `__call` (a `has*` / `for*` forwarder, including one the #2215 provider proves; a macro; `trashed`) never passes: Laravel checks the macro registry first, so a macro named `hasBatch` can change the count;
- each argument is inert: a scalar or other literal, a constant fetched by name, `X::class` / `X::CONST` with a NAME class, a negative number, an array of such items (no unpacking), a closure or arrow function (as a value, never invoked), or a variable that is a by-value PARAMETER of the method with a DECLARED type (native or docblock) whose every atomic is a scalar, `null`, an array, list or shape of those, a `Closure`, or a `Model` subclass (solidtime's `forProject(?Project $p)` stays precise). An untyped, `mixed`, `iterable`, `callable`, collection or other object parameter, a by-reference or variadic one, a local variable and `$this` are not inert: `recycle($models)` iterates a user `Support\Collection` whose `all()` may bump the count. A closure given to `state()` / `sequence()` runs on attributes, never on the factory, so its body is irrelevant. Anything that evaluates an expression first fails the rule: `(expr)::class` / `(expr)::CONST` (the expression may be `$this->touch()`, which sets the count before `set()` rebuilds the factory), a call, `new`, an assignment, an include, any property fetch (`$this->prop` too: an undeclared property runs `__get()`, which may write the count), an unpacked argument (`state(...$args)` iterates user code before the factory is rebuilt), an interpolated string (a known precision limit, e.g. `->has(Post::factory()->count(3))`).

What is answered, by declared return:
- `static` / `$this`: rule holds, Psalm's own substitution (the receiver's count, intersections and `&static` intact); rule fails, the receiver at the unknown count (`&static` and intersection members kept).
- `self`, `@return <declaring class>` or bare `Factory` (no generics, no union): rule holds, the RECEIVER type with its count, so `User::factory(3)->forOrg($o)->admin()->create()` is `Collection<int, User>` and `admin()` stays callable after a `: self` / `: Factory` method (solidtime's `forProject(?Project $p): self { return $this->state(fn (array $a) => [...]); }`). Rule fails, today's declared type (default count, sound). A union or class-string receiver also falls back to the declared type.
- any other shape (`static|T`, `static|null`, `list<static>`, `array{f: static}`, `Closure(): static`): rule holds, declined (null) so Psalm substitutes the method's templates (`@return static|T` with `42` stays `...|42`). Rule fails, declining would be unsound (`static` would expand to the receiver's count), and the provider has no template result to substitute from, so it answers every `static` AT ANY DEPTH (a `MutableTypeVisitor` walk, not only top-level atomics) as the receiver at the unknown count and any top-level template atomic as its bound (`T of int` gives `int`, an unbounded `T` gives `mixed`). That loses the argument-inferred `42`, and it is the documented price of staying sound.
- Widening replaces ONLY the factory atomic's count. A declared `F&Marker&static` (or `list<F&Marker&static>`) keeps `Marker` and the receiver's `&static`, at any depth.

**Override gate (every declared shape):** the rule holds for a receiver only if it holds for EVERY implementation the receiver can dispatch to: a parameter typed `F<null>` may hold a subclass that overrides `nativeSelf()` with `return $this->count(2);`, or overrides `state()` under an unchanged `state([])` body. `FactoryCount::indexDescendants()` builds a map of ancestor to known `Factory` descendants from the list `FactoryModelBindingHandler` already walks (so it is rebuilt at every population), and the verdict is `runsLaravelCountPath()` (no Laravel method declared on the receiver or a descendant) plus `keepsCount()` on the receiver AND on each descendant (an override of the user method itself fails the rule). A failing verdict takes the existing failure answer (`static` becomes the receiver at an unknown count, `self` / `Factory` keep the declared default-count type), so the result is a sound union. Rejected: a `final` method as a shortcut, because its chain still dispatches `state()` / `set()` on `$this`, which a subclass may override; a final class has no descendants, so it passes naturally. Cost: one descendant override anywhere (including an overridden `set()`) makes the ancestor's methods unknown for ancestor-typed receivers, which is the price of "known descendants" being the closed world the analyzer sees. Storage reads are guarded: an unreadable class is not proven.

Anything else (`count()`, `forEachSequence()`, `times()`, `new static`, `parent::`, a helper, a closure call, an abstract or bodiless method) fails the rule. `sequence()` and `crossJoinSequence()` only add a state, while `forEachSequence()` sets a count. `when()` and `unless()` are not kept: their callback result replaces `$this` and may carry another count. The per-method body proof is cached per method id together with the `MethodStorage` it was read from (a rescanned file brings a new storage, so it is proven again); the per-receiver verdict is NOT cached (a few map lookups per class). The gate compares method identity, not ownership: a name passes only when the class's `declaring_method_ids[name]` equals the one `Factory` itself declares.

**Language-server `reloadFiles()`:** it does not refresh `AfterCodebasePopulated` state, which is where the descendant index (this feature), `FactoryModelBindingHandler`'s binding and synthesis, and `ModelMetadataRegistry` live. After a reload they describe the codebase as populated, and that is accepted for all of them rather than patched for factories alone. Only the body proofs follow a rescan.

**Ownership of the synthesized slot:** recorded at synthesis time, by identity: the class that received the synthesized template carries a marker in its storage's `custom_metadata` (`FactoryCount::hasSynthesizedCount()`, written by `FactoryCount::markSynthesized()`). It is never inferred from the template's shape: a user `@template-covariant TCount of int|null = null` with `@extends Factory<User, TCount>` has the very same projection into `Factory<User, TCount>`, and stays the user's (`copy(): static { return clone $this; }` keeps `User`). A repeated run over the same storage finds its own marker again.

**Late static identity:** when the receiver is `static`-typed (`$this`, `static::times()`), the provider result keeps `&static`, as Psalm does for a declared `static` return. A `@return static` method returning `$this->forEachSequence(...)` or `$this->count(n)` raises no `MoreSpecificReturnType` / `LessSpecificReturnStatement`.

**`has*()` / `for*()` forwarders:** typed by their own provider pair (next section, #2215), which keeps the count by answering the receiver.

**Accepted soundness gap (receiver mutation):** a method whose body fails the proof widens the factory it RETURNS, not the variable it was called on. `$f->change();` (result discarded, `change()` sets `$this->count`) leaves `$f` typed at its old count, as does reusing one factory whose permitted state closure changes `$this->count` between two `make()` calls. Pinned by `FactoryCountReceiverMutationKnownLimitation.phpt`; the caveat docblock in `FactoryUserMethodCountProvider` is the source of truth.

**Covariance:** the providers build `UserFactory<null>` and `UserFactory<int<2, max>>`, while a declared `Factory<User>` means `Factory<User, int|null>`. `@template-covariant` accepts the narrower counts; `TCount` appears only in return positions, so it is sound. `FactoryCountCovarianceTest` pins both directions.

**Omitted `@extends` argument:** `TModel` has no default, so a factory the plugin cannot bind (`class PhantomFactory extends Factory`, no `$model`, no convention match) reports `MissingTemplateParam`. `FactoryModelBindingHandler` still silences it when it resolves the model. An abstract base with its own `@template` now reports `expecting at least 1` (it gained the defaulted `TCount`).

**Pinned by:** `FactoryCountInferenceTest` (the acceptance table), `FactoryCountDeclineTest` (every decline above), `FactoryCountOverrideGateTest`, `FactoryCountOverrideNamespaceTest` and `FactoryCountHierarchyGateTest` (the gate), `FactoryCountInertArgumentsTest` (the argument policy), `FactoryCountWideningIntersectionTest` (widening keeps declared intersections), `FactoryCountUserMethodTest` (the body rule and late static identity), `FactoryBoundCountDefaultTest`, `FactoryCountArgumentSoundnessTest`, `FactoryCountCovarianceTest`.

**Rejected (probed on Psalm dev-master, 7.0 line):**
- **`TCount = null` class-wide.** Unsound: `User::factory(3)->make()`, `(new UserFactory(3))->make()` and `new UserFactory(count: 3)` would all type as a single model.
- **Option B, a chain-walking return provider on `make()` / `create()`.** It reads the receiver expression back to `factory(3)` / `new X(3)` / `count()`. It loses the count as soon as the factory is held in a variable (`$f = User::factory(3); $f->admin()->create()`), in a ternary, a conditional assignment or a bare `UserFactory` parameter, and `User::factory()->count(3)->admin()` is `UndefinedMagicMethod` because `count()` returns the base `Factory`. Making `count()` return the bare subclass fixes the chain but degrades `$v = User::factory()->count(3); $v->create()` to the union.
- **Option C, returning the intersection `UserFactory&Factory<User, int<2, max>>`.** `make()` resolves through the `Factory<>` member, so on this Psalm the intersection does help, but it costs more than it buys: false `InvalidArgument` where it meets a `Factory<User, null>` parameter, a lost closure parameter type in `when(true, fn ($f) => ...)` (`MissingClosureParamType`), no called class on an intersection receiver (`count()` must rebuild it from the receiver node), verbose types, and every chain provider must handle intersection receivers.
- **`TGenericObject` on a class with no template** (`UserFactory<3>` without the synthesis): `make()` / `create()` ignore it and stay the union. `@psalm-this-out` mutates the receiver variable, and a stub-only `static<A, B>` is positional, so it breaks on reshaped templates.
- **An `AfterExpressionAnalysis` hook on `new UserFactory(3)`.** Unneeded: the stub constructor parameter infers it.
- **Proving "no count" at the call site.** Sound for a chain of `new X()` / `X::new()` / `Model::factory()` followed by calls other than `count`/`times`/`forEachSequence`/`when`/`unless`, but a factory held in a variable or property still gets the union.

**`resolveFactoryName()`:** the stub does not re-declare it, so Laravel's `class-string<Factory<TClass>>` takes the `TCount` default and `(new $class())->create()` is `Customer|Collection<int, Customer>` for `resolveFactoryName(Customer::class)` (Psalm 7.12 substitutes `TClass` inside the nested `class-string`, vimeo/psalm#14278). Intended: a class-string cannot rule out a subclass that counts itself, the same rule as a factory held as the bare class. Pinned by `FactoryResolveFactoryNameTest`.

### `has{Relation}()` / `for{Relation}()` are a return-type + params provider pair gated on a proven relation (#2215)

**Decision:** `FactoryRelationMethodProvider` answers `$factory->hasLinks(...)` / `->forTeam(...)`, which Laravel's `Factory::__call()` forwards to `has()` / `for()` on the relation `Str::camel(substr($method, 3))`. The answer is the receiver itself, so `TCount` (#2188), `&static` and intersections ride along (`User::factory()->hasLinks(2)->create()` is `User`, `User::factory(3)->...` a `Collection`), at the unknown count when a known descendant owns its count, as for Laravel's own `has()`.

**Mechanism:** a return-type + params provider pair, registered in `AfterCodebasePopulated` on `Factory` (a bare `Factory<User>` receiver) and on every descendant (providers dispatch on the receiver's exact class). On the magic path Psalm asks the return-type provider first and then runs `checkMethodArgs()`, whose `getMethodParams()` throws unless a params provider answers. No `MethodExistenceProvider`: it gets no receiver (cannot tell `Factory<User>` from `Factory<Team>`) and would make `methodExists()` true for every caller. Not pseudo-methods injected at population (`MacroHandler` style): they are per class, so `Factory<User>` cannot be served, and the unknown count cannot be expressed.

**Gate (otherwise reported as before):** an instance call whose spelled name starts with lowercase `has` / `for` (Laravel's prefix test is case-sensitive; a static call reaches `Macroable::__callStatic`); the class has no real method of that name (on an abstract class also none it inherits unimplemented from an interface, `overridden_method_ids`, as Psalm's `methodExists()` reads it) and no `pseudo_methods` entry (own, trait or ancestor `@method`, boot macros), since Psalm resolves pseudo-methods only after the providers; `__call` is Laravel's own; every receiver atomic binds `TModel` (`ClassLineage::projectedTemplate()`) to one model; that model's method, named by the suffix without `_` and case-insensitively, is a relation.

**"A relation"** (`RelationResolver::isRelationMethod()`): the method exists, is not one of `Model`'s own builders (`hasHasMany()` stays reported), and declares a `Relation` return type or declares none and `RelationMethodParser` reads one from its body. Runtime calls `getRelated()` on it, so a non-relation stays reported.

**Arguments:** `has{X}(int|null|array<string, mixed>|callable|Sequence $count = null, array<string, mixed>|callable|Sequence|null $state = [], array<string, mixed> ...$sequence)` and `for{X}(array<string, mixed>|callable|Sequence|null $state = [])`: Laravel reads a `null` state as `[]`, and the all-arrays tail is the sequence form (13.2+). The `callable` is plain, because Psalm compares a `Sequence` through its `__invoke()` (`@return mixed`) and would report `MixedArgumentTypeCoercion`. Any unpacked argument makes it `mixed ...$parameters`: Psalm checks an unpack against every remaining parameter.

**Known gaps:**
- A macro registered after boot under a forwarder name is invisible (as for `MacroHandler`).
- Any relation kind passes: `forLinks()` on a `HasMany` throws, `hasTeam()` on a `BelongsTo` creates nothing.
- A `protected` / `private` relation, or one with required parameters, passes but throws.
- With an unpack, and with named arguments (`hasLinks(count: 3)`, ignored by Laravel), arguments go unchecked.
- A call served by `__call` never passes the user-method body rule, so a wrapper like `withLinks(): static { return $this->hasLinks(2); }` gets the default count.
- `static::hasLinks()` / `self::hasLinks()` inside an instance method stays reported, as does a factory with its own `__call`.
- A descendant that declares the same `has*` / `for*` name or its own `__call` is not seen through a parent-typed receiver.
- A mixin method of that name is not seen. An interface `@method` of that name wins, as Psalm resolves it (`Internal\MagicCallSlot::isFree()`).

**Pinned by:** `FactoryRelationMagicMethodTest`, `FactoryRelationMagicMethodDeclineTest`.

## Variance

### Paginators are covariant in `TValue`; `Support\Collection` stays invariant

**Decision:** The three paginator contracts and the five paginator classes in `stubs/common/Pagination/` and `stubs/common/Contracts/Pagination.phpstub` declare `@template-covariant TValue`, exactly as Laravel does; `TKey` stays invariant (#1860, paginator half). The contracts use Laravel's `TValue` name, not the former `TItem`. `Support\Collection` and `Eloquent\Collection` variance is a separate decision (#410) and is not changed here.

**Why:** Laravel 13.36 types `BelongsToMany` results as `TRelatedModel&object{pivot: TPivotModel}`, so `$post->tags()->paginate()` is a `LengthAwarePaginator<int, Tag&object{pivot: Pivot}>`. With an invariant `TValue` it could not be returned as, or passed to, `LengthAwarePaginator<int, Tag>`, a type Laravel itself accepts. A paginator is read-mostly, so covariance is sound for the common surface; the intended writes go through `setCollection()` / `through()`, whose `@psalm-this-out` retypes the receiver variable to the new value type (they still mutate the object in place; see Boundaries).

**Boundaries:**
- Accepted hole: a helper typed `LengthAwarePaginator<int, Model>` that receives a `LengthAwarePaginator<int, MechanicSpecialization>` can replace its items in place, and the caller keeps reading the narrower type. Not caught:
  - `$p->getCollection()->transform(fn (Model $_): Model => new Mechanic())`: `getCollection()` returns the live wrapped collection, not a copy.
  - `$p->through(...)` and `$p->setCollection(...)`: both mutate the same object at runtime; `@psalm-this-out` rebinds only the static type of the callee's receiver variable, never the caller's alias.
  - `offsetSet`, and a forwarded `push`/`put` (`@mixin` / `__call` onto the wrapped collection).
  Laravel's own PHPDoc has the same hole. Pinned by `PaginatorCovarianceKnownLimitationTest.phpt`.
- Unrelated value types are still rejected (`LengthAwarePaginator<int, Tag>` is not a `LengthAwarePaginator<int, User>`).
- Do not widen `Support\Collection` by copying this: a collection is routinely written through, which is why its variance is a separate decision.

### `BelongsToMany` / `MorphToMany` are covariant in `TPivotModel` (#1944)

**Decision:** All five `TPivotModel` declarations (`stubs/common/` `BelongsToMany` and `MorphToMany`, plus the `stubs/13/`, `stubs/13.5.0/` and `stubs/13.41.0/` `BelongsToMany` re-declarations) are `@template-covariant`. A version dir re-declares the class header, so the flag must be on every copy or Psalm keeps the last-loaded (invariant) one.

**Why:** a pivot refined with its `withPivot()` columns (`Pivot&object{role: string}`) must still satisfy every existing `BelongsToMany<..., Pivot, 'pivot'>` return and parameter. TPivotModel has no input position: callbacks receive it (covariant) and `$using` is a `class-string<TPivotModel>`.

**Rejected:** refining the slot while keeping it invariant. Every existing plain `Pivot` declaration on a `withPivot()` body then fails with `InvalidReturnStatement` / `InvalidArgument`.

### A `*` type argument stays a `*` where a handler hands the argument through (#2380)

**Decision:** every handler that answers a generic object over its receiver's type arguments builds it with `Internal\GenericReceiver::rebuild()` (relation forwarding, `filter()` / `whereNotNull()` narrowing, higher-order collection proxies, direct `keyBy()` / `groupBy()`, the factory count). The answer holds a `*` exactly in the slots handed the receiver's own Union instance; a slot the handler computes is a known type. Receivers without a `*` get the object that was always built.

**Why:** Psalm keeps a `*` as a marker on the atomic, with no public getter or setter; `type_params` holds the bound. `new TGenericObject($class, $receiver->type_params)` therefore turns "unknown" into "exactly the bound" and accepts writes the receiver rejects (`each` returns the receiver itself).

**Rejected:**
- An equality gate (`setTypeParams()` on the receiver atomic, as #2378 first did). It keeps the marker of a recomputed slot that happens to equal the bound: `Collection<int, *>->map->foo()` (a proxied `mixed`) stayed `Collection<int, *>`, `Collection<*, X>->keyBy->getKey()` (an `array-key` key) stayed `Collection<*, X>`. It also picked the first atomic of a same-class union and made every answer a docblock type.
- Psalm's outermost form for `partition`, `Collection<int<0, 1>, *>` (its rule for the declared `static<int<0, 1>, static<TKey, TValue>>`). Psalm must put the `*` on the outermost invariant argument because it cannot know the outer object is new. Laravel builds it (`newInstance([newInstance($passed), newInstance($failed)])`), so `Collection<int, Collection<*, X>>` is sound: both the result and a bucket reject the `array-key` typed parameter. A bucket of the outermost form reads `mixed`, and a plugin cannot create a marker anyway. The inner groups of `groupBy` follow the same rule.

**Boundaries:**
- A marker cannot move to another class or arity: the proxy `map` of an `Eloquent\Collection` answers the base `Collection` (`toBase()`), built new as before. A proxy answer that recomputes TKey or TValue keeps markers only on a class whose layout is proven `<TKey, TValue>`: identity cannot tell a reordered subclass's slots apart.
- The answer is not a docblock type: without a surviving marker the newly built object is answered, so `RedundantCondition` on a forwarded relation stays the v4.23.1 kind (`RebuiltReceiverIssueKindTest.phpt`).
- Template-bound receivers (`C of Collection<*, X>`) still lose the `*`: the node type holds the template, not the class.
- Not a handler matter: `getQuery()` of a `HasMany<*, X>` is `Builder<Model>`. Psalm reads a `*` bound to a covariant argument as the bound, and the stub declares `Builder::TModel` covariant. The cost is the hole every upcast `Builder<Customer>` already has: `mergeConstraintsFrom(Builder<TModel>)` accepts any model's builder, where `Builder<*>` would reject it. Closing it needs an invariant `TModel`, a separate variance decision (`Relation/StarProjectionCovariantBuilderTest.phpt`).

## Facades and Stub Strategy

### First-party facade `mixed` pseudo-methods get per-method stubs, not root-signature promotion

**Decision:** When Laravel's generated facade `@method` tag returns `mixed` but the underlying root method is templated (and would infer a precise type), add a real static method to `stubs/<layer>/Support/Facades/<Facade>.phpstub` copying the root signature. `FacadeStubPrecedenceHandler` then drops the pseudo-method, so Psalm uses the typed stub. Covered: `Cache::remember`, `rememberForever`, `flexible`, `sear`; `Cookie::queued`; `Context::scope` (#1368, #1737).

**Why:** A targeted stub is surgical and safe. The rejected alternative, generically promoting the root's `MethodStorage` over any `mixed` pseudo in `FacadeMethodHandler` or via `AtomicStaticCallAnalyzer::checkPseudoMethod()`, was probed in #1737 and ruled out for two reasons: (a) a full census of first-party facade `@method` tags found only four `mixed` pseudos with a more-precise templated root (all four are now stubbed); the remaining `mixed` pseudos are `mixed` in the root too, so generic promotion changes nothing for them; (b) root params are often narrower than pseudo params, `Cache::get`'s pseudo accepts `\UnitEnum|array|string $key` while the root is untyped, so swapping them would introduce new false-positive `ArgumentTypeCoercion` errors. `FacadeMethodHandler` is also not an alternative: it is wired only for app facades and returns the raw declared return without template inference.

**Known limitation:** A userland subclass of such a facade that declares its own same-name static method inherits the stub's signature checks.

### App facades whose root forwards through `__call` are unsealed (#2138)

**Decision:** `AppFacadeRegistrationHandler` sets `sealed_methods = false` on an app facade with no seal of its own when PHP would forward an unknown static call to the root's `__call`: the root has a `__call` that is not `Illuminate\Support\Traits\Macroable`'s (which throws), and the facade still uses `Facade::__callStatic`. Real root methods keep their types through `FacadeMethodHandler`; unknown calls are `mixed`.

**Why reflection, not storage:** a class-level stub can declare `__call` on a root that uses Macroable at runtime, so Psalm's `declaring_method_ids['__call']` names the stub's class while PHP runs Macroable's. The root's `__call` is compared to `Macroable::__call` by reflected file and start line (`getDeclaringClass()` names the using class for trait methods). Reflection failure keeps the seal. Psalm 7.2 honors trait `insteadof` in the declaring-method map (vimeo/psalm#12113), so that is no longer a reason.

**Stays reported:** facades with `@method` tags, roots that do not resolve (unbound accessor, or a root that throws while being built, such as `JWTAuth` without a secret), roots without Psalm storage, and facades that override `__callStatic` (including `use Macroable`). Only Laravel's `Macroable` is recognised.

**Rejected:** restoring the `extends` alias stubs (#2128) or a catch-all `@method`, since both change real method types and params.

**Known limit:** a facade subclass inherits its parent's seal during population, before this hook runs, and keeps it.

### AliasLoader aliases are `class_alias()` stub lines (#2128)

**Decision:** `AliasStubProvider` writes `class_alias(\Target\Fqcn::class, 'Alias');` for every AliasLoader alias, namespaced aliases included. A self-alias (`Introspect => Introspect`) and any alias that is part of a cycle in the AliasLoader map are skipped, because Psalm's `getUnAliasedName()` recurses without a cycle guard. The target is never autoloaded or reflected; its kind (class, interface, trait, enum) is Psalm's business.

**Why:**
- The old `class Alias extends \Target {}` subclass was not the runtime class. An enum cannot be a parent, so `Alias::Case` stayed `UndefinedConstant` (#2128). A parameter typed `\Eloquent` rejected a plain `Model`. A `#[\ShortAttr]` alias reported `InvalidAttribute`. The root `\Response` alias missed the attachment exemption of the `Response::make()` taint handling. As `class_alias()`, Psalm canonicalizes the alias name in calls and types, so all four resolve to the target.
- Psalm resolves the alias before reading class storage everywhere since 7.0.0-rc23 (vimeo/psalm#12517): enum cases and interface constants (`ClassConstAnalyzer`), attributes, docblock `@param \Alias::CONST` and callable `['Alias', 'method']` used to throw an uncaught `InvalidArgumentException` that killed the run. Until the plugin required Psalm 7.22, `ClassAliasStorageHandler` bridged them by registering the target's storage under each alias name, through Psalm's internal `ClassLikeStorageProvider::addMore()`.
- Larastan and PHPStan ship no alias stubs and rely on the runtime `class_alias()` (larastan/larastan#2435).

**Kept on purpose:** alias names in `FacadeMapProvider` and `AppFacadeRegistrationHandler::isIlluminateAliasStub()`. laravel-ide-helper declares `class Date extends \Illuminate\Support\Facades\Date {}` and similar; once such a declaration is scanned, Psalm keeps the alias as a real class and providers keyed by the alias name are live again. For the same reason `ModelRegistrationHandler`'s `get_parent_class() === false` guard stays (ide-helper declares `class Eloquent extends Model`).

**Known limits:**
- `Alias::class` is typed as the target FQCN for class targets because Psalm canonicalizes; PHP evaluates it to the alias name.
- A class used only through its alias still reports `UnusedClass` (unchanged from the `extends` stub).
- Psalm records the alias spelling, so a different-case spelling may report `InvalidClass` like any class.

### `Schema` facade: `@mixin Schema\Builder` types the introspection methods, with no handler whitelist (#1680)

**Decision:** `stubs/common/Support/Facades/Schema.phpstub` carries `@mixin \Illuminate\Database\Schema\Builder`. `Schema::getTables()`, `getViews()`, `getColumns()`, `getIndexes()`, `getForeignKeys()`, `getTableListing()`, `getColumnListing()` (and `getSchemas()`, `getIndexListing()`) resolve to Builder's types (the installed Laravel's docblock, or the Builder stub's correction described below) instead of the facade tag's bare `array`: `list<array{...}>` rows for `getTables()`, `getViews()`, `getColumns()`, `getForeignKeys()`, `getSchemas()`; `array<int, array{...}>` for `getIndexes()`; `list<string>` for `getTableListing()`, `getColumnListing()`, `getIndexListing()`.

**Why:** Hand-copied shapes are wrong on one Laravel line (the `getColumns`/`getTypes` shapes changed between 12.x and 13.x; `getForeignKeys` is `array` before 13.7). Psalm ranks a class's own `@method` above its `@mixin`, as PHPStan does (vimeo/psalm#13694), so `FacadeStubPrecedenceHandler` drops each generated pseudo-static entry whose name is a public real method of the stub's `@mixin` target. That rule needs no per-method whitelist and also covers `Http`.

**Scope of the behavior change:** the mixin applies to EVERY Builder method not declared as a real method on the facade stub, not only the `array` returns. Builder's parameter types and generic callback inference (`create()`/`table()` closures, `whenTableHasColumn()`, `withoutForeignKeyConstraints()` returning `TReturn` on Laravel 12.50+) now replace the facade tags', and Builder's stub taint sinks (`drop`, `create`, ...) now fire on facade calls.

**Builder-stub corrections (not facade carve-outs):** where Laravel's `Schema\Builder` docblock contradicts what the driver processors (`Query\Processors\*`) emit on a supported line, `stubs/common/Database/Schema/Builder.phpstub` declares the runtime-true shape. The facade picks it up through the mixin, and `Schema::connection()->...` instance calls share it (the Builder stub is the single source). Audit scope: processors are identical on 12.27-13.37 apart from Postgres `virtual` generation (12.70+). The per-method corrections (`getTypes()`, `getColumns()`, `getIndexes()`, `getForeignKeys()`, `getViews()`) are documented in the stub's docblocks.

**Facade-side restatements (real static methods on the facade stub, restating the facade's own `@method` tag so a facade call is exactly what it was before the mixin).** Only the facade: the Builder instance keeps Laravel's docblocks, so `$schema->...` and `Schema::connection()->...` are unchanged.
- `hasColumns()`, `dropColumns()` (common stub): Builder documents `array<string>` for the column list, the tags accept any array, and the runtime accepts `Stringable` (`strtolower()` coercion) and `Expression` (grammar `wrap()`).
- `getColumn()` (`stubs/13.34.0/`, the method does not exist earlier): returns a full row or `[]` but documents only the full shape (`=== []` is a `DocblockTypeContradiction`); restated as the tag's bare `array`.
- Found by scripting `UnionTypeComparator::isContainedBy()` over every facade `@method` param against the Builder param the mixin resolves (probed on 12.20 and 13.37; arity/optionality/by-ref/variadic were identical). Not restated on purpose: `defaultStringLength(non-negative-int)` (the method does not validate, but a negative length fails later in the DDL for a string column).

**Known limitation:** each correction can go once laravel/framework fixes its docblock. The facade's `getColumn()` stays a bare `array` because Psalm merges `array{...}|array{}` into one shape with every key optional (`array{name?: string, ...}`), which turns a `!== []`-guarded `$column['name']` into a `PossiblyUndefinedArrayOffset` false positive; `array` reports the same offset check only as the generic `PossiblyUndefinedStringArrayOffset` every plain array gets under strict config (use `isset`), and accepts the `=== []` comparison.

### `Http` facade: `@mixin PendingRequest`, not restated verbs (#1669)

**Decision:** `stubs/common/Support/Facades/Http.phpstub` carries `@mixin \Illuminate\Http\Client\PendingRequest`, the `Schema` pattern above, instead of restating each verb as a real static. `Http::get()` and every other method `Client\Factory::__call` forwards is analysed as the PendingRequest instance call: the PendingRequest stub's `Response` returns, its widened params and its `ssrf` sinks, `Http::async()` narrowing to `AsyncPendingRequest`. `FacadeTaintForwardingHandler` has no `Http` row: the mixin shadows every pseudo-method it decorated.

**Why:**
- The facade root forwards to a fresh sync PendingRequest, so "the PendingRequest call" is exactly the runtime.
- Real statics would copy each signature and sink a third time (PendingRequest, AsyncPendingRequest, facade), and a missed copy silently keeps Laravel's `Response|PromiseInterface` tag. With the mixin a verb added to the PendingRequest stub (`query()`, `stubs/13.19.0/`) reaches the facade with no edit.
- Real statics make `Http::async($flag)` unsound without extra generics; the mixin keeps the stub's `AsyncPendingRequest|PendingRequest` conditional. From Laravel 12.43 (generic PendingRequest) `Http::async($flag)->get()` is `LazyPromise|Response`; below that it stays `Response` on the facade and instance forms alike.
- The stub's class docblock replaces the seal Laravel's `@method` tags set on the vendor facade, so it restates `@psalm-seal-methods`: an unknown `Http::definitelyNotAMethod()` stays `UndefinedMagicMethod`.
- Measured on the app benchmark (default fixture and vito): both architectures give the same issue delta, +16 / -38. Every `PossiblyUndefinedMethod` on `PromiseInterface` from the facade form is gone; vito's +14 `TaintedInclude` are `Response::json()` flows the old union hid.

**`allowStrayRequests()` restated:** Factory's own methods win at runtime over `__call`, so a Factory method must not resolve to its PendingRequest namesake. It is the only shared name whose signature differs (optional `$only`, returns the Factory), so the facade stub restates it. The Macroable statics are identical on both classes; `preventStrayRequests()` and `fake()` are real methods on the vendor facade and outrank the mixin.

**Accepted trade-offs:**
- The facade adopts Laravel's PendingRequest params: `pool()` `$concurrency` `non-negative-int|null`, `truncateExceptionsAt()` `int<1, max>`, typed `retry()`/`afterResponse()`/`pool()` callbacks. A bare `int`, `callable` or `Closure` variable, or the documented `retry(3, 100, fn (Exception $e, PendingRequest $r) => ...)` (Laravel passes a `Throwable`), now reports `ArgumentTypeCoercion`/`MixedArgumentTypeCoercion` on the facade, as the chained and instance forms already did.
- Fluent results print `PendingRequest&static` instead of `PendingRequest`. `pool()` returns the element type of the installed Laravel's `PendingRequest::pool()` docblock; `when()`/`unless()` lose the `|mixed`.

**Rejected:** a generic `@mixin PendingRequest<bool>` (or `<false>`): Psalm then resolves `$this` returns to `Http&static`, so `Http::withToken('t')` stops being a PendingRequest. Native `TAsync` templates instead of `AsyncPendingRequest`: a bare `PendingRequest` reads the template bound, `PendingRequest<bool>` (probed on Psalm 7.2.0), so every verb on an injected client would be the sync|async union.

### `Arr::toCssClasses()` accepts `null`; `toCssStyles()` is not widened

**Decision:** `stubs/12.50.0/Support/Arr.phpstub` widens `toCssClasses()` to `array<array-key, bool|int|string|null>|string` with a plain `@return string` (#1775). `toCssStyles()` is left as Laravel declares it.

**Why:**
- `toCssClasses()` tolerates `null` at runtime: `['a', null]` gives `'a '`, `['a', 'b' => null]` gives `'a'`. Laravel's docblock rejects it since 12.50.0 (earlier releases declare a plain `array|string`, which is why the stub is a version dir, not `common`), so `@class(['a', $maybe])` reported `InvalidArgument`.
- `toCssStyles()` does not tolerate it: a numeric-key `null` reaches `Str::finish(null, ';')` (PHP deprecation, stray `;`).
- Psalm merges `array<string, ...>|array<int, ...>` into one array type, so `null` cannot be allowed for string keys only.

**Boundaries:**
- The plugin does not model Laravel's conditional `@return` (`''` vs `non-empty-string`): the wrong types are an upstream docblock bug, and `[null]` renders `''`, so the upstream `non-empty-string` is unsound for nullable items. Fix it in laravel/framework, not here.
- A top-level `null` `$array` stays rejected.

### `throw_if()`/`throw_unless()` take a `\Closure(mixed...)` exception; `retry()` takes a `CarbonInterval` (#2485)

**Decision:** `stubs/12.34.0/Support/helpers.phpstub` widens `$exception` of `throw_if()` / `throw_unless()` with `\Closure(mixed...): (TException|class-string<TException>|string)`; `stubs/12.55.0/Support/helpers.phpstub` widens `retry()`'s `$sleepMilliseconds` to `int|CarbonInterval|\Closure(int, \Throwable): (int|CarbonInterval)`. Each version dir repeats the whole common declaration, because a re-declared free function replaces the earlier one (hard rule 4). `common` stays correct for the older lines, where a closure or interval would fatal.

**Rejected:**
- Laravel's own `@template TParams` form (`\Closure(TParams): ...` plus `TParams ...$parameters`): it covers exactly one forwarded parameter, so `fn (string $m, int $c)` with `'msg', 1` reports `InvalidScalarArgument`. `mixed...` accepts any arity and keeps the return check, at the cost of an untyped closure parameter inferring `mixed`.
- A bare `\Closure` in the union: it would accept every closure and drop the return check (`fn (): int` must stay rejected).

**Accepted gap:** a variable typed as bare `\Closure` reports `MixedArgumentTypeCoercion` (an error only at errorLevel 1, info above), as `retry()`'s closure parameter already did.

**Purity:** the closure is `\Closure[_]`, so a `@psalm-mutation-free` caller inherits the closure's effects: Laravel runs it before throwing, and a write to a captured object stays observable after a catch. Two over-approximations are accepted: a first-class reference (`$throw = throw_if(...)`) gets the template's upper bound, so calling it from a mutation-free caller reports `ImpureFunctionCall` even with the default exception, and purity is charged per call, not per branch, so `throw_if(false, $mutatingClosure)` or `throw_unless(true, $mutatingClosure)` reports although the closure never runs.

**Accepted gap:** closure parameters are not checked against the forwarded `...$parameters` (arity, types, named arguments): `throw_if($f, fn (string $m) => ...)` with no parameters passes Psalm but is an `ArgumentCountError` at runtime. Laravel's `TParams` form catches only the one-parameter type case; a full check needs call-site information.

### Closure-parameter typing in `Eloquent\Builder` where-family stubs

**Decision:** The `\Closure(self<TModel>): mixed` arm on `Builder::where`, `firstWhere`, `whereNot`, `orWhereNot` is intentionally non-`static`. Users subclassing `Builder` and writing `$this->where(static fn (self $q) => ...)` should type the closure parameter as base `\Illuminate\Database\Eloquent\Builder`, not `self`.

**Why:** Psalm 7 does not specialize `static` inside closure-parameter positions against the receiver's generic binding. Every alternative shape regresses some real call pattern.

| Stub form | `Customer::query()->where(fn ($q) => ...)` | `$this->where(fn (self $q) => ...)` in subclass | `$sub->where(fn (Builder $q) => ...)` from outside |
|---|---|---|---|
| `self<TModel>` (current) | works | rejected (#815) | works |
| `static<TModel>` | $q collapses to `mixed` (#776) | works | works |
| `self<TModel> \| static<TModel>` | `UndefinedClass` from union arms | partial | partial |
| `self<TModel> & static` | works | works | rejected on subclass receivers |

`self<TModel>` is the only stub shape that satisfies the canonical Laravel-docs idiom on subclass instances. The base-`Builder` typing in user code is also semantically honest. `Builder::where` calls `$this->model->newQueryWithoutRelationships()`, which returns base `Builder` unless the model overrides `newEloquentBuilder()`.

**See:** [#815](https://github.com/psalm/psalm-plugin-laravel/issues/815), [#776](https://github.com/psalm/psalm-plugin-laravel/issues/776), [PR #784](https://github.com/psalm/psalm-plugin-laravel/pull/784), `tests/Type/tests/Builder/WhereClosureSubclassCoercionTest.phpt`.

### Conditionable `when()`/`unless()` callback params via a params provider

**Decision:** `ConditionableCallbackParamsHandler` replaces the stub's `callback`/`default` params per call site with `callable(<receiver>, <truthy|falsy $value>): mixed|null` (swapped for `unless`). The stub keeps plain `callable|null`.

**Why, mechanism by mechanism:**
- **Params provider, not Laravel's `@template` docblock.** The template form brings back the `mixed` chain return (#704) and types `$value` as nullable inside the callback.
- **Per-host `registerClosure` in `AfterCodebasePopulated`.** Params providers dispatch on the called class (`Methods::getMethodParams()`) with no declaring-class fallback, so registering on the trait never fires (return-type providers do fall back). Hosts are non-trait classes whose `when`/`unless` resolve to `Conditionable`; classes declaring their own `when()` (Container, Enumerable, ...) are excluded automatically.
- **`BeforeExpressionAnalysis` stash.** The provider event carries no call node, and the class name alone loses generics (false `MixedArgumentTypeCoercion`). The hook stashes the `when`/`unless` `MethodCall` in a `WeakMap` keyed by its first `Arg`; the provider reads the receiver's node type from it.
- **Pre-analysis of `$value`, on a cloned `Context`.** Params are fetched before args are analyzed (`CallAnalyzer::checkMethodArgs()` calls `Methods::getMethodParams()` before `ArgumentsAnalyzer::analyze()`), so the handler analyzes the arg itself. Psalm's own callmap path in `Methods::getMethodParams()` uses the live context, and that applies side effects twice (`++$i` leaves `$i === 2`, `$a[] = $x` yields `list{T, T}`), so the handler analyzes a clone. Closure values contribute their return type, with `void` read as `null` (what Laravel passes).
- **Truthy/falsy via `AssertionReconciler`** with `Truthy`/`Falsy` assertions, so narrowing matches Psalm's own `if ($x)` semantics (`?int` → `int` minus `0`, etc.).
- **Closure/arrow-fn literals only.** Only a slot whose argument is a `Closure`/`ArrowFunction` literal gets the typed callable. A passed-through callable that declares fewer params is rejected against a 2-param `callable` (param-count check in `UnionTypeComparator::isContainedBy()`, false `PossiblyInvalidArgument`/`MixedArgumentTypeCoercion`). A first-class callable has no declared-type escape for a subclass receiver. A literal whose first param is variadic (`function (...$args)`) is skipped too: Psalm fills a variadic param from the container's param 0 only, so every element would be typed as the receiver.
- **Declared-type preference.** If a closure literal declares a param type that contains the computed type, the declared type wins. Otherwise defensive code (`?int $x` then `if ($x === null)`) gets new `TypeDoesNotContainNull`/`RedundantCondition` noise. That containment rule applies to the value slot. Declared receiver types are trusted as written: runtime `$this` may be any subclass or implementer of the host (a custom builder Psalm cannot see via `#[UseEloquentBuilder]` or a docblock-only `newEloquentBuilder`, or an intersection with an interface), so a declared receiver param (native or docblock) keeps its declared type and only an untyped one gets the computed receiver. Each subclass/nullable/union/intersection/interface special case left another false positive, so the rule is unconditional. Accepted loss: a receiver declared as an unrelated class (`Query\Builder` on an Eloquent Builder) is no longer reported; Psalm never reported it against the stub either. Declared types are memoized in a `WeakMap` keyed by the literal node on first sight: `ArgumentsAnalyzer::handleClosureArg()` overwrites the storage param type with the inferred one, and a loop's second pass re-analyzes the same node. `RelationCallbackParamsHandler` has the same blind spot for a related model's builder and declines instead of typing the callback as base `Builder`: a `newEloquentBuilder()` override (it also wins over `#[UseEloquentBuilder]`) for which the detector registered no custom builder, on the related model, every morph type, and the owner model of a static, Relation or morph call. It asks the detector through `ModelMethodHandler::getBuilderClassForModel()`; mirroring its rule from Psalm storage was rejected because Psalm storage cannot see the detector's interface and nullable outcomes. It also declines when a method the `whereHas()` family delegates to (`has()`, `whereHas()`, `hasMorph()`, ...) is overridden on the dispatched builder; past `hasMorph()` only the owner model's builder is checked, because Laravel runs the inner `whereHas()` there (#2080). An override whose effective declared type (docblock over native) is exactly `Builder` (a `class_alias()` of it included, nullable or generic, no intersection) still counts as the base builder. Accepted limit: a model with both `#[UseEloquentBuilder]`/`$builder` and a docblock-only override is typed with the attribute's builder, because the detector falls through to it (at runtime the override wins, #2105).
- **Final hosts drop `&static`.** `$this` inside a trait is `Host&static`, and against a final host Psalm compares it with the plain host type (false `ArgumentTypeCoercion`).

**Declines (returns null = stock stub behavior):** union receivers (per-atomic closure re-analysis, last wins → FPs); receiver class ≠ dispatched class (relation `@mixin` forwarding to `Builder`); any `mixed` in `$value`; a `value` arg that is not the first arg (reordered named args: the pre-analysis would miss earlier args' side effects); a `$value` atomic that may be a Closure with an unknown return type (`callable`, `object`, template params, bare `Closure`); unpacked args; fewer than 2 args; no closure-literal slot. A slot keeps the stub callable when its literal declares a late-bound `self`/`static`/`parent` type at any depth (`list<self>`, `Collection<int, static>`) (closure storage keeps it unexpanded and Psalm never matches it against the host, false `InvalidArgument`) or its closure storage cannot be read, when an untyped literal param has a default (Psalm would infer it from the computed type alone and flag `if ($v === null)`), and when a branch reconciles to `never` (dead branch, avoids `NoValue`).

**Out of scope:** 0/1-arg `HigherOrderWhenProxy`, static `Model::when(...)`, `__call`-forwarded calls, narrowing `use`d variables, `Enumerable`-typed receivers.

**See:** [#1624](https://github.com/psalm/psalm-plugin-laravel/issues/1624), `ArgumentsAnalyzer::handleClosureArg()` (untyped closure params inferred from the provided callable).

### Provenance may narrow, conformance never widens

**Decision:** A stable producer (a framework method that hard-constructs one concrete with no supported extension point) narrows its declared contract return to that concrete. `ProducerReturnTypeHandler` holds the reviewed mapping (`PasswordBrokerManager::broker()`, `View\Factory::make()/file()/first()`, plus facades and root aliases). `view()`/`trans()` narrow via their existing handlers: zero-arg forms narrow to the resolved binding when it is the framework class or a subclass (`Illuminate\View\Factory` / `Illuminate\Translation\Translator`), else fall back to the contract; the argument-supplied `view('name')` form additionally requires the exact stock `Illuminate\View\Factory`. `Query\Builder` pagination is stub-narrowed (`stdClass` rows).

**Why:** Laravel declares contracts where runtime always yields one concrete, so concrete-only calls like `Password::broker()->createToken()` report false `UndefinedInterfaceMethod`.

**Boundaries:**
- Key on the producing expression, never the contract: contract FQCNs are never registered, interface storage never modified. Bare contract-typed values (params, properties, mocks, custom impls) keep the contract-only surface.
- Drift guard: each rule requires the declared return to still name the expected contract, else it disables itself.
- New mappings need source verification across supported Laravel versions plus positive and negative tests.
- Disclosed gap: producer internals like `Factory::viewInstance()` are protected, so a producer subclass inheriting the mapped method but overriding the construction still narrows to the stock concrete. Accepted (matches the Cache manager precedent). A substitute implementation yields a false negative (a stock-only method resolves though the substitute lacks it), plus a false positive (a substitute-only method flagged undefined) when the stock concrete is not Macroable. The View concrete's `__call` masks the false positive; a non-Macroable producer such as PasswordBroker would exhibit it. Standard apps return the stock concrete, and a call site that hits the gap can suppress locally.
- Excluded: driver-variant surfaces (Auth guards, Hash, Queue, Broadcast, Redis, Filesystem) where the concrete depends on runtime config.

### `Fluent` dynamic setters come from a stub; `RedirectResponse::with{Key}()` from a provider pair

**Decision (`Fluent`):** `stubs/common/Support/Fluent.phpstub` re-declares `Fluent` with `__call` only, so Psalm analyses `$fluent->anything(5)` as a call of `__call()` and its `@return $this`. No plugin code runs on the call.

**Mechanism (`Fluent`):**
- A stub re-declaration is not user-defined, so `sealAllMethods` does not seal it (`ClassLikeStorage::hasSealedMethods()`). Psalm then expands `$this` itself: generics (`Fluent<string, int>`), `&static`, intersections, templates and first-class callables keep their shape, and an inferred `Fluent<'a', 1>` widens to `Fluent<'a'|'b', 'x'|1>` after `->b('x')`, as after `set('b', 'x')`.
- The same rule unseals magic properties: `$fluent->name` and `$request->fluent()->name` are read through Laravel's `__get()` as `TValue|null` instead of reporting `UndefinedMagicPropertyFetch`. Runtime `__get()` / `__set()` accept any key.
- The stub carries no seal tag. `Populator::inheritMethodsFromParent()` copies a non-null parent seal onto every child, over the child's own, so an explicit unseal on the base would unseal `ColumnDefinition`, `IndexDefinition` and every `@method`-tagged user subclass.
- `$parameters` is `array{0?: ?TValue, ...<array-key, mixed>}`: the first argument is the value, none stores `true`, further arguments are ignored. Laravel documents `array{0: ?TValue}` on 12.x (and 13.x before 13.17, below the supported floor), which rejects `->flag()`; 13.17+ has `array{0?: ?TValue}`, which still rejects an extra argument.
- Macros and `@method` tags win: Psalm resolves pseudo-methods before `__call`. A class with an explicit or inherited seal, or a `__call` of its own, is reported as before.

**Untagged descendants (`Fluent`):** a user class, or a vendor package's, is user-defined, so `sealAllMethods` seals it although Laravel accepts every name. `FluentDescendantUnsealHandler` sets `sealed_methods = false` after population on every `Fluent` descendant with no seal of its own (`sealed_methods === null`: no `@method` tag, no `@psalm-seal-methods`, no sealed parent) whose `__call` is still `Fluent`'s, never on `Fluent` itself. Only the method seal is lifted: such a class keeps the config's property seal, so `$plain->name` still reports `UndefinedMagicPropertyFetch` (unlike on `Fluent`). A subclass author who wants the strict behavior writes `@psalm-seal-methods` or `@method` tags. Language server: the hook does not run again after a file reload, so a rescanned untagged subclass is reported until restart, and a rescanned tagged child of an unsealed untagged parent inherits `false` until restart. Pinned by `FluentDescendantDynamicCallTest`, `FluentDescendantDynamicCallKnownLimitation`.

**Known gaps (`Fluent`):**
- Psalm keeps one seal flag for `__call` and `__callStatic`, so a static `Fluent::undeclared()` is `mixed` and no longer reported, nor is `Plain::undeclaredStatic()` on an untagged descendant unsealed by `FluentDescendantUnsealHandler`.
- A wrong value names `Fluent::__call` in the `InvalidArgument` message, with an `offset 0 expects ...` line under it.
- A macro registered after boot is typed as the receiver instead of its own return.
- A zero-argument setter stores `true` and a named argument (`->flag(value: 'x')`) lands in the `mixed` tail of the shape, so both bypass the `TValue` check: `Fluent<string, int>` stays as typed.
- A user override of a `Fluent` method gets no `MethodSignatureMismatch` / `MoreSpecificImplementedParamType`: Psalm skips those checks against a stubbed parent (`MethodComparator`), as for every stubbed Laravel class.
- `new $prototype` with a `Fluent`-typed `$prototype` no longer reports `UnsafeInstantiation`: Psalm skips that check for a class that is not user-defined (`NewAnalyzer`), so a subclass with a required constructor argument can still fail at runtime.

**Rejected for `Fluent` (probed on Psalm 7.45):**
1. A return-type + params provider pair answering the receiver (the `RedirectResponse` shape). It freezes an inferred `Fluent<'a', 1>` after `->b('x')`, so the next `->get('b')` reports a false `InvalidArgument: ... expects 'a', but 'b' provided`; its `mixed` param loses the `TValue` check; a first-class callable gets no provider and stays reported; and it runs on every method call of `Fluent` and its descendants.
2. `@psalm-no-seal-methods` on the stub, or a post-populate `sealed_methods = false` on `Fluent`. The Populator copies the value onto every child (a tagged child then accepts `->undeclared()`), and in the language server every rescanned child inherits it again.
3. Unsealing without the stub, leaving Laravel's `__call` docblock in charge: on 12.x (and 13.x before 13.17) `$f->flag()` reports `InvalidArgument ... expects array{0: int|null}, but array<never, never> provided`, and on 13.17+ `$f->x(1, 2)` reports the extra key.

**Pinned by:** `FluentDynamicCallTest`, `FluentDynamicCallSealedTest`, `FluentDynamicCallKnownLimitation`.

**Decision (`RedirectResponse`):** `RedirectWithMethodProvider` answers `$redirect->withSuccess(true)`, which Laravel's `RedirectResponse::__call()` serves as `with('success', true)`, with the receiver itself, so `&static`, intersections and templates ride along.

**Mechanism (`RedirectResponse`):** the return-type + params pair of `FactoryRelationMethodProvider` (#2215), registered in `AfterCodebasePopulated` on `RedirectResponse` and every descendant, with the slot check and the receiver match shared through `Internal\MagicCallSlot` (intersections and mixins are handled in the provider alone, so the factory decisions stay as they were). Laravel's `__call` says `@return mixed`, and Laravel's prefix test is on the spelled name, which no docblock can express.

**Gate (otherwise resolved as before):** an instance call whose spelled name is longer than `with` and starts with lowercase `with`; the class has no real method of that name (on an abstract class also none it inherits unimplemented from an interface); no `@method` of that name is found where Psalm looks for one (the class's `pseudo_methods`, which hold own, trait and ancestor tags and boot macros, then each implemented interface), since Psalm resolves pseudo-methods only after the providers; `__call` is Laravel's own; no `@mixin` is declared by the class, an ancestor, or a trait either of them uses, since Psalm resolves mixin members before asking the provider (blanket, `RedirectResponse` has none). An intersection receiver is answered whole, `Marker&RedirectResponse` included, only when every other part is an object shape without that method, or a class-like that does not own the name (no real method, unimplemented interface method of an abstract class, `@method` or interface `@method` of it) and reaches no `@mixin`; otherwise that member is left to Psalm. A `@method` tag elsewhere on the class does not stop the provider: Psalm asks it before the seal check, as for factories.

**Arguments:** one required `mixed $value`: Laravel reads `$parameters[0]` unconditionally and ignores the rest, so `withFoo()` reports `TooFewArguments` and `withFoo(1, 2)` `TooManyArguments`, both naming the called method. Any unpacked argument makes it `mixed ...$parameters`.

**Other names (`RedirectResponse`):** the stub re-declaration had left the class unsealed, so `$r->foo()` and `$r->WithFoo(1)`, which throw `BadMethodCallException`, were silently `mixed`. `RedeclaredClassSealHandler` lists `RedirectResponse`, which copies `sealAllMethods` onto it, so they report `UndefinedMagicMethod` again, as on any user subclass. Boot macros stay callable (pseudo-methods come before the seal check), and `with*` names stay typed (the provider comes before it too). The costs, all reported as an `UndefinedMagicMethod` though Laravel serves them:
- a first-class callable `$r->withFoo(...)`, which gets no provider;
- a macro registered after boot under a name not starting with `with` (invisible to `MacroHandler`);
- `parent::withFoo(1)` inside a subclass instance method, a static call the provider does not serve;
- in the language server, after a file reload the Populator copies `RedirectResponse`'s now non-null seal over a subclass's own `@psalm-no-seal-methods` until restart.

**Known gaps (`RedirectResponse`):**
- A named argument (`withFoo(value: 1)`) or an empty unpack (`withSuccess(...[])`) is accepted; `$parameters[0]` is then undefined at runtime.
- Psalm asks no return-type provider for a first-class callable, so `$r->withFoo(...)` returns `mixed`.
- A macro registered after boot under a `with*` name is typed as the receiver, and its own signature is lost (`TooFewArguments` for a parameterless one).
- A descendant that declares the same `with*` name or its own `__call` is not seen through a parent-typed receiver.
- A class with a `@mixin` in reach (own, an ancestor's, or a used trait's) declines every `with*` name, so one the mixin does not declare is reported. The same holds for an intersection whose other part reaches a `@mixin`: with `RedirectResponse&Marker`, where `Marker` has `@mixin Helper` declaring only `unrelated()`, `withSuccess(true)` is reported.
- A `protected` / `private` `with*` method declared on a subclass stays reported when called from outside, although PHP then runs `__call`.
- A subclass that overrides `with()` (for example to return `never`) is still typed as the receiver.
- A template receiver with a union bound (`T of SubA|SubB`) declines.
- In the language server, a `RedirectResponse` subclass first scanned after startup gets no provider until restart.

**Rejected for `RedirectResponse`:**
1. A stubbed `RedirectResponse::__call()` with `@return $this`: Psalm passes `__call` the lowercased name, so `WithFoo(1)`, `foo()` and `withNothing()` would all become `RedirectResponse`, and no conditional return can test the spelling.
2. A `MethodExistenceProvider`: it gets the lowercased name and no call node, so it cannot apply the case-sensitive test, and it makes `methodExists()` true for every caller (#2215).
3. Pseudo-methods injected at population (`MacroHandler` style): the names are open-ended, and `pseudo_methods` keys are lowercase, so `WithFoo` would resolve to a harvested `withfoo`.

**Pinned by:** `RedirectResponseDynamicWithTest`, `RedirectResponseDynamicWithDeclineTest`, `RedirectResponseDynamicWithKnownLimitation`.

### `JsonResource::collection()` is typed by a return type provider, not a stub

**Decision:** `JsonResourceCollectionHandler` answers `collection()` with `AnonymousResourceCollection<R>` only for a static call that names its class with a literal method name. `UserResource::collection()` gives the named class (an explicit name ends late static binding there). `static::`, `self::` and `parent::` give the caller's class, `C&static` in a non-final class, since they forward the late static class. The stub `AnonymousResourceCollection` carries only the `@template-covariant TResource of JsonResource = JsonResource` (a phantom: nothing in the stub binds it).

**Declines (Laravel's declared `AnonymousResourceCollection` stands):**
- Every other form: an instance (`$resource->collection()`, `$resource::collection()`), any expression operand (a class-string variable, `static::class` held in a variable, a template, an intersection, a union, a ternary), a dynamic method name (Psalm hands a literal one over as a virtual identifier), a first-class callable (`UserResource::collection(...)`, which asks no provider anyway).
- A dispatch that is not Laravel's: the `collection()` Psalm resolves is not `JsonResource::collection`, or the late static class's `newCollection()` is not Laravel's own (`JsonResource` or `JsonApiResource`, both `new …AnonymousResourceCollection($resource, static::class)`). An override of either keeps its own type, so a hand-built collection or a narrower `@return` stays clean.
- A named class that is not the class Psalm dispatches on (a named trait the class uses runs on `self`). The name is resolved from the AST and compared after unaliasing, never taken from the event's fallback declaring class.
- `static::`, `self::` and `parent::` once `$this` is narrowed to a subclass (`$this instanceof Child`, which Psalm also dispatches `static::` on), or when Psalm asks about a class other than `self`.

**Why a handler:** a stub re-declaration of `JsonResource` makes the class non-user-defined, and Psalm then skips the inheritance checks of its subclasses against it: `MethodSignatureMismatch` (`toJson(int $options = 0): string`), `ImplementedReturnTypeMismatch` (`@return string` on `toArray()`), `PropertyNotSetInConstructor`.

**Why named calls only:** a name in the source has one meaning. Each expression form (class-string atomics, templates, intersections, narrowed `$this`, first-class callables) needs its own normalization, and each one probed had a case where the answer named a class the runtime does not use.

**Mechanism:** the provider is registered on `JsonResource` and its direct subclasses after population. Psalm asks the declaring class (`JsonResource`) for an inherited `collection()`, passing the called class, except for `parent::collection()` from a direct subclass: the called method is `JsonResource`'s own there, so Psalm asks only the caller's class.

**Rejected (probed):**
- A `JsonResource` stub with `@return AnonymousResourceCollection<static>`: loses the subclass checks above.
- A registration on `JsonResource` alone: misses `parent::collection()` from a direct subclass.
- Typing instance, class-string and first-class-callable receivers: unsound for templates bound by several classes or by a generic subclass, for `class-string<T>` narrowed by `is_a()`, and for receivers mixing `$this` with a class string.
- `@var class-string<TResource> $collects`: a covariant template on a writable property is a write hole.
- A constructor stub: bare `extends AnonymousResourceCollection` subclasses report `MissingConstructor`, and a plain-string `$collects` binds the default.
- An invariant template: rejects `static::collection()` returns in a subclass.

**Known gaps:**
- Late static binding is not proven for subclasses: `static::collection()` in a non-final `Base` checks `Base`'s `newCollection()` and answers `Base&static`, so a subclass with its own `newCollection()` that inherits the calling method gets `AnonymousResourceCollection<Sub>`, while its collection holds what its `newCollection()` builds.
- `TResource` is the `$collects` class, not a guarantee for every item: Laravel maps the items into `$collects` only when the first item is not already an instance of it, and otherwise keeps them all as they are.
- `AnonymousResourceCollection` is still re-declared, so its subclasses lose the stubbed-parent checks (an unset `public string $label;` is not reported).
- `new AnonymousResourceCollection($r, UserResource::class)` infers the template default, `JsonResource`.

Pinned by `JsonResourceCollectionTest.phpt`, `JsonResourceCollectionDispatchTest.phpt`, `JsonResourceCollectionSoundnessTest.phpt`, `JsonResourceCollectionJsonApiTest.phpt` and `JsonResourceCollectionKnownLimitation.phpt`.

## Taint and Issue Emission

### Taint annotations: high confidence only

**Decision:** Only add taint annotations (`@psalm-taint-source`, `@psalm-taint-sink`, `@psalm-taint-escape`) when 98%+ confident they are correct. A missing annotation (false negative) is better than a wrong one (false positive that silently removes taint, or a noisy false positive that trains users to ignore results).

**Why:** A wrong `@psalm-taint-escape` can silently drop all taint kinds, making users believe their code is safe when it isn't. A wrong `@psalm-taint-source` generates noise that erodes trust. Taint annotations are security-critical and harder to validate than type annotations.

**See:** `docs/contributing/taint-analysis.md` for the full authoring guide.

### No taint-source on internal persistence reads

**Decision:** Do not mark reads from internal storage (cache, session, queue, filesystem reads of app-generated content) as `@psalm-taint-source input`.
Only mark reads from genuinely external/untrusted sources (HTTP request input, external HTTP responses, route parameters).

**Why:** Psalm tracks taint within a single analysis pass. It cannot follow data across requests (write in request A, read in request B). Marking `Cache::get()` or `Session::get()` as taint sources is a workaround for this limitation, but in practice 95%+ of cache/session reads contain trusted data (config, computed values, framework state).
The false positive rate is high enough to cause alert fatigue, which leads developers to either suppress taint issues globally or disable taint analysis, losing coverage on the real vulnerabilities.

**What to do instead:** Use `@psalm-flow` annotations on methods like `Cache::remember()` that pass data through callbacks, and a [keyed store](https://psalm.dev/docs/security_analysis/taint_flow/#keyed-stores) for storage read back by key.
`Session\Store` writes (`put()`, `push()`, `flash()`, `now()`, `session([...])`) store into `\Illuminate\Contracts\Session\Session::$attributes[$key]`, and its reads (`get()`, `pull()`, `remove()`, `remember()`, `only()`, `all()`, `except()`, `session($key)`) return what is stored under the key, wherever the code storing it is: input stored under a key is reported where that key is read and used, and the values the application stores itself are not.
`getOldInput()` and `previousUrl()` stay sources: Laravel stores the request's input and URL there itself.

**Applies to:** Cache\Repository, Session\Store, Queue job payloads, and similar internal persistence layers.
Does NOT apply to genuinely external data, `Http\Client\Response` (external API responses) and `Request::input()` (user input) remain legitimate taint sources.

### No taint-sink on low-severity internal writes

**Decision:** Do not mark internal write operations as taint sinks when the write itself is not the vulnerability.
Logging (`Log::info()`), broadcasting (`event->broadcast()`), and cache writes (`Cache::put()`) are internal operations, the vulnerability happens when tainted data eventually reaches a dangerous output (HTML, SQL, shell), not when it enters an internal store.

**Why:** Marking `Log::info($message)` as a taint sink (for log injection) or broadcast payloads as HTML sinks fires on extremely common patterns, every app logs request data for debugging/auditing.
The signal-to-noise ratio is too low for a general-purpose plugin.
Dedicated security scanners (Snyk, Semgrep) with configurable severity thresholds are better suited for these low-severity findings.

**Exception:** Sinks for high-severity, targeted operations remain valid, e.g., `Redis::eval($script)` (Lua injection) or `DB::unprepared($sql)` (SQL injection), because user input reaching this is almost always a real vulnerability.

**Exception:** Psalm's `log` sink on the `Log` facade level methods, `logger()` and `info()`. It accepts only the personal data taint bit (`TaintKind::PII`, which the `pii` and `log` names both produce). Request input never carries that bit, only an explicit source does, so logging request input still reports nothing.

### Mail: only sender and recipient addresses are header sinks (#1958)

**Decision:** `Mailable` `from()`, `to()`, `cc()`, `bcc()`, `replyTo()` and `MailMessage` `from()`, `cc()`, `bcc()`, `replyTo()` mark `$address` as a `header` sink. The display name (`$name`) and `subject()` are not sinks.

**Why:**
- Display names are safe: `Symfony\Component\Mime\Address::__construct()` strips `\r`/`\n` from the name on every symfony/mime version Laravel allows (>=7.2).
- Subjects are safe when Symfony serializes the MIME message (SMTP, sendmail, SES raw): `UnstructuredHeader` RFC 2047-encodes tokens containing CR/LF, so a line break becomes folded whitespace. API transports (Resend, Postmark API, Mailgun API) pass the raw subject as a structured field and build the header provider-side, outside this proof.
- Addresses are not safe on part of the supported range: a quoted local part (`"x\r\nBcc: a@evil.com"@example.com`) or domain literal (`victim@[\r\nX-Evil: 1]`) passes egulias validation and is written verbatim, injecting header lines; a `bcc` also reaches the SMTP envelope.
- Two independent guards close the address hole: Laravel's `Message::ensureAddressIsSafe()` (12.60.0+, 13.10.0+) and symfony/mime 6.4.40 / 7.4.12 / 8.0.12+ (CVE-2026-45067). Either one suffices. Every supported 13.x carries the Laravel guard, so only 12.x below 12.60 on unpatched symfony/mime is vulnerable and the address sinks are true positives there.

**Rejected alternatives:**
- Drop the address sinks too: misses CVE-2026-45067 on supported versions.
- Gate the address sinks by Laravel version directory: a version dir only adds declarations, and a later stub cannot remove a sink from a same-named parameter (only a renamed parameter drops it), so a `12.60.0` dir cannot switch the sinks off. Sinks loaded for the versions below 12.60 would also be blind to the installed symfony/mime, which can close the hole independently.

**Mechanism (#2382):** the address sinks live in `stubs/gated/mail-address-sinks/` and `Plugin::registerStubs()` loads them only when `MailAddressGuard::isGuarded()` is false. The guard reads the installed laravel/framework and symfony/mime through `Composer\InstalledVersions` and reports a guarded stack when either meets its constraint (`^12.60 || ^13.10`, `^6.4.40 || ^7.4.12 || ^8.0.12`). A missing package never guards. Common keeps the sink-free declarations, so the gated copy only re-declares the same methods with the sinks added. Without this gate a project on a patched stack got false `TaintedHeader` reports for addresses that the framework rejects at runtime. `MailAddressSinkStubParityTest` keeps the two copies identical.

**Known gaps (not covered):** Header-name injection via `metadata($key)`, and address sinks on `Illuminate\Mail\Message`, `Mailables\Address`, `Envelope` and `PendingMail`.

### Call-site sink exemptions are applied at issue emission, not in the taint graph

**Decision:** When one call site has to be exempted from a stub's taint sink, implement `BeforeAddIssueInterface`, re-check the call site from the emitted issue, and return `false`. Do not mutate the taint graph through `RemoveTaintsInterface`.

**Why:** `AddRemoveTaintsEvent` identifies neither the method nor the argument offset, so a graph-level removal can only be keyed on the content AST node. Psalm dispatches that same event for the same node a second time while fetching the node's own callee return type. For a callee carrying `@psalm-flow` without `@psalm-taint-specialize` (`decrypt()`, and most helper stubs) the removal is then written onto that callee's single project-wide argument-to-return edge, which silences the removed taint kind on every unrelated flow through it. Emission-time suppression writes nothing, so the worst outcome of a wrong answer is a retained finding.

**Dead end (#1348, upstream vimeo/psalm#11924):** the former bridge recorded the content node in a `WeakMap` from `BeforeExpressionAnalysisInterface` and answered `RemoveTaintsInterface` on node identity. It needed a syntactic gate refusing any content that was itself a function or static call, which kept a known false positive, and the weak keying existed only because Psalm frees foreign ASTs mid-file (`ProjectAnalyzer::getMethodMutations()`, `ClassLikes::getTraitNode()`) without dispatching `BeforeFileAnalysisEvent`, so an `spl_object_id` key could be reissued to an unrelated node and strip taint off it.

**Rejected alternatives:** compensating with `AddTaintsInterface` after the fact joins the same last-write-wins race on the shared edge. Counting dispatches to tell the call-site event from the return-type-fetch event breaks across roughly seventeen dispatch sites, with the poisonous one firing first.

**Rechecked on Psalm 7.47:** vimeo/psalm#17895 keeps a removal on one call of an unspecialized callee with that call instead of the shared edge, but `AddRemoveTaintsEvent` still names neither the method nor the argument, so an answer still cannot tell the `make()` argument dispatch from the other dispatches for the same node. The decision stands.

**Constraint:** the handler must be stateless. Taint findings are resolved in the main process after the worker pool exits (`Analyzer::analyzeFiles()`) while type issues are emitted inside workers, so nothing recorded by an analysis-phase hook is still there. Re-derive from the issue plus `Codebase::getStatementsForFile()`.

**Reference implementation:** `src/Handlers/Http/ResponseFactoryTaintHandler.php`.

**Widenings (#1416):** the all-literal gate cleared 1 of 20 real `response()->make()` sites, so four widenings apply, each still failing toward a retained finding. Mechanics live in the handler's docblocks; the decisions were:

- A headers variable resolves only on proof of one dominating assignment: exactly two occurrences of the name in the enclosing function-like, the straight-line `$headers = [...]` before the call and the call argument itself. Variable-variables, the `extract()` family, and top-level code cannot be proven and keep the sink.
- An interpolated or concatenated disposition proves `attachment` by its literal leading part alone; nothing after a literal parameter separator can retract the token.
- `new Illuminate\Http\Response(...)` is a second route to the same sink. Its journey tail (dumped empirically) matches `make()`'s shape, so the matcher trusts the label and needs no class gate.
- A safe `Content-Type` is proven by a denylist, not a whitelist: deny types containing `html`, `xml` (an XML document can carry an XHTML-namespaced script) or `script` (the WHATWG JavaScript group; `application/postscript` is accepted collateral), plus `multipart/*` and the sniffing escapes `unknown/unknown` and `application/unknown`. Every other well-formed literal type is exempt, so vendor download types need no maintenance list.

`PromptGuardTaintHandler` (#1435) applies the same emission-time pattern to a `TaintedLlmPrompt` at a `laravel/ai` `prompt()` / `stream()` call site: it identifies the agent from the receiver class carried by the journey tail label and reads the dispatched `handle()` escape annotation. See [prompt-guard mechanics](taint-analysis.md#how-the-prompt-guard-exemption-reads-an-escape-annotation).

**Trust the tag, do not prove the body.** The exemption is opt-in by the guard author and names no guard package. Rejected: an AST proof of `middleware()`'s body, which would hardcode one vendor's FQN and constructor parameters, could not tell a blocking guard from a logging one, and would exempt nothing for an app-local guard. The cost is an accepted caveat documented in `docs/security.md`: the annotation records that a mitigation is attached, not that a payload is neutralised.

### `json_encode()` HEX flags use `RemoveTaintsInterface`, with a type-unset gate

**Decision:** `JsonEncodeTaintHandler` removes has_quotes from `json_encode()` calls whose flags provably contain `JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP`, through `RemoveTaintsInterface` (any one missing leaves a raw `'`, a `\"` that HTML does not unescape, or a `&quot;` an attribute decodes back to `"`). Core removes html (vimeo/psalm#12453, Psalm 7.0) but keeps has_quotes because of the gap below; the plugin accepts that gap. Accepted gap: the encoder's own `"` delimiters still close a double-quoted attribute or JS string. Such markup is visibly broken for every string, array or object value (ints, bools and null encode bare), so it rarely survives manual testing; keeping has_quotes instead would report every `@json` in a `<script>` block, where it is safe. Pinned by `TaintedJsonEncodeDoubleQuotedAttributeKnownLimitation.phpt`.

**Why this is not the graph mutation rejected above:** the hazard there is a removal landing on a callee's single project-wide argument-to-return edge. `json_encode()` is a Psalm-shipped stub, so Psalm specializes both of its nodes per call location, and the removal affects only that call's own edge. The handler checks that instead of assuming it: it declines unless the resolved storage is specialized (the test of `TaintFlowGraph::isCallSpecialized()`), so a project stub that re-declares `json_encode()` without per-call specialization (neither `@psalm-taint-specialize` nor `@psalm-pure`) keeps its findings. The handler is stateless and keys on the call expression, not on a recorded node. Emission-time suppression does not fit: the escape belongs to the transform, not to any one sink, so there is no sink call site to key on.

**Constraint:** `ReturnAnalyzer` accumulates the removal returned for a returned expression into the enclosing function's removed taints, which then apply to every return path of that function. A handler that answered on that dispatch would silence `return $tainted;` in the same function. The handler answers only while the call's type is still unset, which is true for the dispatch that writes the edge and false for the return and argument dispatches. This is an internal-ordering heuristic, not counting, and it fails toward a retained finding if Psalm reorders it. The same leak exists in core for `htmlspecialchars()`.

### Model attribute taint marks live in class storage and are sourced on the read (#2436)

**Decision:** `ModelAttributeTaintSourceHandler` parses the class-level `@psalm-taint-source <kind> $attribute` at scan into `ClassLikeStorage::$custom_metadata` and adds the source to each read from `AfterExpressionAnalysisInterface` with `Codebase::addTaintSource()`, labelled apart from Psalm's own `Class::$property` source.

**Why class storage, not `ModelMetadataRegistry`:** the registry reflects only models it can autoload at boot, so models declared in a `.phpt`, skipped models (import clash) and models that fail to load get no marks, and it would read the docblock from the runtime class, a second source of truth. Storage holds what Psalm scanned, and Psalm caches, restores and invalidates it with the file, so a warm run keeps the marks with no plugin state.

**Why not `AddTaintsInterface`:** Psalm 7.44 dispatches it for every property read, scoped ones included (vimeo/psalm#17460), but also for assignment targets, argument binding and returns. For a declared property the mask of an assignment target lands on the shared `Class::$property` node, so a clean write through a marked parent taints the later read of a child that opts out with `none` (`SafeModelAttributeWriteKeepsChildOptOut.phpt`). For a read passed directly to a sink its trace also starts at the sink and loses the attribute label (a read assigned to a variable first can still show a read node). A source on the read touches nothing else; it only needs a node type override after the read to keep the read's parent nodes, which `ModelAggregateLoadHandler` does, so the registration order does not matter.

### Collection default lookups carry `@psalm-taint-specialize` (#2071)

`first()`, `get()`, `last()`, `pull()`, `value()` and `LazyCollection::get()` pair `@psalm-flow ($default) -> return` with `@psalm-taint-specialize`: Psalm 7 only speculatively specializes non-overridable project methods, so a stub flow otherwise pools across call sites (rule: taint-analysis.md, checklist item 6). Receiver taint does not reach these returns (#2107, `TaintedHtmlRequestCollectKnownLimitation.phpt`).

### `NamedArgumentTaintHandler` strips only named arguments bound to a variadic

**Decision:** Strip taint from a named-argument value only when Psalm binds it to the callee's variadic and the callee resolves exactly. Everything else is left to Psalm.

**Why:** vimeo/psalm#11923 is fixed in Psalm 7.0, so the old strip-everything handler only hid true positives. vimeo/psalm#12251 (a variadic keyed by its written offset, so `v(zzz: $x)` collided with the fixed parameter declared there) is fixed too: plain Psalm 7.2.1 reports only the variadic's own sink for that shape. One variadic bug remains:
- vimeo/psalm#12252: an unpacked argument is mapped onto every parameter and string keys are ignored, so `run(...$args)` forwarding to `handle(...$args)` reports `run(page: $x)` against `handle()`'s first parameter (#1395).

The strip cannot be limited to that shape: telling a re-spreading callee apart needs the callee's body and every hop it forwards through, and a miss reopens the #1395 false positive. Deleting the handler brings that false positive back, so it stays at this one rule. Retire it when #12252 is fixed. <!-- @todo-by https://github.com/vimeo/psalm/issues/12252 retire NamedArgumentTaintHandler -->

**Accepted limitation:** the strip drops the whole flow, so a genuine sink in the variadic's body or behind the re-spread is lost versus plain Psalm (`TaintedNamedArgumentVariadicKnownLimitation`). `AddRemoveTaintsEvent` names neither the parameter nor the destination, so no narrower strip exists.

**Rejected (draft PR #1579):** strip only when the written offset collides with a fixed parameter. It keeps the genuine finding but reopens the reported #1395 false positive, which sits at the variadic's own offset.

### CLI-only files: migrations by content, console routes by path (#2298)

**Decision:** `CliOnlyConsoleCodeHandler` marks a file's top-level code CLI-only (`BeforeFileAnalysisEvent::markFileAsCliOnly()`, vimeo/psalm#13643) when the file returns an anonymous `Migration` subclass, or when it is the booted app's `routes/console.php`.

**Why:** a migration file is defined by what the migrator `require`s from it, not by where it sits. The content rule covers `database/migrations`, `loadMigrationsFrom()` paths, `--path` tenant folders and module layouts without reading `Migrator::paths()`, and it needs no booted migrator. A console routes file has no such marker. Detecting `Artisan::command()` calls instead would also mark a `routes/web.php` that registers a command, and would hide that file's `TaintedHtml`. So the console file is matched by path.

**Accepted limitation:** a console routes file with another name passed to `withRouting(commands: ...)` is not recognized.

### SuppressHandler: suppress known false positives from Laravel conventions

**Decision:** The plugin programmatically suppresses Psalm issues that are false positives caused by Laravel conventions (e.g. `PropertyNotSetInConstructor` for Command classes, `UnusedClass` for service providers). Suppressions are declared as data in `SuppressHandler` constants, keyed by parent class, trait, interface, or FQCN.

**Why:** Laravel conventions (constructor property promotion deferred to framework, class discovery via config) trigger Psalm issues that are technically correct but practically useless. Asking every Laravel user to suppress these manually would be noisy and repetitive. Centralizing them in the plugin keeps user code clean.

**Boundaries:**
- Only suppress issues that are *always* false positives for the given Laravel base class or trait
- Prefer parent-class/trait matching over FQCN matching (FQCN breaks for custom namespaces)
- Never suppress issues that *could* be legitimate bugs (e.g. don't suppress `InvalidReturnType` just because it's common)

### Dead code on Psalm 7: edges, not suppressions, for convention entry points

**Decision:** Methods Laravel calls by convention (invokable `__invoke`, pipe `handle`/`terminate`, queued/bus job `handle`/`failed`, `Dispatchable` constructors) and the hooks the queue reads off a job (`$tries`, `middleware()`, `uniqueId()`, ...) are rooted by class-conditional edges ("class is alive => this member is alive") in `IndirectMethodReferenceHandler::RULES`, not by `SuppressHandler` entries. The edge is sourced at the class node (`Context::$self`, no file path), so an unreferenced job stays `UnusedClass`.

**Why:** Psalm 7 resolves dead code by reachability, so an uncalled entry method is never alive and its private dependencies cascade into error-level `UnusedProperty`/`UnusedMethod`. A suppression hides only the entry point's own issue and adds no edge.

**Probed dead ends:**
- Suppression: adds no edge.
- Mutating `MethodStorage::$public_api`: an unconditional root, even for dead classes, and it mutates Psalm storage.
- Call-site AST hooks on `Route::*` / `dispatch()`: too many syntactic forms; string aliases (`'Plain@show'`) need a booted app.
- Roots from the booted router: deferred; needs a trusted boot and goes stale with route caching and env.

**Boundaries:** concrete user classes; public non-static members (the `Dispatchable` constructor at any visibility); a pipe needs a *native* `Closure` (or `?Closure`) on `handle()`'s second parameter. Not covered: route actions on non-controller classes, auto-discovered listeners, the remaining `SuppressHandler` convention entries.

**Known limitations (accepted):**
- A `ShouldQueue`-only class (no bus trait) gets no `handle` parameter injection: it may be a listener, and `CallQueuedListener` passes the event positionally. `make:job` always adds `Queueable`.
- Used traits are read from the class and its parents only, not from traits composed of other traits, and a `class_alias()`ed trait is not recognised.


## Blade Template Analysis

### Plain text is an output policy, not a property of the value or file context

**Decision (#2427):** `<plainTextView>` uses Laravel view names and composer wildcards. `RemoveCallTaintsInterface` masks HTML and quote taints at `echo` and `print` arguments in selected templates. All other edges and taint kinds stay intact. `@json` needs no provenance carve-out: its compiled `echo` also writes text, regardless of encoder flags.

**Rejected alternatives:**

* `markFileAsCliOnly()` misstates the SAPI. It also hides `CliOnlyCall` and propagates through PHP `include`.
* `RemoveTaintsInterface` is expression scoped. Removing taints can also change the expression's callee return edge shared with unrelated callers ([vimeo/psalm#11924](https://github.com/vimeo/psalm/issues/11924)).
* An issue filter would rely on a journey label and a reported location that can point to the predecessor instead of the sink.
* A shadow rewrite would make generated text depend on configuration and require new shadow cache keying.
* Seeing a text mail call does not prove a text only view. `Mailer::render()` returns the text view for previews, `MailMessage::text()` keeps an existing HTML view, and `Content` is mutable.

### `$attributes`/`$slot` classify a component view from its own SOURCE, not its render path or view location

**Decision:** `PreludeBuilder::componentTypesFor()` declares `$attributes`/`$slot` only when the template's own source writes `@props(...)`, `@aware(...)`, or mentions either name, never from where the view lives (`components/` or a registered anonymous namespace) or how it is reached (`<x-*>` vs `@component('view', [...])`). `$component` is not view data; compiler-bookkeeping declarations are described in [Blade Analysis Internals](blade.md).

**Why:** `AMBIENT_TYPES` unconditionally declared `$attributes`/`$component`/`$slot` non-nullable in EVERY shadow, so Laravel's own compiled guards on those names (`isset()`, `??=`, `instanceof`) collapsed into `RedundantCondition`/`RedundantConditionGivenDocblockType`/`DocblockTypeContradiction`, 84% of all template findings on a measured real-world app (#1525). The source-based classifier is exact for the case that matters most (a `<x-*>` caller never writes any of the four markers itself) and is free: `ShadowManifest::fingerprint()` already hashes `$source`, so no manifest slot is needed and the classification cannot go stale independently of a recompile.

**Rejected alternatives:**
- **Blanket nullable typing** (`?ComponentAttributeBag` / `?ComponentSlot` everywhere). Fixes the over-typing but adds a new false positive: `PossiblyNullReference` on an author's own `$attributes->merge()` in a class-component view that never writes `@props`, since `Component::data()` / `AnonymousComponent::data()` already guarantee the key there.
- **Directory/view-name classifier** (a view name under `components.` or a registered anonymous-component namespace/path, `ComponentTagCompiler::guessAnonymousComponentUsingNamespaces()`/`guessAnonymousComponentUsingPaths()`). More "principled", it reflects how `<x-*>` actually resolves, but strictly worse in practice: it needs the view name threaded from `BladeBootstrapper` into `ShadowCompiler`, it cannot see class-component views outside `components/` (Laravel's own published `vendor/mail/**` overrides are exactly that shape, reached via `@component('mail::message')` **and** `<x-mail::message>`), and the view roots it would depend on are not part of `CompilerEnvironment::describe()`'s cache fingerprint, so a view-path config change would not invalidate cached shadows.
- **A `$slot` render-path union** (`ComponentSlot|HtmlString`). Laravel has not produced `HtmlString` slots anywhere in this plugin's supported range (`illuminate/view: ^12.27 || ^13.20`), `ManagesComponents::componentData()` builds a `ComponentSlot` on both the `<x-*>` and `@component` paths, verified byte-identical across Laravel 12.27, 12.55, and 13.20. The union would be strictly weaker (losing `$slot->isEmpty()`/`$slot->attributes`) for no soundness gain; only `$attributes` is genuinely render-path-sensitive (absent on the `@component` path), and that distinction cannot be told apart statically from the template source alone, accepted as a documented gap rather than chased with cross-template tracking.

### Class component views are seeded at analysis time from `ClassLikeStorage` (#1804)

**Decision:** `Blade\ComponentViewRegistry` maps a component class to its view at `AfterCodebasePopulated`, from Psalm's class storage and the declaring `render()`'s cached AST. `Blade\ComponentViewSeedHandler` then writes the `Component::data()` types into the shadow's `Context` on the prelude's closing-tag `Stmt\Nop`. The shadow bytes never mention a class.

**Why:**
- Everything the map needs exists after population: `parent_classes`, `declaring_method_ids['render']` (inherited `render()` included), and the parsed method body via `getStatementsForFile()`. The registry is built once in the parent process, before workers fork, like `ModelMetadataRegistry`.
- Shadow freshness stays per template. The manifest fingerprints the template text and compiler environment only; a class change, or a `<x-…>` tag added in ANOTHER template, changes the seed without touching the shadow, and the seed is recomputed every run. A warm Psalm cache needs nothing extra on the CLI: `psalm` never runs in diff mode there (`Internal/Cli/Psalm.php`, `$is_diff = false`), so every shadow is re-analyzed against current storage (`ComponentViewTypingTest::a_warm_cache_follows_a_changed_property_type`). The language server is NOT covered: it sets `diff_methods = true` (`ProjectAnalyzer.php:361`) and re-analyzes only changed files and their recorded dependents, and no reference ties a shadow to the component class, so editing a class can leave its view's seed stale until the template itself changes.
- The closing-tag `Nop` is the earliest point that works: Psalm applies a statement's `@var` docblocks before analyzing it, so a seed placed in `BeforeFileAnalysis` or `BeforeStatementAnalysis` would be overwritten by the prelude's own `@var mixed` net.

**Rejected alternatives:**
- **Boot-time reflection** of every project class extending `Component`: autoloads arbitrary project files in the main process (a missing parent or trait is an `Error`), duplicates Psalm's own scan, and resolves inherited `render()` no better than `declaring_method_ids`.
- **Prelude text** (`@var` lines, or `render()`'s array copied into the shadow): makes one template's shadow depend on a class and on every other template's tags, so the fingerprint grows cross-file inputs; a copied expression also changes meaning (magic constants, imports, `self`/private scope) and duplicates its findings.
- **Next-run type cache**: cold and warm runs would report differently; the manifest changes speed, never results.
- **File-order tricks**: files are analyzed in worker chunks; producer-side types never cross workers.
- **`Functions::isDeclaredInCode()`** to tell a namespaced `view()` from the global helper: `@internal`, and its signature changed in Psalm 7.6.0 (vimeo/psalm#13754, plugin-laravel#2310). The registry follows how Psalm resolves the same call in that file instead: the render body's `FileStorage::$declaring_function_ids` (own, included and trait declarations), stubbed and autoloaded functions, and `function_exists()` for what the booted app declared at runtime (a `require`d helper file), which Psalm itself resolves as predefined functions. A namespaced `view()` declared in a project file the component file does not include, that is not autoloaded and that the boot never loads no longer makes the registry decline; Psalm analyses that call as the global helper too.

### Composer-supplied view keys are read from the composer's AST (#1832)

**Decision:** A view reached by a composer or creator skips `MissingViewData` and `InvalidViewData` only for the keys its composers pass. `Blade\ComposerSourceReader` finds the class and method at boot, recognising only the closure `Factory::buildClassEventCallback()` builds; `Blade\ComposerKeyResolver` reads the method body at `AfterCodebasePopulated` and collects the literal keys of `$view->with(...)`. A closure or a raw listener on the exact view name, a non-literal key, `$view` used as anything but the receiver of such a `with()` or of a read-only accessor, a `share()`, or a function that reaches `$view` by name or position (`extract()`, `get_defined_vars()`, `func_get_args()`, `func_get_arg()`, a `compact()` naming it or a non-literal name) makes the view unknown, which keeps the earlier whole-view skip.

**Why:** Skipping the whole view hid every real missing variable behind one unrelated composer key. The only error that costs the user anything is an under-approximated key set (a false positive on a correct call site), so the walker over-approximates and gives up on the first use of `$view` it cannot follow. Resolving before Psalm forks matches `ComponentViewRegistry` (#1804): workers inherit the result. A wildcard listener the composer API did not wrap is skipped as an observer: debugging and monitoring packages (Ray, Telescope, Debugbar) register one for every view, and reading it as an unknown composer turned both checks off for the whole app.

**Rejected alternatives:**
- **Invoking composers at analysis time** (what Bladestan does): runs arbitrary application code in the analysis process, needs request-time services (auth, session, database) that are not there, and its answer is the composer's runtime values rather than a key set read from code, so it cannot back an under-approximation guarantee.
- **A config list of keys per view or global** (`<composerKeys>`): duplicates what the composer already says in code, goes stale silently, and puts the maintenance on every user for a problem the AST answers.
- **Following `$view` into helper methods**: needs inter-procedural tracking of aliases and escapes for a rare shape; declining is correct and cheap.
- **Modelling every way the class or its keys can change** (container bindings, extenders, before-resolving hooks, `#[Bind]`, factory and dispatcher subclasses, constructor bodies, trait `insteadof`, method visibility, `call_user_func()`, `include`): this costs about three times the code, for setups ordinary apps do not have. Their residual is a rare false positive with a documented fix.

**Accepted limitation:** the class is read as written. A container rebinding, extender or before-resolving hook, a factory or dispatcher subclass, a constructor that shares data, a protected method served by `__call()`, a `share()` hidden in a helper or an injected dependency, and view data added by a wildcard listener registered straight on the dispatcher (taken for an observer, such as a debugging package's view watcher, and skipped) are not seen; if the real keys differ, the call site reports, and the fix is `= null` on the declaration or a suppression. Composers registered after boot (middleware, a controller) are not read: a view whose only composer is registered at runtime is checked as if it had none, while a view with a boot composer plus a runtime one is checked against the boot keys only.

### View data mismatches are classified like Psalm's argument analysis (#2210)

**Decision:** `ViewContractHandler` compares with `UnionTypeComparator::isContainedBy()` and a `TypeComparisonResult`, branching as `ArgumentAnalyzer::verifyType()` does (`null` and `false` set aside, then coercion, then `canBeContainedBy()`), after a plain full-containment pass so nothing the old check accepted is reported (`T&Member` with `T of Member|null` reads as nullable in the null analysis). A value no part of which can fit stays `InvalidViewData`; a possibly-null or possibly-false value, a coercion (parent type, `mixed` parameters) and a union with a member that does not fit are `PossiblyInvalidViewData` (level 3, like `PossiblyInvalidArgument` and `ArgumentTypeCoercion`). A value of only `null` and `false` is hard when none of its atoms fits the declaration (`canBeContainedBy()` with nothing ignored), as `NullArgument` is: setting both aside would leave nothing to compare. So `false|null` is hard for `Member` and for `true|Member` (a literal `true` does not accept `false`), and partial for `?Member` or `bool`. A union member that only coerces counts as fitting (`coerced_parts_match`, as in `TypeMismatchReporter::canFit()`), so `Cart|int` for `InMemoryCart` is partial. A passed `TTemplateParam` whose bound is `mixed` declines like `mixed`.

**Why:** One binary `isTypeContainedByType()` reported kanka's 25 findings alike, 16 of them possibly-null. Matching Psalm's split keeps `InvalidViewData` for the cases Psalm itself calls `InvalidArgument`.

**Probed, not changed:** the view comparison agrees with core on the same inferred type for every shape the issue called a false positive of its own:
- `collect([[...], [...]])` and `new Collection([...])` for `Collection<int, array<string, mixed>>` pass in core only as an argument: `collect()` leaves its invariant templates open since Psalm 7.40 (#1766), and the argument binds them to the parameter's expected type. A view data array has none, so the key closes on `int<0, N>`, which the invariant `TKey` rejects, as core rejects that type. The view check stays hard here.
- A raw `Eloquent\Collection` fills its templates with their bounds (`<array-key, Model>`), so against `Collection<int, Tag>` core reports `InvalidArgument`, not a mixed coercion. A raw `Support\Collection` (`<array-key, mixed>`) is the `MixedArgumentTypeCoercion` case and is partial.

**Rejected alternatives:**
- **Scalar mismatches as a third class** (`InvalidScalarArgument`): `123` for a `string` declaration is a real contract disagreement in a template, and the issue did not ask for it.

### `@aware`'s list-form arm is gated at issue emission, not widened in a stub

**Decision:** `ShadowIssueRelocator::isGeneratedAwareArgument()` drops argument 1 and string-cast issues on `$__value` in the generated list-form `$__env->getConsumableComponentData($__value)` call, and `NoValue` on `$__key` in the keyed call, only when that call text is absent from the raw template (#1695; gate from #1708, keyed `NoValue` arm from #1716). `Factory::getConsumableComponentData()` keeps Laravel's own `string $key`.

**Why:** the finding is a correlation gap, not a wrong signature. `compileAware()` picks the arm by `is_string($__key)`, and Psalm does not tie that ternary to the key it narrowed, so a keyed non-string default reaches an arm that runs only for an int key. The fault lives in one compiled shape, so the fix belongs where that shape is recognised. Residuals: [Compiler-generated code](blade.md#compiler-generated-code).

**Rejected alternatives:**
- **A `string|null $key` stub.** Silences the `null` default from the original report, but hides a real `null` passed to a hand-written call in any PHP file. It also covers only `null`: `false`, `0`, `[]` defaults and the keyed arm's `NoValue` keep reporting.

### Compiler-spelled loose searches are dropped by an exact-class text gate (#2447)

**Decision:** `ShadowIssueRelocator` drops `MissingStrictParameter` and `LooseEqualityComparison` when the expression the issue selects does not occur in the template, both sides canonicalized by `TemplateSnippetMatcher::occursInWithRawTextRewrites()`. Every other class, and an unreadable selection, keep reporting.

**Why:** every `@props` compiles to `in_array($__key, $__propNames)` without `$strict`, so Psalm 7.44 reported an unfixable `MissingStrictParameter` on every `@props` line. Both classes sit on the whole expression they fault, and the fix is an edit inside that text or project config (`<classesComparedByValue>` for `LooseEqualityComparison`), so text the template lacks is text the author cannot edit. A class qualifies only on both counts: `ContinueTargetingSwitch` selects the `continue;` that `@continue` compiles to, but its fix is the author's `@continue(2)`. The same discriminator already backs the arity gate, and it covers vendor directives and future strictness checks with one constant line each. One canonical form (markers, comments, quotes, `@` runs and whitespace normalized on both sides) replaces a ladder of per-rewrite comparisons; it matches everything the 4.x matcher did. Residuals: [Compiler-generated code](blade.md#compiler-generated-code).

**Rejected alternatives:**
- **The same absent-text rule for every issue class.** A census of every issue the BladeIssueRemap fixture emits found 10 reported findings the author must fix whose selected text is not in the template: 7 `ParseError`, 2 `TooFewArguments` (an empty bound attribute) and 1 `InvalidArgument` (`@lang` of an array key), several of them asserted by tests. `ContinueTargetingSwitch` on the `continue;` that `@continue` compiles to is the author's bug too.
- **Positive evidence of generated code** (stamping the `@props` scaffold's call site into the shadow at compile time, or an index of reviewed compiler frames matched per issue). Sound against a precompiler that rewrites author text, but covers only the frames it lists: no vendor directive, a new frame per directive and per Laravel release, three to four times the code, and the stamp changes shadow bytes, so every cached shadow recompiles.
- **A laravel/framework change** (`in_array(..., true)` in `compileProps()`): the supported floors (12.27, 13.20) keep the old output, and it does not reach vendor directives.

## Per-Run Overrides

### One internal transport, bool and enum keys only

**Decision:** `analyze --plugin-option=KEY=VALUE` hands its tokens to the child psalm in `PSALM_LARAVEL_INTERNAL_OPTIONS` (whitespace-split, last wins), overwriting any inherited value; the plugin reads only that variable. Path settings (`configDirectory`, `<blade cacheDir>`) stay XML-only, so no value contains whitespace.

**Why internal, not a public env var:**
- A bare `vendor/bin/psalm` run with it would bypass the `--no-reference-cache` gate below.
- An exported variable silently changes every later run (shell profile, CI env), a config drift nobody sees in `psalm.xml`.
- Publishing it later is non-breaking; withdrawing a public contract is not.

**Rejected alternative:** a private JSON variable for CLI values plus env layer merging (#1709). It existed only to carry whitespace in paths and an env layer, and needed its own validation, forgery handling, and list semantics for `configDirectory`.

### Every plugin setting is report-only for Psalm's result cache, except `blade` (file-reference cache)

**Decision:** All keys of the override schema (`PluginOverrides::KEYS`) are classified report-only except `blade`. `psalm-laravel analyze` prepends `--no-reference-cache` whenever `--blade`/`--no-blade` or `--plugin-option` sets `blade`, even next to a user `--no-cache`: Psalm's getopt stops at the first positional, so the wrapper cannot tell which later flags Psalm parses, and Psalm accepts the duplicate. A future key that changes what Psalm persists at scan time (a scan-time `AfterClassLikeVisit`-style hook, stub selection, a `FileStorage`/`ClassLikeStorage` write) must be classified before it joins the schema, and needs the same wrapper treatment (`--no-reflection-cache` for storage writes).

**Why:** Psalm's cache key hashes the config file, `composer.lock` and Psalm's own storage classes, and the providers are built before any plugin runs, so a per-run override cannot change it. That only matters for state Psalm PERSISTS, and it persists storage only at scan time (`Scanner.php`, `ReflectorVisitor` via `Codebase`). Every handler this plugin gates on a setting runs at analysis time or in `AfterCodebasePopulated` (after the scan, never persisted); all `AfterClassLikeVisit` handlers register unconditionally and read no setting; stub selection depends on no setting except the plugin cache path.

Evidence (measured during the Psalm 7.0 pre-release cycle and not re-run on 7.2; laravel/framework 13.34, `--threads=1` and `--threads=4 --scan-threads=4`; each state compared with its own `--no-cache` run, sorted output):
- Every key flipped on/off/on/off against one cache dir (both directions; the reference diffs were 120 to 190 lines, so the comparison is sensitive): identical to `--no-cache` at every step, except `blade`.
- Positive control: a probe `AfterClassLikeVisit` handler gated on an env var went stale on the first warm run, so the method can detect a storage-affecting key.
- `blade` on→off→on with `<blade />` and dead-code detection: the off run (warm) loses `UnusedClass` for classes only templates reference. The ON run persists the shadows' references (they are analysed through `addFilesToAnalyze`); the OFF run does not analyse the shadows, nothing overwrites those references, and dead-code consolidation still counts the classes as used. Fixed only by `--no-reference-cache` (not `--no-file-cache`, not `--no-reflection-cache`). `blade` is the sole key that changes the ANALYSED FILE SET under an identical config hash.

**Rejected alternatives:**
- **Plugin-side cache wipe on a settings fingerprint change.** Works in a probe, but `Config::removeCacheDirectory()` deadlocks in-process (it takes `LOCK_EX` on files this process holds `LOCK_SH` on), the hand-rolled variant hard-codes Psalm's internal directory names, wipes caches of other configs, and races between concurrent runs sharing one cache dir.
- **Blanket `--no-cache` advice or injection.** False for every key but `blade`; costs a full cold run per invocation.
- **Upstream cache-key hook** (plugin contribution known before `initProviders`): worth an upstream issue, nothing needs it today.

Known separate defect, not caused by overrides: a Blade shadow with a syntax error loses its `ParseError` on a warm run (the parser cache replays the broken shadow's statements); it reproduces with the XML `<blade />` alone.

## Performance

### Performance budget for handlers

**Decision:** Handlers must avoid per-invocation overhead that scales with codebase size. Hot-path handlers (those registered via `registerClosure()` for every model or every method call) must be especially lean: no redundant `getStorage()` calls, no reflection when Psalm's `ClassLikeStorage` suffices, no unbounded loops over unrelated classes.

**Why:** Property and method handlers fire on every expression or statement involving their registered class. In a large project with 150+ models, a small inefficiency compounds across thousands of call sites. The plugin must add negligible overhead to Psalm's analysis time.

**How to evaluate:** Run the plugin benchmark (`/psalm-plugin-benchmark`) before and after significant handler changes. Time and memory should remain within ~5% of the without-plugin baseline.

### Test and CI speedups: measured, rejected, and where the time goes

**Decision:** Cut test time by running fewer Psalm boots (shared memoized runs, few phpt `--ARGS--` groups), not by caching or fewer phpts. Do not retry the speedups below without new evidence.

**Why:** A Psalm and plugin boot costs about 5.5s of CPU: about 4.1s Psalm itself and about 1.4s plugin, mostly stub registration and the vendor classes the stubs pull in. A phpt inside an existing run costs about 10ms, so deleting phpts saves almost nothing.

**Rejected (measured):**
- **Composer download cache in GitHub Actions.** Saved about 2s per job (median install 11s before, 7s plus 2s of cache steps after, 40 runs). There is no `composer.lock`, so dependency resolution still runs. Removed in #2062.
- **Shared `opcache.file_cache` across forked Psalm runs in the unit suite.** User CPU dropped about 8%, but sys CPU reading the roughly 120 MB cache offset it. Psalm's restarter also forces `opcache.validate_timestamps=0`, so any cache that outlives a run serves stale plugin code. Closed #2061.
- **One shared writable Psalm cache directory for concurrent test runs.** It crashes: a reader sees a truncated `.hash` file and `Psalm\Internal\Cache` (line 217) throws a `substr_compare()` `ValueError`. A per-run copy of a pre-warmed cache is safe and saves about 2.7s CPU per boot, tracked as alies-dev/psalm-tester#23, but it is not adopted for simplicity.
- **Skipping `IndirectMethodReferenceHandler`'s relation scan when dead-code detection will not run.** Only partial runs could skip it, and they persist the reference graph, so skipping risks a false `UnusedMethod` from a cached graph (language server). The saving is about 0.15 to 0.2s per run, constant in model count. Not done.

**Measurement rule:** Compare A and B interleaved on an otherwise idle machine. Heavy parallel load inflated sys time and invalidated one result.

**See:** [#2062](https://github.com/psalm/psalm-plugin-laravel/pull/2062), [#2061](https://github.com/psalm/psalm-plugin-laravel/pull/2061), [alies-dev/psalm-tester#23](https://github.com/alies-dev/psalm-tester/issues/23), `tests/README.md`.
