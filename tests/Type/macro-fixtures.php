<?php

declare(strict_types=1);

/**
 * Loaded via the `autoloader` attribute in psalm.xml and psalm-with-optin-custom-issues.xml. Registers macros on the
 * test fixture class at runtime so they appear in `Macroable::$macros` by the
 * time the plugin's `AfterCodebasePopulated` handler reads it.
 *
 * The fixture class itself lives in `macro-fixtures-class.phpstub` (loaded as a
 * stub) so Psalm's normal type analysis sees it without parsing the runtime
 * macro registration calls below.
 *
 * Stands in for what a real Laravel app would do via
 * `App\Providers\AppServiceProvider::boot()`.
 *
 * Macros are registered on a dedicated fixture class rather than on framework
 * classes like `Stringable` because the `autoloader` attribute force-loads any
 * referenced class ahead of Psalm's normal scan order, which alters Psalm's
 * argument-count diagnostics for unrelated framework methods (observed
 * regression against `Stringable::trim`/`ltrim`/`rtrim`).
 */

require_once __DIR__ . '/macro-fixtures-class.phpstub';

// Issue #991 — the AST-scan fallback path requires a closure registered from a
// file Psalm does NOT scan. We deliberately keep `macro-fixtures-vendor-style.php`
// out of `<projectFiles>`, `<stubs>`, and the `autoloader` attribute; PHP still
// executes it because this autoloader `require_once`s it at boot, so reflection
// finds the closure, but Psalm's `file_storage_provider->has()` returns false.
// That gap is what {@see \Psalm\LaravelPlugin\Internal\Ast\CachedClosureTypeFactory::fromClosureObject()}
// closes by parsing the file with `nikic/php-parser` on demand.
require_once __DIR__ . '/macro-fixtures-vendor-style.php';

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Tests\Psalm\LaravelPlugin\Type\Fixtures\MacroFixtureBag;

MacroFixtureBag::macro('shoutTest', static fn(): string => 'OK');
MacroFixtureBag::macro('countCharsTest', static fn(string $needle): int => 0);

// Locks in coverage for issue #899 idea #1: docblock-aware closure type extraction.
// The closure has NO native return type but a `@return non-empty-string` docblock,
// and `@param positive-int $count` narrows what reflection's plain `int` would surface.
// Reflection cannot see the docblock at all — only Psalm's pre-scanned
// {@see \Psalm\Storage\FunctionLikeStorage} carries the parsed `@param` / `@return`
// Union types. `MacroRegistry::recoverClosureStorage()` looks them up by file + line
// and `MacroRegistry::buildDefinitionFromStorage()` copies the docblock Unions into
// the pseudo-method's params and return type.
//
// Without docblock recovery, the registered macro would surface as `function (int): mixed`
// because the closure declares no native return type. With recovery, it surfaces as
// `function (positive-int): non-empty-string`.
MacroFixtureBag::macro(
    'docblockReturnTest',
    /**
     * @param positive-int $count
     * @return non-empty-string
     */
    static function (int $count): string {
        return \str_repeat('x', $count);
    },
);

// Generic return-type recovery — the closure's `@return Collection<int, string>`
// docblock cannot be expressed natively (PHP has no generics), so reflection sees
// `Collection` at best and `mixed` at worst. The plugin lifts the full generic
// shape from Psalm's storage so chained calls retain `Collection<int, string>`
// rather than degrading to `mixed` or the raw class.
MacroFixtureBag::macro(
    'docblockGenericTest',
    /**
     * @return Collection<int, string>
     */
    static function (): \Illuminate\Support\Collection {
        return new Collection(['a', 'b']);
    },
);

// Fluent macro returning `static` — locks in issue #899 §C signal 1
// (fluent return narrowing). Macroable rebinds the closure to the calling
// instance via `bindTo($this, static::class)`, so `static` resolves to the
// caller's runtime class. Psalm's pseudo-method dispatch expands a
// `TNamedObject('static')` in the return type against the lhs caller, so the
// registry must preserve the literal `static` token rather than flattening
// it to the declaring-class FQCN.
//
// Use a non-`static` closure so `Macroable::__call` can `bindTo($this, ...)`
// successfully — a `static fn(): static => $this` closure can't rebind to a
// non-null `$this` (PHP raises a warning, `bindTo` returns null), forcing the
// `bindTo(null, static::class)` fallback. The current shape avoids that
// detour while still exercising the `: static` return-type expansion.
MacroFixtureBag::macro(
    'fluentTest',
    function (): static {
        /** @var static $this */
        return $this;
    },
);

