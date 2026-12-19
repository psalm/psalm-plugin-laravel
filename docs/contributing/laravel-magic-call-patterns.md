---
title: Laravel Magic Call Patterns
parent: Contributing
nav_order: 9
---

# Laravel Magic Method Patterns (`__call` / `__callStatic`)

How Laravel uses PHP's magic methods to proxy calls across layers, and the exact resolution order PHP follows.

## PHP Method Resolution Order

When you call `$obj->method()`, PHP resolves in this order:

```
1. Own methods + trait methods (traits are flattened into the class at compile time, so they behave as if declared directly on the class. Last trait wins on conflict.)
2. Inherited methods (parent classes, walking up the chain)
3. __call($name, $arguments)  <-- magic fallback
```

For static calls `Class::method()`:

```
1. Own static methods + trait static methods (same flattening)
2. Inherited static methods
3. __callStatic($name, $arguments)  <-- magic fallback
```

**Key:** `__call`/`__callStatic` only fire when the method is NOT found through steps 1-2.

**Important:** `__call` is itself a regular method, it follows the same own → parent → trait
resolution. There is only ever **one** `__call` that fires; PHP does not chain them. If both a
parent class and a trait define `__call`, the conflict must be resolved explicitly. This is why
Laravel uses the alias pattern:

```php
class Relation {
    use Macroable {
        __call as macroCall;  // rename trait's __call to avoid conflict
    }

    // Own __call, the ONLY one that fires
    public function __call($method, $params)
    {
        // Manually delegate to the trait's version for macros
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $params);
        }
        // Then do its own forwarding
        return $this->forwardDecoratedCallTo($this->query, $method, $params);
    }
}

class HasMany extends Relation {
    // No own __call → inherits Relation::__call
}
```

The same pattern is used by `Relation`, `Query\Builder`, and other classes that
combine `Macroable` with custom `__call` forwarding logic. Note: `Eloquent\Builder` does NOT
use the `Macroable` trait, it has its own independent two-tier macro system (local + global).

## Laravel's Major Magic Call Patterns

### 1. Eloquent Relations → Builder (the `forwardDecoratedCallTo` pattern)

**Class:** `Illuminate\Database\Eloquent\Relations\Relation`

```php
// Relation::__call()
public function __call($method, $parameters)
{
    // 1. Check macros first
    if (static::hasMacro($method)) {
        return $this->macroCall($method, $parameters);
    }

    // 2. Forward to the underlying Eloquent Builder
    //    forwardDecoratedCallTo returns $this when the Builder returns itself
    return $this->forwardDecoratedCallTo($this->query, $method, $parameters);
}

// Exception: MorphTo overrides __call with two distinct paths:
// - On success: buffers 5 specific methods (select, selectRaw, selectSub,
//   addSelect, withoutGlobalScopes) for replay on the resolved related model
// - On BadMethodCallException: buffers the failing call unconditionally
//   (assumed to be a macro/scope on the actual related model type)
// This is the only Relation subclass with materially different __call behavior.
```

**`forwardDecoratedCallTo` behavior** (from `ForwardsCalls` trait, simplified):
```php
// Simplified, actual code validates error message against get_class($object)
// and uses named capture groups. Only "method not found" errors are rewritten;
// all other errors are rethrown as-is.
protected function forwardCallTo($object, $method, $parameters)
{
    try {
        return $object->{$method}(...$parameters);
    } catch (Error|BadMethodCallException $e) {
        // Rethrows with the CALLER's class name in the error message
        static::throwBadMethodCallException($method); // returns never
    }
}

// "Decorated" refers to the Decorator pattern, the Relation wraps (decorates) the Builder.
// When the Builder returns itself, the decorator swaps it for $this so the caller
// stays in the Relation layer instead of dropping down to the Builder.
protected function forwardDecoratedCallTo($object, $method, $parameters)
{
    $result = $this->forwardCallTo($object, $method, $parameters);

    return $result === $object ? $this : $result;
}
```

