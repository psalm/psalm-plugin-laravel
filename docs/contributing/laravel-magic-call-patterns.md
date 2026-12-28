---
title: Laravel Magic Call Patterns
parent: Contributing
nav_order: 9
---

# Laravel Magic Call Patterns

Where Laravel forwards calls through `__call` / `__callStatic`, how Psalm sees such a call, and which class of the plugin models it. The rules and known gaps of a handler are in its docblock. Classes without a namespace live under `src/Handlers/`.

## Map

| Laravel pattern | At runtime | How Psalm sees it | Modeled by |
|---|---|---|---|
| Relation to Eloquent Builder | `forwardDecoratedCallTo()` returns the relation when the builder returns itself | `@mixin Builder<TRelatedModel>`: the method is found on the builder, so the type would be the builder | relation stubs, `Magic\MethodForwardingHandler`; custom builders: `Eloquent\Support\RelatedBuilderMethodResolver` |
| Eloquent Builder to Query Builder | `__call()` ignores the result and returns itself; `$passthru` methods return the query result | `@mixin Query\Builder` | `Eloquent/Builder.phpstub`, which re-declares the `$passthru` methods |
| Model to Eloquent Builder | `__callStatic()` creates an instance, `__call()` returns the result of `newQuery()->method()` | `@mixin Builder<static>`, which would bind `static` to the model (to `Model` or `T of Model` itself on such a receiver) | `Eloquent\ModelBuilderMixinHandler`, `Eloquent\ModelMethodHandler` |
| Scopes and trait builder methods (`withTrashed()`) | resolved in `Eloquent\Builder::__call()`, not in the model | unknown method | `Eloquent\BuilderScopeHandler`, `Eloquent\CustomBuilderMethodHandler` |
| Dynamic `where{Column}()` | `Query\Builder::__call()` | unknown method | `Eloquent\Support\DynamicWhereResolver` |
| Macros | `static::$macros`, filled while the application boots | nothing in the source | `Magic\MacroHandler`, `Magic\MacroRegistry` |
| Macros called through a relation | the relation, the builder or the query builder runs them | a `@method` of the mixin | `Magic\MethodForwardingHandler::resolveMacroOnRelation()` |
| First-party facades | `Facade::__callStatic()` calls the container service | `@method` tags of the facade | facade stubs, `Facades\FacadeStubPrecedenceHandler`; taint: `Facades\FacadeTaintForwardingHandler` |
| Application facades | the same | often no `@method` tags | `Facades\AppFacadeRegistrationHandler`, `Facades\FacadeMethodHandler` |
| Root facade aliases (`\DB`) | `AliasLoader` | unknown class | `Psalm\LaravelPlugin\Stubs\AliasStubProvider` |
| Model attributes and relation properties | `Model::__get()` | undeclared property | `Eloquent\ModelPropertyHandler`, `Eloquent\ModelPropertyAccessorHandler`, `Eloquent\ModelRelationshipPropertyHandler` |
| Higher-order collection proxy | `__call()` / `__get()` run on each item | `@mixin TValue`, so the type is that of one item | `Collections\HigherOrderCollectionProxyHandler` |
| `Fluent` setters | any name sets an attribute and returns `$this` | `__call()` of the stub | `Fluent.phpstub`, `Magic\FluentDescendantUnsealHandler` |
| Factory `has{Relation}()` / `for{Relation}()` | `Factory::__call()` | unknown method | `Eloquent\FactoryRelationMethodProvider` |
| Redirect `with{Key}()` | `RedirectResponse::__call()` | `mixed` | `Http\RedirectWithMethodProvider` |

## Lookup order in Laravel

A handler that answers for more than one of these must follow the same order.

- `Relation`: macro, then Eloquent Builder. `MorphTo` also returns itself when the method does not exist.
- `Eloquent\Builder`: local macro, global macro, scope, `$passthru`, then Query Builder. It does not use the `Macroable` trait.
- `Query\Builder`: macro, then dynamic `where`, then `BadMethodCallException`.
- `Model`: increment and decrement family, `resolveRelationUsing()` relations, `through{Relation}()`, then Eloquent Builder.
- Macro names are case-sensitive. PHP method and scope names are not.

## Lookup order in Psalm

1. Declared methods: own, inherited, from traits and from stubs. Then a `MethodExistenceProvider`.
2. `@mixin` classes, transitively.
3. The magic call: the return type provider, then `@method` tags, then the declared type of `__call()`.

Return type of a found method: provider, then the declared type (stub over PHPDoc over native).

## Traps

- **The receiver's provider is asked first.** For a real method of a mixin, the mixin's provider is asked only when the receiver's declines. For a `@method` of a mixin, such as a macro, it is not asked at all when the receiver is a class.
- **Providers match the exact class name.** For a method that no class declares, a provider registered for a parent class is not asked for its children: register it per class, as `ModelRegistrationHandler` does.
- **On the magic path a return type needs a params provider too.** Without it Psalm throws in `getMethodParams()`.
- **Never add `@psalm-seal-methods`** to a class whose calls are forwarded through `__call()`. It blocks the forwarding.
- **Methods added after population do not reach subclasses.** Psalm has already copied the parent's methods, so add them to each subclass, as `MacroHandler` does.
- **Type arguments can be missing.** `getTemplateTypeParameters()` returns `null` for a relation declared without them. Decline then.
- **Never boot a model or analyze a synthetic call** to find a forwarded method. The first runs application code, the second has exhausted memory. Read Psalm's storage.