// Locks in coverage for the issue #648 motivating case: a Builder macro
// registered at runtime should resolve when reached through the typed
// `Customer::query()->testBuilderMacro()` path. Builder is a Macroable owner,
// so its pseudo-methods land on Builder itself and any Builder<TModel> call
// site dispatches to them normally.
Builder::macro('testBuilderMacro', static fn(): string => 'builder macro OK');

// Locks in coverage for issue #899 idea #5 (facade-class macro propagation).
// Each registration targets a Macroable backing class of a Laravel facade —
// the call-site shape Laravel docs encourage:
//
//   Route::macro('foo', fn() => ...) ->    Router            (spatie-dashboard)
//   Http::macro('foo', fn() => ...)  ->    Http\Client\Factory (monica)
//   Response::macro('foo', fn() => ...) -> Routing\ResponseFactory (docs example)
//   Vite::macro('foo', fn() => ...)  ->    Foundation\Vite   (docs example)
//
// The macros land on the Macroable owner's `$macros` storage at registration
// time; the plugin then propagates them onto every facade class that resolves
// to the owner via `FacadeMapProvider`. The closures are never executed at
// type-check time, so the bodies are degenerate (only the param and return
// types matter for analysis).
\Illuminate\Routing\Router::macro(
    'testRouterFacadeMacro',
    static fn(string $name): string => $name,
);
\Illuminate\Http\Client\Factory::macro(
    'testHttpFacadeMacro',
    static fn(string $url): int => 200,
);
\Illuminate\Routing\ResponseFactory::macro(
    'testResponseFacadeMacro',
    static fn(string $value): string => $value,
);
\Illuminate\Foundation\Vite::macro(
    'testViteFacadeMacro',
    static fn(string $asset): string => "resources/images/{$asset}",
);

// Locks in coverage for issue #899 idea #4 (multi-target facade dispatch). Each
// registration targets a Macroable per-store concrete reached only through a
// non-Macroable manager's `__call` forwarding:
//
//   Auth::macro(...)    -> AuthManager::__call -> SessionGuard / RequestGuard / TokenGuard
//   Cache::macro(...)   -> CacheManager::__call -> Repository
//   Session::macro(...) -> SessionManager extends Manager::__call -> Store
//   Storage::macro(...) -> FilesystemManager::__call -> FilesystemAdapter
//   Mail::macro(...)    -> MailManager::__call -> Mailer
//
// The macros land on the concrete's `$macros` storage at registration time; the
// plugin's `FacadeMapProvider::MULTI_TARGET_FACADES` edge set links each
// concrete back to the facade so the existing propagation pass injects the
// macro pseudo-methods on the facade class itself.
\Illuminate\Auth\SessionGuard::macro(
    'testAuthSessionGuardMacro',
    static fn(string $token): string => $token,
);
\Illuminate\Auth\RequestGuard::macro(
    'testAuthRequestGuardMacro',
    static fn(string $name): int => \strlen($name),
);
\Illuminate\Auth\TokenGuard::macro(
    'testAuthTokenGuardMacro',
    static fn(string $token): bool => $token !== '',
);
\Illuminate\Cache\Repository::macro(
    'testCacheFacadeMacro',
    static fn(string $key): string => "cached:{$key}",
);
\Illuminate\Session\Store::macro(
    'testSessionFacadeMacro',
    static fn(string $key): bool => $key !== '',
);
\Illuminate\Filesystem\FilesystemAdapter::macro(
    'testStorageFacadeMacro',
    static fn(string $path): int => \strlen($path),
);
\Illuminate\Mail\Mailer::macro(
    'testMailFacadeMacro',
    static fn(string $to): string => "queued:{$to}",
);

// `DB::myMacro()` runs on the default Connection through `DatabaseManager::__call`; `Schema::myMacro()` runs on the
// driver builder, whose `$macros` store is declared on the shared `Schema\Builder` (#2269).
\Illuminate\Database\Connection::macro(
    'testDbConnectionFacadeMacro',
    static fn(string $table): int => \strlen($table),
);
\Illuminate\Database\Schema\Builder::macro(
    'testSchemaFacadeMacro',
    static fn(string $table): bool => $table !== '',
);
// Single-target facades sealed in #2233: the root class itself is Macroable, so these lock in that the seal
// keeps resolving registered macros.
\Illuminate\Events\Dispatcher::macro(
    'testEventFacadeMacro',
    static fn(string $name): string => $name,
);
\Illuminate\Foundation\Application::macro(
    'testAppFacadeMacro',
    static fn(string $name): int => \strlen($name),
);