**Call chain (PHP runtime resolution, not Psalm's, Psalm uses declaring_method_ids + @mixin instead):**
```
$post->comments()->where('approved', true)
  │
  ├─ comments() returns HasMany (a Relation)
  │
  └─ where() on HasMany:
       1. Not declared on HasMany          ✗
       2. Not declared on HasOneOrMany     ✗
       3. Not declared on Relation         ✗
       4. __call fires →
          forwardDecoratedCallTo($this->query, 'where', [...])
            → Builder::where() returns Builder
            → $result === $object? yes → return $this (the HasMany)
       Result: HasMany (not Builder)
```

**Psalm challenge:** Psalm resolves `where()` via `@mixin Builder` on Relation. The resolved method returns `Builder`, not the Relation. The plugin solves this with `MethodForwardingHandler` using `interceptMixin=true`: the handler registers for Builder (the mixin target), detects when the original caller was a Relation, and returns the concrete Relation type with template params instead. For methods declared in Relation stubs, Psalm finds them in `declaring_method_ids` before reaching the mixin.

Custom builders require one more lookup because Relation's `@mixin Builder` cannot expose
methods declared on `PostBuilder`. `RelatedBuilderMethodResolver` takes the related model from
the Relation's first template parameter, resolves that model's effective builder, and reads the
custom method signature from Psalm storage. Its return union is then decorated branch by branch:
Builder subtypes become the original Relation while scalar/model/collection/null branches remain
unchanged. The same signature is handed to the params provider for direct `Relation::__call`
dispatch. This must remain storage-only, booting builders can execute application code, and a
synthetic method call recursively clones Psalm node data on this hot path.

Method-level templates uniformly degrade to their declared upper bound (normally `mixed`) when
forwarded this way. This provider fires on the missing-method path before Psalm's normal argument
analyzer runs, so argument types are not reliably available yet (nested calls and unpacked
arguments have not been analyzed). Inferring a template from only the arguments that happen to
already have a type would be unsound, since a later-analyzed sibling argument could validly widen
the same template. Making that inference safe would mean duplicating Psalm's own call and unpack
analysis inside a relation-specific handler, which is disproportionate for the rarest case and has
previously caused catastrophic memory use.

**Macros called through a relation.** Psalm asks the relation's return type provider before it types a macro's
pseudo-method, so `MethodForwardingHandler` (Path 2) reads the macro from `MacroRegistry`. A macro a step applies to
ends the lookup, answered or declined (`null`: Psalm types the pseudo-method). The rule:

> A bound macro that declares to return just the object it runs on returns the relation it is called through;
> a `Query\Builder` macro always does.

| Macro host | Declared return | Through a relation | Why |
|---|---|---|---|
| `Eloquent\Builder` | `static`, `Builder` or a subclass | the receiver relation | `forwardDecoratedCallTo()` swaps the builder for the relation |
| `Relation` | `static`, a relation class the receiver is an instance of | the receiver relation | the macro runs on the relation |
| `Relation` | `Builder`, anything else | the declared type | `macroCall()` returns the result as is |
| `Query\Builder` | anything | the receiver relation | `Eloquent\Builder::__call()` discards the result and returns itself |
| `Query\Builder` | `never` | the declared type | the exception propagates; `forwardCallTo()` rewrites only undefined-method errors |
| `Eloquent\Builder`, `Relation` | an unbound callable (static closure, array or invokable callable, a closure from `$obj->m(...)`) | the declared type | Laravel binds `$this` only to a Closure; the plugin counts only a non-static anonymous closure as bound |
| `Eloquent\Builder`, `Relation` | a union, a scalar, no type | the declared type | not answered: a provider answer skips Psalm's type expansion |

The answer is the receiver atomic itself: intersections (`HasMany<A, B>&Marker`), `*` markers and pivot shapes
are kept. A template receiver declines.

Lookup order in Path 2, against Laravel's:

- A macro step applies only to the exact registered name: Laravel's lookup (`isset(static::$macros[$name])`) is
  case-sensitive, PHP's method and scope lookup is not (`->BYSTATUS()` runs the scope, not the `byStatus` macro).
- Relation macro: first, as in `Relation::__call()`.
- Eloquent Builder macro: after a real custom-builder method, the real Builder and Query\Builder methods
  (`ReturnTypeResolver`) and the model-trait builder methods (local macros at runtime), before scopes.
- `Query\Builder` macro: after scopes and after every real Eloquent\Builder method, fluent or not (PHP calls
  `Eloquent\Builder::getModel()` without reaching `__call()`), before dynamic `where{Column}`.
- The Builder and `Query\Builder` macro steps need exactly one known related model. Through `HasMany<*, X>`, a
  relation without type arguments or typed `Model` (the `Model` bound), or a union of models
  (`HasMany<A|B, X>`, a `MorphTo` over several models) a model's custom builder or scopes may hold the name, so
  the steps are skipped and Psalm types the pseudo-method.

Accepted approximations:

- A macro declared `Builder` that returns ANOTHER builder (`$this->getModel()->newQuery()`) is typed as the
  relation too: a declared type cannot express object identity (`RelationMacroNewBuilderKnownLimitation.phpt`),
  the same approximation as for custom builder methods above.
- A Builder macro named like a fluent Builder or Query\Builder method keeps that method's answer (the relation),
  whatever the macro declares. At runtime `Eloquent\Builder::__call()` runs the global macro first.
- A Builder macro named like a stub-declared passthru method (`count`, `exists`) is argument-checked against the
  stub's signature: Psalm checks a real mixin method's arguments before it asks the provider.
- An untyped Relation macro named like a fluent Builder method is `mixed`: `Relation::__call()` runs the macro
  first, and Psalm's view of an untyped macro is `mixed`, where the real method alone gave the relation.
- A macro made from a method closure (`$builder->m(...)`) keeps its declared type, even where Laravel can rebind it:
  a closure from a method rebinds only within its own class, which the registry does not prove, so the plugin
  treats every first-class callable as unbound.
- Two macros whose names differ only in case: `MacroRegistry` keeps one definition per case-insensitive name, so
  a call spelled like the other one falls through to normal resolution (it can reach a scope of that name).
- A `Query\Builder` macro declared `never` keeps `never`, also through `MorphTo`, which returns itself when the
  macro throws a `BadMethodCallException`.


### 2. Eloquent Builder → Query Builder

**Class:** `Illuminate\Database\Eloquent\Builder`

Note: `Eloquent\Builder` does NOT use the `Macroable` trait. It has its own independent
two-tier macro system (local instance macros + global static macros) with inline execution.

```php
// Eloquent\Builder::__call()
public function __call($method, $parameters)
{
    // 1. Local macros (instance-level, stored in $this->localMacros)
    if ($method === 'macro') { ... }
    if ($this->hasMacro($method)) {
        // Inline execution, passes $this as FIRST positional argument (not via bindTo)
        array_unshift($parameters, $this);
        $macro = $this->localMacros[$method];
        return $macro(...$parameters);
    }

    // 2. Global macros (class-level, stored in static::$macros)
    if (static::hasGlobalMacro($method)) {
        // Also inline execution, binds Closure to $this and calls directly
        $callable = static::$macros[$method];
        if ($callable instanceof Closure) {
            $callable = $callable->bindTo($this, static::class);
        }
        return $callable(...$parameters);
    }

    // 3. Model scopes (checked AFTER macros)
    if ($this->hasNamedScope($method)) {
        return $this->callNamedScope($method, $parameters);
    }

    // 4. Passthru methods (count, exists, aggregate, etc. → delegated to base query)
    if (in_array(strtolower($method), $this->passthru)) {
        return $this->toBase()->{$method}(...$parameters);
    }

    // 5. Forward to underlying Query\Builder
    //    Uses forwardCallTo (NOT forwardDecoratedCallTo), then returns $this unconditionally
    $this->forwardCallTo($this->query, $method, $parameters);

    return $this;
}

// Eloquent\Builder::__callStatic(), handles macro/mixin registration
public static function __callStatic($method, $parameters)
{
    // 1. 'macro' → register a global macro
    // 2. 'mixin' → register methods from an object as macros
    // 3. Global macro call → execute the macro
    // 4. throw BadMethodCallException
}
```

**Call chain:**
```
User::query()->whereJsonContains('meta->tags', 'php')
  │
  └─ whereJsonContains() on Eloquent\Builder:
       1. Not declared on Eloquent\Builder  ✗
       2. Not a local/global macro          ✗
       3. Not a scope on User model         ✗
       4. Not a passthru method             ✗
       5. __call → forwardCallTo to Query\Builder (return value ignored)
          → unconditionally returns $this (the Eloquent\Builder)
       Result: Eloquent\Builder (not Query\Builder)
```


### 3. Facades → Container Resolution (`__callStatic`)

**Class:** `Illuminate\Support\Facades\Facade`

```php
// Facade::__callStatic()
public static function __callStatic($method, $args)
{
    $instance = static::getFacadeRoot();  // checks static::$resolvedInstance cache first,
                                          // then resolves from container. Cached per static::$cached.

    if (! $instance) {
        throw new RuntimeException('A facade root has not been set.');
    }

    return $instance->$method(...$args);
}
```

**Call chain:**
```
DB::table('users')
  │
  └─ table() on Illuminate\Support\Facades\DB:
       1. Not a static method on DB         ✗
       2. Not a static method on Facade     ✗
       3. __callStatic fires →
          getFacadeRoot() → resolves DatabaseManager from container
          → DatabaseManager::table('users')
       Result: Query\Builder
```

**Psalm challenge:** `__callStatic` loses taint context. The generated alias stubs (`class_alias(\Illuminate\Support\Facades\DB::class, 'DB')`) make the root alias resolve to the facade itself, which helps with type resolution, but they don't carry taint annotations. Calling the underlying class directly (`DB::connection()->...`) works correctly for taint analysis.


### 4. Model Attribute Access (`__get` / `__set`)

**Class:** `Illuminate\Database\Eloquent\Model`

```php
// Model::__get()
public function __get($key)
{
    return $this->getAttribute($key);
}

// Model::getAttribute() resolution order:
// 1. hasAttribute($key): single check that covers:
//    - $attributes array (database columns)
//    - $casts
//    - Legacy accessor: getFirstNameAttribute()
//    - New Attribute accessor: protected function firstName(): Attribute
//    - Class castables
//    All handled inside getAttributeValue() if hasAttribute() is true.
//
// 2. method_exists(self::class, $key): if a method with this name exists
//    on the model but isn't an attribute, return null (or throw in strict mode)
//
// 3. isRelation($key) or relationLoaded($key): load/return the relation
//
// 4. Otherwise: return null
//    (or throw if Model::preventAccessingMissingAttributes() is enabled)
```

**Psalm challenge:** Database columns aren't declared as PHP properties. The plugin generates virtual properties during scanning from `@property` annotations and migration schema analysis.

**Plugin handlers:** `ModelPropertyHandler` (schema columns + casts), `ModelPropertyAccessorHandler` (legacy `getXxxAttribute` + new `Attribute<TGet, TSet>`), `ModelRelationshipPropertyHandler` (relation methods as properties). All registered as closures per concrete model by `ModelRegistrationHandler`.


### 5. Model Static Calls → Builder (`__callStatic` + `__call`)

**Class:** `Illuminate\Database\Eloquent\Model`

```php
// Model::__callStatic()
public static function __callStatic($method, $parameters)
{
    // Laravel 12+: check for #[Scope] attribute first
    if (static::isScopeMethodWithAttribute($method)) {
        return static::query()->$method(...$parameters);
    }

    // Default: create instance and call as instance method → hits __call
    return (new static)->$method(...$parameters);
}

// Model::__call()
public function __call($method, $parameters)
{
    // 1. increment/decrement family (increment, decrement, incrementQuietly, etc.)
    // 2. Relation resolvers (registered via Model::resolveRelationUsing()):
    //    `$this->relationResolver(static::class, $method)`, exact-case name, walking
    //    get_parent_class(); returns `$resolver($this)` and drops the arguments
    // 3. through{Relation} helper: e.g., $user->throughCars() resolves to
    //    $user->through('cars') returning a PendingHasThroughRelationship
    // 4. Forward to newQuery() → Eloquent\Builder
    //    Uses forwardCallTo (NOT forwardDecoratedCallTo), returns Builder directly
    return $this->forwardCallTo($this->newQuery(), $method, $parameters);
}
```

Note: Model::__call does NOT check scopes. Scopes are resolved by Eloquent\Builder::__call
after the call is forwarded there.

**Step 2 in the plugin:** a relation registered with `resolveRelationUsing()` has no method. `RelationResolver::resolverRelation()` reads Laravel's `$relationResolvers` map lazily and parses the registered closure with `RelationMethodParser::parseResolver()`. Its one answer types the property (`ModelRelationshipPropertyHandler`, after the declared-method tiers), the call (`ModelRelationReturnTypeHandler`, on Psalm's `__call` / `__callStatic` path, keyed by the spelled name), `has{Rel}()` / `for{Rel}()` (`FactoryRelationMethodProvider`) and the dotted-path walk (`UndefinedModelRelationHandler`). Gates and accepted gaps: decisions.md, "`resolveRelationUsing()` relations are typed from the registered closure".

