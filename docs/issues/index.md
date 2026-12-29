---
title: Custom Issues
nav_order: 4
has_children: true
---

# Custom Issues

The plugin ships advanced Laravel-aware static analysis checks that extend Psalm's built-in diagnostics:

- [NoEnvOutsideConfig](NoEnvOutsideConfig.md) — `env()` called outside the application's config directory
- [InvalidConsoleArgumentName](InvalidConsoleArgumentName.md) — `argument()` references undefined console command argument
- [InvalidConsoleOptionName](InvalidConsoleOptionName.md) — `option()` references undefined console command option
- [MissingView](MissingView.md) — a view name passed to `view()`, `Factory`, `ResponseFactory`, `Router`, `MailMessage`, or `TestResponse` methods references a non-existent Blade template (reported at error levels 1 to 4)
- [MissingTranslation](MissingTranslation.md) — `__()` or `trans()` references an undefined translation key (opt-in)
- [UnconfiguredFilesystemDisk](UnconfiguredFilesystemDisk.md) — `Storage::disk()`/`drive()` references a disk name not present in `filesystems.disks` (reported at error levels 1 to 4)
- [SerializedQueuedModel](SerializedQueuedModel.md) — a queued class holds an Eloquent model in a property without reaching `SerializesModels`, so the whole model is written into the queue payload (reported at error levels 1 to 4)
- [ModelMakeDiscouraged](ModelMakeDiscouraged.md) — `Model::make()` used instead of `new Model()`
- [OctaneIncompatibleBinding](OctaneIncompatibleBinding.md) — `singleton()` closure resolves a request-scoped service such as Request, Session, or Auth (auto-enabled when `laravel/octane` is installed, **fixable**)
- [PublicModelScope](PublicModelScope.md) — `public` `#[Scope]` Eloquent query scope, whose static call is a runtime fatal (reported at error levels 1 to 4)
- [PublicModelAccessor](PublicModelAccessor.md) — `public` legacy `getXxxAttribute()` / `setXxxAttribute()` accessor or mutator, a pure convention nit (reported at error level 1)
- [ImplicitQueryBuilderCall](ImplicitQueryBuilderCall.md) — a query builder or local scope method called directly on a model instead of through an explicit `query()` entry point (opt-in, **fixable**)
- [UnknownModelAttribute](UnknownModelAttribute.md) — a typo'd key passed to a model's `create()` / `fill()` / `update()`, to a lookup call (`Post::updateOrCreate()`), to a builder or relation creation call (`Post::query()->create()`, `$user->posts()->createMany()`), or to a model factory (`User::factory()->create()`, `->state()`), or a literal name passed to `getOriginal()` / `isDirty()` / `isClean()` / `wasChanged()`, or a column in the literal list of a read (`User::query()->get(['nmae'])`), that matches no known attribute (reported at error levels 1 to 4)
- [UnresolvableAppendedModelAttribute](UnresolvableAppendedModelAttribute.md) — an Eloquent `$appends` entry with no backing accessor or class cast, a runtime `BadMethodCallException` on `toArray()` / `toJson()`
- [UndefinedModelRelation](UndefinedModelRelation.md) — a relation name passed to `with()`, `load()`, `has()`, `whereHas()`, and similar methods that does not resolve to a relationship on the model
- [MissingViewData](MissingViewData.md): a Blade template declares a variable (`@var` docblock, `@props`) that the `view()` call site rendering it never passes (needs Blade analysis)
- [InvalidViewData](InvalidViewData.md): the value passed for a Blade template variable cannot satisfy the type that template declares for it (needs Blade analysis)
- [PossiblyInvalidViewData](PossiblyInvalidViewData.md): the value passed for a Blade template variable only partly satisfies the type that template declares for it: possibly null, a parent type, or a union with a member that does not fit (needs Blade analysis)
- [BladeCompileError](BladeCompileError.md): a template failed to compile and was excluded from analysis (needs Blade analysis)
- [UnusedViewData](UnusedViewData.md): a `view()` call site passes a data key that neither the rendered template nor anything it includes reads or declares (needs Blade analysis)
- [ArrKeyNotFound](ArrKeyNotFound.md): `Arr::get()` or `Arr::pull()` looks up a literal key that cannot exist in the sealed array shape it is given (opt-in)
- [UnregisteredRouteName](UnregisteredRouteName.md) — `route()`, `to_route()`, `URL::route()`, `Redirect::route()`, `redirect()->route()`, or `url()->route()` references a route name that is not registered (opt-in)
- [UnexpectedValidationRuleParameter](UnexpectedValidationRuleParameter.md): a validation rule that takes no parameters is given some (`required:boolean`), so its built-in check ignores them (experimental)

Issues marked **fixable** can be fixed automatically with [Psalter](https://psalm.dev/docs/manipulating_code/fixing/) while their rule is active.

Each issue page explains what it detects, why it matters, and how to fix it.