// Process\Factory and TestComponent forward unknown calls through a stub `@mixin` and are re-sealed by
// RedeclaredClassSealHandler: a registered macro must still resolve (ProcessFactoryForwardingTest.phpt,
// TestComponentTest.phpt).
\Illuminate\Process\Factory::macro(
    'testProcessFactoryMacro',
    static fn(string $command): int => \strlen($command),
);
\Illuminate\Testing\TestComponent::macro(
    'testTestComponentMacro',
    static fn(string $text): bool => $text !== '',
);

// laravel/ai is optional (not a root dependency): its stubs seal Tools\Request, so a registered macro
// must still resolve (PromptInjection/ToolRequestSealedMethods.phpt).
if (\class_exists(\Laravel\Ai\Tools\Request::class)) {
    \Laravel\Ai\Tools\Request::macro(
        'testToolRequestMacro',
        static fn(string $key): bool => $key !== '',
    );
}

// Morph-map alias for RelationCallbackParamsHandler (#1676): `whereHasMorph('reportable', ['damaged-vehicle'], ...)`
// must resolve the alias to the model exactly as Laravel's `Relation::getMorphedModel()` does at runtime.
// Registered as a plain string, so nothing is loaded ahead of Psalm's scan order.
\Illuminate\Database\Eloquent\Relations\Relation::morphMap(['damaged-vehicle' => 'App\Models\Vehicle']);

// A morph-map KEY that is itself a class name: Laravel resolves every `$types` entry through the map, so
// `whereHasMorph(..., [Secret::class])` runs against Receipt, never Secret.
\Illuminate\Database\Eloquent\Relations\Relation::morphMap(['App\Models\Secret' => 'App\Models\Receipt']);

// A boot-time Factory macro named like a relation forwarder (#2215): Laravel's `__call` serves the macro first,
// so `FactoryRelationMethodProvider` must leave it to `MacroHandler` (FactoryRelationMagicMethodDeclineTest.phpt).
\Illuminate\Database\Eloquent\Factories\Factory::macro(
    'hasMacroCollision',
    static fn(string $label): int => \strlen($label),
);

// Macros reached through a relation (tests/Type/tests/Macros/RelationMacro*.phpt). `Relation::__call()` runs a
// Relation macro as is; anything else goes to the wrapped Eloquent builder, whose `__call()` runs a global Builder
// macro, then a scope, and forwards the rest to the base query, discarding the result. The macros without a native
// return type live in macro-fixtures-vendor-style.php, which Rector leaves alone.
Builder::macro('fluentBuilderMacro', function (string $column): Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this->latest($column);
});
Builder::macro('staticBuilderMacro', function (string $column): static {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this->latest($column);
});
Builder::macro('newBuilderMacro', function (): Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this->getModel()->newQuery();
});
Builder::macro('nullableBuilderMacro', function (bool $apply): ?Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $apply ? $this : null;
});
// Named like a dynamic where: the call must still be checked against the macro's own parameters.
Builder::macro('whereFluentBuilderMacro', function (string $column): Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this->latest($column);
});
// `VehicleBuilder::countByMake()` is a real method: PHP calls it before `Builder::__call()` looks for a macro.
Builder::macro('countByMake', static fn(): string => 'shadowed by the custom builder method');
// `Customer::scopeOfNames()` shares the name and the parameters: `Builder::__call()` runs a global macro before a scope.
Builder::macro('ofNames', static fn(string ...$names): int => \count($names));
// Unbound: Laravel binds `$this` only for a non-static Closure, so these cannot return the object they run on.
Builder::macro('unboundStaticBuilderMacro', static fn(): Builder => \App\Models\Vehicle::query());
Builder::macro('unboundArrayBuilderMacro', [\Tests\Psalm\LaravelPlugin\Type\Fixtures\RelationMacroCallables::class, 'builder']);
\Illuminate\Database\Eloquent\Relations\Relation::macro(
    'unboundStaticRelationMacro',
    static fn(): \Illuminate\Database\Eloquent\Relations\Relation => (new \App\Models\Vehicle())->customer(),
);
\Illuminate\Database\Eloquent\Relations\Relation::macro(
    'unboundInvokableRelationMacro',
    new \Tests\Psalm\LaravelPlugin\Type\Fixtures\RelationMacroCallables(),
);