**Call chain:**
```
User::where('active', true)
  │
  └─ where() on User (static call):
       1. Not a static method on User/Model  ✗
       2. __callStatic fires →
          (new User)->where('active', true)
            │
            └─ where() on User (instance call):
                 1. Not an instance method     ✗
                 2. __call fires →
                    forwardCallTo(newQuery(), 'where', [...])
                    → returns Eloquent\Builder (forwardCallTo passes through)
       Result: Eloquent\Builder<User>
```


### 6. Macros (`Macroable` trait)

**Trait:** `Illuminate\Support\Traits\Macroable`

```php
trait Macroable
{
    protected static $macros = [];

    // Register a macro
    public static function macro($name, $macro) // $macro is Closure or object
    {
        static::$macros[$name] = $macro;
    }

    // Instance calls, the trait's own __call throws if no macro found.
    // Classes like Relation and Builder alias this as `macroCall` and write
    // their own __call that checks macros inline before forwarding.
    public function __call($method, $parameters)
    {
        if (! static::hasMacro($method)) {
            throw new BadMethodCallException(...);
        }

        $macro = static::$macros[$method];

        if ($macro instanceof Closure) {
            // Try binding to $this; fall back to static binding if that fails
            // (e.g., for first-class callables or Closures from static contexts)
            try {
                $macro = $macro->bindTo($this, static::class) ?? throw new RuntimeException;
            } catch (Throwable) {
                $macro = $macro->bindTo(null, static::class);
            }
        }

        return $macro(...$parameters);
    }

    // Static calls
    public static function __callStatic($method, $parameters)
    {
        if (! static::hasMacro($method)) {
            throw new BadMethodCallException(...);
        }

        $macro = static::$macros[$method];

        if ($macro instanceof Closure) {
            $macro = $macro->bindTo(null, static::class);
        }

        return $macro(...$parameters);
    }
}
```