\Illuminate\Database\Eloquent\Relations\Relation::macro(
    'fluentRelationMacro',
    function (string $column): \Illuminate\Database\Eloquent\Relations\Relation {
        /** @var \Illuminate\Database\Eloquent\Relations\Relation<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, mixed> $this */
        return $this->latest($column);
    },
);
\Illuminate\Database\Eloquent\Relations\Relation::macro('staticRelationMacro', function (string $column): static {
    /** @var \Illuminate\Database\Eloquent\Relations\Relation<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, mixed> $this */
    return $this->latest($column);
});
\Illuminate\Database\Eloquent\Relations\Relation::macro('queryRelationMacro', function (): Builder {
    /** @var \Illuminate\Database\Eloquent\Relations\Relation<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, mixed> $this */
    return $this->getQuery();
});
\Illuminate\Database\Eloquent\Relations\Relation::macro(
    'hasManyRelationMacro',
    function (): \Illuminate\Database\Eloquent\Relations\HasMany {
        /** @var \Illuminate\Database\Eloquent\Relations\HasMany<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model> $this */
        return $this;
    },
);
\Illuminate\Database\Eloquent\Relations\Relation::macro('countRelationMacro', static fn(): int => 1);
// `WorkOrder::scopeByStatus()` shares the name: `Relation::__call()` finds the macro before it forwards to the builder.
\Illuminate\Database\Eloquent\Relations\Relation::macro('byStatus', static fn(string $status): int => \strlen($status));

\Illuminate\Database\Query\Builder::macro(
    'fluentQueryMacro',
    function (string $column): \Illuminate\Database\Query\Builder {
        /** @var \Illuminate\Database\Query\Builder $this */
        return $this->orderBy($column);
    },
);
\Illuminate\Database\Query\Builder::macro('countQueryMacro', static fn(): int => 1);
// The exception propagates: `forwardCallTo()` rewrites only undefined-method errors.
\Illuminate\Database\Query\Builder::macro('neverQueryMacro', static function (): never {
    throw new \RuntimeException('Registered as a macro for its signature only.');
});
// `Eloquent\Builder::getModel()` is a real method: PHP calls it, so through a relation this macro never runs.
\Illuminate\Database\Query\Builder::macro('getModel', static fn(): int => 1);
// `AppointmentBuilder::inThePast()` is a real method, but `Relation::__call()` finds the macro first.
\Illuminate\Database\Eloquent\Relations\Relation::macro('inThePast', static fn(): int => 1);
// On both hosts: through a relation the Relation macro runs, the Builder macro never does.
Builder::macro('relationOverBuilderMacro', function (): Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this;
});
\Illuminate\Database\Eloquent\Relations\Relation::macro('relationOverBuilderMacro', static fn(): int => 1);

// The same name on both hosts (larastan/larastan#2657): through a relation the Relation macro runs.
Builder::macro('latestFirst', function (string $column): Builder {
    /** @var Builder<\Illuminate\Database\Eloquent\Model> $this */
    return $this->orderBy($column, 'desc');
});
\Illuminate\Database\Eloquent\Relations\Relation::macro(
    'latestFirst',
    function (string $column): \Illuminate\Database\Eloquent\Relations\Relation {
        /** @var \Illuminate\Database\Eloquent\Relations\Relation<\Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, mixed> $this */
        return $this->orderBy($column, 'desc');
    },
);

// A boot-time Fluent macro: Laravel's `Fluent::__call()` serves a macro first, so the macro keeps its own return
// type on the class and on subclasses (Support/FluentDynamicCallTest.phpt).
\Illuminate\Support\Fluent::macro(
    'fixtureFluentMacro',
    static fn(string $label): int => \strlen($label),
);

// Boot-time RedirectResponse macros, one named like a dynamic `with{Key}()`: Laravel's `__call` serves a macro first,
// so `RedirectWithMethodProvider` must leave both to `MacroHandler` (Http/RedirectResponseDynamicWithTest.phpt).
\Illuminate\Http\RedirectResponse::macro(
    'withFixtureMacro',
    static fn(string $label): int => \strlen($label),
);
\Illuminate\Http\RedirectResponse::macro(
    'fixtureRedirectMacro',
    static fn(string $label): int => \strlen($label),
);

// Relations registered with `Model::resolveRelationUsing()` for UndefinedModelRelationResolverTest.phpt (#2487).
// The second one sits on a final subclass only: a receiver typed as its parent may be that subclass at runtime.
\App\Models\Customer::resolveRelationUsing(
    'activeVehicles',
    static fn(\App\Models\Customer $customer) => $customer->hasMany(\App\Models\Vehicle::class),
);
\App\Models\BaseCollectionCustomer::resolveRelationUsing(
    'vipVehicles',
    static fn(\App\Models\BaseCollectionCustomer $customer) => $customer->hasMany(\App\Models\Vehicle::class),
);