**Classes that use Macroable:**
- `Eloquent\Builder`: does NOT use the trait; has its own two-tier macro system (see section 2)
- `Query\Builder`
- `Relation` (all relation types)
- `Collection` / `EloquentCollection`
- `Request`, `Response`, `Router`
- `Str`, `Arr`
- Many more (~75 Laravel classes)

Note: `Carbon` / `CarbonImmutable` have their own independent `Carbon\Traits\Macro` trait,
not Laravel's `Macroable`. Similar concept, different implementation.

**Resolution priority within `__call`:**

Macros are checked at different points depending on the class:

```
Eloquent\Builder::__call():
  1. local macros
  2. global macros
  3. scopes (named scopes on model)  ← checked AFTER macros
  4. passthru methods (count, exists, etc. → toBase())
  5. forwardCallTo → Query\Builder; return $this

Relation::__call():
  1. macros  ← checked first
  2. forwardDecoratedCallTo → Eloquent\Builder

Collection::__call():
  1. macros  ← only option (no forwarding)
```

**Example:**
```php
// Registration (typically in a ServiceProvider::boot())
Builder::macro('active', function () {
    /** @var Builder $this, bound by Closure::bindTo */
    return $this->where('active', true);
});

// Usage
User::query()->active();  // works via __call → macro lookup
```

**Psalm challenge:** Macros are registered at runtime, so Psalm cannot see them from source alone.

**Plugin handler:** `MacroHandler` (with `MacroRegistry`), registered unconditionally. During
`AfterCodebasePopulated` it reads the booted app's `Macroable::$macros` registries via PHP reflection
(macros registered in ServiceProviders are populated by then) and injects each macro as a synthesized
pseudo-method into `ClassLikeStorage::$pseudo_methods` **and** `$pseudo_static_methods`, the same
storage shape Psalm uses for `@method` annotations, so both `$instance->macroName()` and
`Class::macroName()` resolve. It propagates macros to subclasses (walking `parent_classes`) and to
facades that proxy to the Macroable owner (via `FacadeMapProvider`, including manager-forwarding
facades like `Auth`/`Cache`/`Session`/`Storage`/`Mail`/`DB`/`Schema`). Closure param/return types are recovered from
Psalm's own scanned `FunctionLikeStorage` when the closure's file is analysed (docblock-aware); a
`: static` native return type narrows to the calling instance.

Known limitations (see `MacroHandler`'s docblock for the full list): only macros registered at boot
time are visible (conditional macros and unbooted providers are not); Eloquent Builder's per-instance
`$localMacros` are unreachable by reflection; macros on a package's own provider are invisible under
the Testbench fallback (no `bootstrap/app.php`); vendor closures outside `<projectFiles>` fall back
to `mixed` signatures.

Through a relation, a Relation, Eloquent Builder or `Query\Builder` macro is typed by
`MethodForwardingHandler` first (section 1, "Macros called through a relation").


### 7. Container `make()` / `app()` resolution

**Class:** `Illuminate\Container\Container`

```php
// Not __call, but worth documenting because the plugin provides type narrowing

app('auth')      // → resolves to AuthManager via container bindings
resolve(Foo::class) // → resolves to Foo
app()->make(Bar::class) // → resolves to Bar
app($flag ? 'cache' : 'db') // → CacheManager|DatabaseManager (every literal must resolve, else mixed)
```

**Plugin handler:** `ContainerHandler` (implements `FunctionReturnTypeProviderInterface` + `MethodReturnTypeProviderInterface`). It resolves bindings from the live container of the real Laravel app booted at plugin init, and narrows to an object's class only when Psalm has its storage; otherwise it falls back like an unbound abstract. `ContainerResolver::queueBoundClassesForScanning()` runs once at the end of plugin init: it instantiates every binding except dev tooling (laravel/boost, #2240) and queues the resolved classes for Psalm scanning (`store_failure: false`), so resolved types are known before analysis, then discards those resolutions because a later binding's closure can rebind an abstract it already resolved. See [the eager-queue decision](decisions.md#why-container-bound-classes-are-queued-eagerly-at-plugin-init) for why this is a plugin-init step and not a scan hook.


## Summary: The Forwarding Chain

```
Facade::__callStatic
  └─ resolves service from Container
      └─ Service->method()

Model::__callStatic
  └─ #[Scope] attribute? → static::query()->method()
  └─ (new static)->method()
      └─ Model::__call
          └─ increment/decrement?
          └─ relation resolver?
          └─ through{Relation}? → PendingHasThroughRelationship
          └─ forwardCallTo → Eloquent\Builder
              └─ Eloquent\Builder::__call
                  └─ local/global macro?
                  └─ scope? → Model::scope{Method}() or #[Scope] method
                  └─ passthru? → toBase()->method()
                  └─ forwardCallTo → Query\Builder; return $this
                      └─ Query\Builder::__call
                          └─ macro? (Macroable trait)
                          └─ dynamicWhere? (e.g., whereNameAndEmail())
                          └─ throw BadMethodCallException

Relation::__call
  └─ macro? → execute Closure bound to $this
  └─ forwardDecoratedCallTo → Eloquent\Builder
      └─ (same Eloquent\Builder::__call chain as above)

Macroable::__call (Collection, Str, Request, etc.)
  └─ macro? → execute Closure bound to $this
  └─ throw BadMethodCallException
```

## `forwardDecoratedCallTo` vs `forwardCallTo`

Both are in the `ForwardsCalls` trait. The critical difference:

| Method                    | Returns `$this` when proxy returns itself?                    | Used by                                                    |
|---------------------------|---------------------------------------------------------------|------------------------------------------------------------|
| `forwardCallTo`           | No, returns raw result                                        | Model::__call (returns result as-is), Eloquent\Builder (discards result, returns `$this` manually) |
| `forwardDecoratedCallTo`  | **Yes**, swaps proxy's `$this` for caller's `$this`          | Relation                                                   |

Note: Eloquent\Builder uses `forwardCallTo` but discards the return value and unconditionally returns `$this`. Relation uses `forwardDecoratedCallTo` which does the `$result === $object ? $this : $result` swap. Both achieve the same effect (fluent chain returns the caller) but through different mechanisms.

## Psalm's Type Resolution: Priority & Phases

Understanding how Psalm resolves types is critical for plugin development. There are two distinct questions: **where is the method found?** and **what type is returned?**

### Phase 1: Scanning (building ClassLikeStorage)

Psalm scans all files and builds `ClassLikeStorage` for each class. Multiple sources contribute type information, and later sources **override** earlier ones:

```
Priority (lowest → highest, last wins):

1. Native PHP types:   from actual method signatures: function foo(): string
2. PHPDoc types:       @param, @return, @var override native types
                              For @return: @psalm-return > @phpstan-return > @return (explicit priority chain)
                              For @param: all three sources merged by byte offset, not prioritized
3. Stub files:         MERGE into existing storage, overwriting matching methods
```

During scanning, `@mixin` annotations are just **recorded as metadata**, they are not resolved yet. Stubs merge into the existing `ClassLikeStorage`, methods declared in a stub overwrite matching methods from the vendor scan, but methods NOT in the stub survive from the original scan.

**Example:**
```php
// In Laravel source (scanned):
public function where($column, $operator = null, $value = null, $boolean = 'and')
// Native return type: none. PHPDoc: none useful.

// In our stub (loaded after scanning):
/** @return self<TModel> */
public function where($column, $operator = null, $value = null, $boolean = 'and') {}
// Stub type wins → return type is self<TModel>
```

### Phase 2, analysis: Method Resolution (where is the method found?)

When Psalm encounters `$obj->method()` during analysis, it follows PHP's own method resolution logic (own → parent → trait → `__call`), with `@mixin` inserted as a Psalm-specific step before `__call`. **First match wins:**

```
1. declaring_method_ids lookup (single flat map)
   - After scanning/population, own methods, inherited methods, and trait methods
     are all merged into one map (declaring_method_ids on ClassLikeStorage)
   - This mirrors PHP's flattening: traits are inlined, parent methods are inherited
   - Stubs merge into this same map

2. MethodExistenceProvider (plugin handler)
   - Fires between declaring_method_ids and @mixin resolution
   - Allows plugins to declare methods "exist" without them being in storage

3. @mixin classes
   - If method not found in steps 1-2, Psalm checks @mixin targets
   - The method is resolved AS IF it were on the mixin class
   - MethodReturnTypeProvider fires for the RECEIVER class first (the pre-mixin class),
     then for the mixin or declaring class (see Return Type Resolution below)
   - Psalm has two mutually exclusive mixin paths (connected by elseif):
     a. Templated mixins (@mixin T), checked first. Has two inner guards:
        - isSingle(): rejects union types (e.g., A|B)
        - instanceof TNamedObject: rejects non-object types (e.g., unresolved mixed)
        If either guard fails, neither path produces a result (no fallback to b)
     b. Named mixins (@mixin ConcreteClass), checked only when the templated path's
        outer guard fails (templatedMixins is empty, or LHS is not TGenericObject,
        or template_types is empty)
     For instance calls: a class with both will only enter path (a)
   - Instance vs static differs: static calls use namedMixins as the entry guard
     (ignoring templatedMixins for triggering), but once inside, build a union from
     both templatedMixins and namedMixins. Instance calls use the mutually exclusive
     if/elseif structure described above, only one path executes per call.
   - Mixin resolution is transitive in Psalm 7 (MixinLookup): the mixins of a
     mixin are looked up right after it, first match wins. Relation → @mixin Builder
     → @mixin Query\Builder reaches a Query\Builder method that the Eloquent\Builder
     stub does not re-declare (`$relation->getColumns()` is `list<string>`), and a
     Query\Builder macro's pseudo-method. The Eloquent\Builder::$passthru methods
     (exists, toSql, insert, raw, ...) are re-declared on
     stubs/common/Database/Eloquent/Builder.phpstub with the Query\Builder return
     types and taint sinks (#1734).
   - Provider order through `@mixin` in Psalm 7, two separate paths:
     - A REAL method of a mixin: the RECEIVER's provider first
       (MethodCallReturnTypeFetcher::getReturnTypeOfProvider(), the pre-mixin method
       id), then the mixin's or declaring class's provider. A relation call reaches
       MethodForwardingHandler as Path 2 (the relation class) first, and Path 1
       (Builder) only when Path 2 declines.
     - A `@method` of a mixin (a macro's pseudo-method), on a class receiver: the
       RECEIVER's provider only (MissingMethodCallHandler::handleMagicMethod()), then
       Psalm types the pseudo-method. A macro called through a relation reaches
       Path 2 only, never Path 1. (A class's own or inherited `@method` also reaches
       its declaring class's provider, step 4b; a mixin's does not.)

4. __call / __callStatic (three-step process, not just a type lookup)
   a. Psalm first fires MethodReturnTypeProvider with the ORIGINAL method_id
      (e.g., `HasMany::where`), giving handlers a chance to intercept
   b. Then checks pseudo_methods (@method annotations). When the receiver's
      provider declined, Psalm asks the provider of the class, interface or trait
      declaring the `@method` (getFqClasslikeName() is the declaring class,
      getCalledFqClasslikeName() the called class), as for an inherited real
      method, and also for `parent::` / `Ancestor::` calls of an instance
      `@method` from an instance method (vimeo/psalm#17681). A mixin's `@method`
      and a class without `__call` / `__callStatic` get no such fallback. The static
      pseudo-methods the plugin injects for macros (`MacroHandler::injectPseudoMethod()`)
      record their declaring class too, since Psalm takes the declaring class of a
      static pseudo-method only from that id, so a `parent::` call reaches the macro
      owner's provider.
   c. Then re-dispatches as an actual __call(name, args) method call
      - For __callStatic: provider fires with original method_id (not __callstatic)
      - For __call: re-dispatches through __call as a real method call
   Each step is an opportunity for providers to fire and return a type.
```

**Why stubs declare fluent methods on Relation:** Without stubs, `$hasMany->where()` would not
be found in declaring_method_ids (step 1), so Psalm would resolve it via `@mixin Builder` (step 3).
The call would be dispatched as `Builder::where()`, returning `Builder`, losing the `HasMany` type.
This is a fundamental mismatch: at runtime `Relation::__call` returns `$this` (the Relation), but
`@mixin` tells Psalm to resolve the method on Builder, which knows nothing about Relations.
The plugin solves this by declaring fluent methods directly on Relation (via stubs), so they appear
in declaring_method_ids and are found at step 1 before mixin resolution.
The same pattern affects any class that uses `@mixin` to expose fluent methods from a delegate.

### Phase 2, analysis: Return Type Resolution (what type is returned?)

Once the method is found, Psalm determines its return type. **First non-null wins:**

```
1. Plugin handlers (MethodReturnTypeProvider)
   - Registered for specific classes via getClassLikeNames()
   - If the handler returns a Union, that's the final type
   - If it returns null, fall through to step 2
   - CRITICAL: Provider dispatch has two lookup steps:
     a. First tries the calling class (e.g., User when calling User::find())
     b. Then tries the declaring class (e.g., Model where find() is defined)
     For the @mixin case, Psalm 7 first asks the provider of the ORIGINAL (pre-mixin)
     class (e.g., Relation). For a real mixin method it then asks the mixin target
     (e.g., Builder) or the declaring class; for a mixin's `@method` it types the
     pseudo-method instead. See the two paths under "Method Resolution", step 3.
     Note: $event->getCalledFqClasslikeName() returns null in step a for ALL
     dispatch (not just mixin). In step b, getCalledFqClasslikeName() returns
     the calling class (e.g., User), while getFqClasslikeName() returns the
     declaring class (e.g., Model). The original pre-mixin class is unrecoverable.

2. @method annotations (pseudo_methods)
   - Checked inside Methods::getMethodReturnType(), after providers return null
   - Separate from the __call fallback path: these fire for found methods too

3. Stored return type (from scanning phase)
   - This is the merged result of: stub > phpdoc > native (from Phase 1)
   - Template types are resolved at this point

4. Inferred return type
   - If no declared type, Psalm analyzes the method body
   - Not applicable to stubs (no body to analyze)
```

**Example:** `$post->comments()->where('approved', true)` where `comments()` returns `HasMany<Comment, Post>`:

```php
// Method Resolution: found in Relation's declaring_method_ids (via stub), not via @mixin
// Return Type Resolution: MethodReturnTypeProvider fires for Relation class
//   → MethodForwardingHandler checks: does Builder::where() return Builder/static?
//   → Yes → returns HasMany<Comment, Post> (the concrete relation type)
// Result: HasMany<Comment, Post>
```

### Phase 2, analysis: Property Resolution

Properties follow a similar but simpler order:

```
0. PropertyExistenceProvider (plugin handler)
   - Fires BEFORE the declared property check
   - Can completely override whether Psalm considers a property to exist

1. Declared properties (declaring_property_ids: includes own + inherited)
   - Native PHP properties, stub-added properties, inherited from parents
   - PropertyTypeProvider can override the type

2. @mixin class properties

3. __get path:
   a. @property annotations (pseudo_property_get_types / pseudo_property_set_types)
      - NOT in declaring_property_ids: resolved inside the __get handling block
   b. Actual __get dispatch
      - Returns mixed unless overridden by a plugin handler
```

### Where Each Plugin Mechanism Sits

```mermaid
flowchart TD
    subgraph scanning["SCANNING PHASE: last wins"]
        direction TB
        src["Source files<br/><i>native + PHPDoc types</i>"]
        stubs["Stub files<br/><i>merge into storage, overwriting matching methods</i>"]
        storage[("ClassLikeStorage<br/>all declared members")]

        src --> storage
        stubs --> storage
        stubs -. "AfterClassLikeVisit fires per-class<br/><i>during both source and stub scanning</i><br/>removes pseudo static methods,<br/>adds issue suppressions" .-> storage
    end

    subgraph analysis["ANALYSIS PHASE: first non-null wins"]
        direction TB

        subgraph method["Method call: $obj->foo()"]
            direction TB
            m1["Find method<br/><i>declaring_method_ids →<br/>MethodExistenceProvider →<br/>@mixin → __call<br/>first match wins</i>"]
            m0["MethodParamsProvider<br/><i>override parameter types</i>"]
            m2["MethodReturnTypeProvider<br/><i>plugin handlers</i>"]
            m3["Stored return type<br/><i>stub > PHPDoc > native</i>"]
            m4["Body inference"]

            m1 --> m0 --> m2 --> m3 --> m4
        end

        subgraph func["Function call: foo()"]
            direction TB
            f0["FunctionParamsProvider /<br/>DynamicFunctionStorageProvider"]
            f1["FunctionReturnTypeProvider<br/><i>plugin handlers</i>"]
            f2["Stored return type"]

            f0 --> f1 --> f2
        end

        subgraph prop["Property access: $obj->bar"]
            direction TB
            p1["Find property<br/><i>own → parent → @mixin → __get<br/>first match wins</i>"]
            p2["PropertyTypeProvider<br/><i>plugin handlers</i>"]
            p3["Stored property type"]

            p1 --> p2 --> p3
        end

        subgraph hooks["Cross-cutting hooks"]
            direction LR
            h1["SuppressHandler<br/><i>suppress issues</i>"]
            h2["Custom issues<br/><i>e.g. NoEnvOutsideConfig</i>"]
            h3["Context modification"]
        end
    end

    subgraph population["AFTER CODEBASE POPULATED"]
        direction TB
        acp["AfterCodebasePopulated<br/><i>ModelRegistrationHandler:<br/>discovers all Model subclasses,<br/>registers per-model closures for<br/>property/method handlers</i>"]
    end

    scanning --> population --> analysis

    style scanning fill:#1a1a2e,stroke:#e94560,color:#eee
    style population fill:#1a1a2e,stroke:#e94560,color:#eee
    style analysis fill:#1a1a2e,stroke:#0f3460,color:#eee
    style method fill:#16213e,stroke:#0f3460,color:#eee
    style func fill:#16213e,stroke:#0f3460,color:#eee
    style prop fill:#16213e,stroke:#0f3460,color:#eee
    style hooks fill:#16213e,stroke:#533483,color:#eee
    style storage fill:#0f3460,stroke:#e94560,color:#eee
```

### Common Pitfalls for Plugin Development

**1. `@mixin` decides the method, not just the type**
If a method is found via `@mixin`, Psalm 7 asks the receiver class's `MethodReturnTypeProvider` first, then the **mixin target class**'s. A provider answer wins, but when every provider declines the type is the mixin method's (`Builder::where()` returns `Builder`, not the relation), and the arguments are checked against the mixin method.

**Fix:** Declare the method directly on the class (via stub) so it's found at step 1/2 before the mixin, or answer in the receiver's provider.

**2. Stub return type vs handler return type**
If your handler returns `null` (decline), Psalm uses the stub's declared return type. This is intentional, handlers can selectively override only some calls.

**3. `$this` vs `static` vs `self` in stubs**
- `@return $this` / `@return static`: identical in Psalm 7. Both resolve to the concrete class of the instance (e.g., `HasMany` when called on `HasMany`). Preserves template params. `TypeExpander` handles both in the same code path.
- `@return self`: always the declaring class (e.g., `Relation`), not the subclass.

For fluent methods on Relation, `@return $this` is correct because it resolves to the concrete relation subclass.

**4. Handler fires but template params are empty**
`$event->getTemplateTypeParameters()` can return `null` if Psalm hasn't resolved the generic types yet (e.g., the relation was declared without `@psalm-return HasMany<Comment, Post>`). Always null-check and bail gracefully.

**5. Scanning vs analysis timing**
Handlers that modify `ClassLikeStorage` (adding properties, methods) must run during **scanning** (`AfterClassLikeVisit`). Handlers that override return types run during **analysis** (`MethodReturnTypeProvider`). Mixing these up causes "property/method not found" errors because analysis runs after scanning is complete.

**6. `@psalm-seal-methods` blocks `__call` re-dispatch**
If a stub adds `@psalm-seal-methods` to a class, Psalm blocks the final `__call` re-dispatch step
(step 4c in method resolution). MethodReturnTypeProvider and @method annotations still fire, but
the `__call` forwarding chain is broken. This silently prevents method forwarding for Model, Builder,
Relation, and Collection. Never add this annotation to classes that rely on `__call` forwarding.

**7. When to use stubs vs handlers vs both**

| Use case | Mechanism | Why |
|----------|-----------|-----|
| Fixed type signature (e.g., `where()` returns `$this`) | **Stub** | Simple, declarative, no code needed |
| Dynamic type depending on arguments (e.g., `app('auth')` → `AuthManager`) | **Handler** | Need runtime logic to inspect args |
| Method must exist for Psalm to find it + dynamic return type | **Both** | Stub makes method visible; handler overrides return type |
| Method doesn't exist on the class at all (virtual) | **AfterClassLikeVisit** | Inject into ClassLikeStorage at scan time |
| Suppress known false positives | **AfterClassLikeVisit** | Modify storage suppression lists |

The Relation pattern uses **both**: stubs declare fluent methods so Psalm finds them before `@mixin`,
then `MethodForwardingHandler` overrides the return type to the concrete relation subclass with
template parameters. If the stub's `@return $this` were sufficient alone, no handler would be needed , 
but the handler ensures template params propagate correctly.

## Implications for Static Analysis

| Pattern                    | Psalm mechanism                                              | Known limitations                                                    |
|----------------------------|--------------------------------------------------------------|----------------------------------------------------------------------|
| Relation → Builder fluent  | Relation stubs + `MethodForwardingHandler` + related custom-builder storage resolution | Instance-local builder macros that have no static metadata remain unresolved |
| Builder → Query\Builder    | `@mixin Query\Builder` on Eloquent\Builder                   | `$passthru` re-declared on Eloquent\Builder for relations (#1734)    |
| Facade → Service           | Generated `class_alias()` alias stubs                        | Taint annotations lost through `__callStatic`                        |
| Model → Builder static     | `ModelMethodHandler`                                         | Scopes need `@mixin` or scope handler                                |
| Model scopes               | `BuilderScopeHandler`                                        | Resolves scope calls on Builder to model scope methods               |
| Custom collections         | `CustomCollectionHandler`                                    | Narrows `Builder::get()`, `findMany()`, `Model::all()` return types  |
| Model attributes           | Virtual properties from `@property` / migrations             | Requires schema analysis or annotations                              |
| `Fluent` dynamic setters   | `Fluent` stub re-declares `__call`; the class is not sealed, so Psalm types the call through `__call` (`$this`); `FluentDescendantUnsealHandler` unseals untagged descendants | Static `Fluent::undeclared()` (and on an untagged descendant) is not reported; a wrong value names `__call`; a subclass rescanned by the language server is reported until restart |
| Macros                     | `MacroHandler` (runtime reflection → pseudo-methods)         | Boot-time registrations only; Builder `$localMacros` not covered     |
| Macros through a relation  | `MethodForwardingHandler` (bound macro declaring its host → receiver) | A macro declared `Builder` that returns another builder is typed as the relation; untyped macros keep `mixed` |
| Factory `has*` / `for*`    | `FactoryRelationMethodProvider` (return-type + params pair)  | Needs one bound model and a proven relation; any relation kind passes |
| `RedirectResponse` `with*` | `RedirectWithMethodProvider` (return-type + params pair); `RedeclaredClassSealHandler` seals other names | Named arguments accepted; a first-class callable `withFoo(...)` is reported as an `UndefinedMagicMethod` |
| Container resolution       | `ContainerHandler`                                           | Only known bindings are narrowed                                     |
