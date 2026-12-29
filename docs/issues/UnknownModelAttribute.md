---
title: UnknownModelAttribute
parent: Custom Issues
nav_order: 11
---

# UnknownModelAttribute

Emitted when an array passed to an Eloquent mass-assignment method, to a creation or lookup method (`updateOrCreate()`) on a query builder or relation, or to a model factory names a key that is not a known attribute of the model being filled, or when a literal attribute name passed to `getOriginal()`, `isDirty()`, `isClean()`, or `wasChanged()` is not a known attribute of the model, or when the literal column list of an Eloquent read names one. This catches typos such as `User::create(['nmae' => $name])`, `$user->roles()->create(['nmae' => $name])`, `User::factory()->create(['nmae' => $name])`, `$user->isDirty('nmae')`, and `User::query()->get(['nmae'])`.

## Why this is a problem

Mass assignment is key-based, so a misspelled key is silently dropped instead of writing the intended attribute.
`User::create(['nmae' => $value])` persists a `User` with no name and raises no runtime error when the model uses a `$fillable` allowlist, which makes the mistake easy to miss.
On a `$guarded = []` model, or via `forceFill()` / `forceCreate()`, the key is instead written and `save()` fails with an unknown-column database error.
A misspelled column in a read fails with an unknown-column error on MySQL and PostgreSQL, while SQLite can return the literal string instead, which hides the typo from a test suite.

## What is flagged

A string literal key of the attribute array passed to `create()`, `forceCreate()`, `fill()`, `forceFill()`, or `update()` (plus the `Quietly` and `updateOrFail` variants that share the same shape), invoked statically (`User::create([...])`) or on an instance (`$user->fill([...])`), when the key matches none of the model's recognized attributes.

The recognized set is the union of:

- schema columns and their casts (read from migrations),
- accessors, mutators, and relations,
- the `$appends` and `$fillable` arrays,
- every `@property`, `@property-read`, and `@property-write` docblock on the model (the attribute-name methods below do not admit a name declared only with `@property-write`).

Creation calls on a builder or relation are checked against the model they fill, taken from the receiver's type (`Builder<Post>`, `HasMany<Post, User>`, a custom builder bound to a model):

| Receiver | Methods | Model |
| --- | --- | --- |
| `Builder` and subclasses, including custom builders | `make()`, `create()`, `createQuietly()`, `forceCreate()`, `forceCreateQuietly()` | `TModel` |
| `HasOne`, `HasMany`, `MorphOne`, `MorphMany` (`HasOneOrMany`) | the five above, plus `makeMany()`, `createMany()`, `createManyQuietly()`, `forceCreateMany()`, `forceCreateManyQuietly()` | `TRelatedModel` |
| `BelongsToMany`, `MorphToMany` | `create()`, `createQuietly()`, `createMany()`, `createManyQuietly()`, `forceCreate()`, `forceCreateQuietly()` | `TRelatedModel` |

For the `*Many()` methods every literal array in the literal list is checked. For `BelongsToMany` the `$attributes` / `$records` argument is checked, while `$joining` / `$joinings` is pivot data, not model attributes. Laravel 12 declares only `create()` and `createMany()` on `BelongsToMany`; 13.33 adds the `Quietly` twins and 13.39 adds `forceCreate()` and `forceCreateQuietly()`. Before that, the call goes through `__call`, to a relation macro of that name or else the related model's builder, and is not checked.

The methods that look a model up or create it are checked on a model (`Post::updateOrCreate()`), on a builder, and on `HasOne`, `HasMany`, `MorphOne`, `MorphMany`:

| Method | Checked arguments |
| --- | --- |
| `firstOrNew()`, `firstOrCreate()`, `createOrFirst()`, `updateOrCreate()` | the `$attributes` and `$values` arrays |
| `incrementOrCreate()` (on a relation: Laravel 13.35 and later) | the `$attributes` and `$extra` arrays and the literal `$column` |

A key with a dot (`posts.title`) is skipped there, because it is valid in the lookup query. A closure passed as `$values` is not inspected. These methods are not checked on `BelongsToMany` and `MorphToMany`, whose lookup also accepts pivot columns, nor on the `HasOneThrough` and `HasManyThrough` relations.

`update()` on a builder or relation is not checked: it is a query-builder write that bypasses `fill()`, so its keys are plain column names.

Model factories are checked against their `TModel`: the model in `@extends Factory<User>`, or, for a bare factory without that docblock, the model the plugin binds from its `#[UseModel]` attribute, its `$model` property, or the naming convention. A factory builds the model with `new $model($attributes)` while the model is unguarded, so `$fillable` never filters the keys: a typo is written as an attribute, `make()` returns a model carrying it, and `create()` fails at the database with an unknown-column error.

| Call | Checked argument |
| --- | --- |
| `make()`, `makeOne()`, `create()`, `createOne()`, `createQuietly()`, `createOneQuietly()`, `lazy()`, `insert()` | the attribute array |
| `makeMany()`, `createMany()`, `createManyQuietly()` | every array in the literal list |
| `state()`, `prependState()` | the state array |
| `sequence()`, `forEachSequence()` | every argument (skipped on any unpacked or named argument) |
| `crossJoinSequence()` | every array in each argument's list |
| `set('key', $value)` | the literal key |
| `UserFactory::new([...])` (also `self::new()` / `static::new()` inside the factory) | the attribute array |
| `User::factory([...])`, `User::factory(3, [...])` | the state array |

Where Laravel accepts a callable, an arrow function returning a literal array is checked too (`state(fn (array $attributes) => ['name' => 'x'])`): the attribute array of `make()`, `makeOne()`, `create()`, `createOne()`, `createQuietly()`, `createOneQuietly()`, `state()`, `prependState()`, `new()`, and `User::factory()`, every argument of `sequence()` / `forEachSequence()`, and every item of `createMany()` / `createManyQuietly()` / `makeMany()`. `lazy()` and `insert()` take a plain array, and `crossJoinSequence()` merges its inner arrays, so an arrow function there is not checked. A closure with a statement body is never inspected.

Not checked: `raw()` (it returns an array, often a request payload with keys such as `password_confirmation`), `has()` / `hasAttached()` / `for()` and the magic `hasPosts()` / `forUser()` methods (related-model and pivot data), and `new Sequence([...])` objects.

The attribute-name methods are checked on an instance of one model (`$user->isDirty('nmae')`):

| Method | Checked argument |
| --- | --- |
| `getOriginal($key)` | the literal `$key`, except a dotted key (`'options.theme'`, which Laravel walks with `Arr::get()`) and `''` / `'0'` (they return the whole array) |
| `isDirty($attributes)`, `isClean($attributes)`, `wasChanged($attributes)` | a literal string, every literal string of a literal list (`['a', 'b']`), or every literal string argument (`isDirty('a', 'b')`) |

Non-literal names, unpacked arguments, and non-literal list items are skipped, and so is a list containing a spread or an explicit key (a keyed spread can overwrite a literal). These methods also accept an aggregate attribute the property-read path accepts, such as `posts_count`, `posts_sum_amount`, or `posts_exists` (`withCount()` loads them into the original attributes). A relation name is reported: a relation is never a stored attribute, so `isDirty('posts')` is always false and `getOriginal('posts')` is always null. That holds even when the relation is documented with `@property-read` (an IDE-helper style annotation). A name declared only with `@property-write` is not accepted either: a write-only virtual name is never stored under that key.

`getAttribute()` and `setAttribute()` are not checked: they are how code reaches raw select aliases (`selectRaw('count(*) as total')`) and virtual attributes, and `setAttribute()` creates any key.

The literal column list of an Eloquent read is checked too (`User::where('active', true)->get(['nmae'])`):

| Method | Column list |
| --- | --- |
| `get()`, `first()`, `firstOrFail()`, `firstOr()`, `sole()`, `all()` | the first argument |
| `find()`, `findOrFail()`, `findOrNew()`, `findMany()`, `findSole()`, `findOr()`, `paginate()`, `simplePaginate()`, `cursorPaginate()` | the second argument |

A join, another `FROM`, or an earlier select changes what a column name refers to. So the read is checked only when its chain starts at a static call on the model class (`User::query()`, `User::where()`, `User::find()`, also through `self::` / `static::`) and every call in between is a common constraint, ordering, limit, eager load, soft-delete or `withoutGlobalScope()` call. A builder in a variable, a relation, a local scope, `join()`, `select()`, `withCount()`, `when()` and any other call end the check. Only plain names are checked: `*`, `users.name`, `name as label`, expressions, variables and keyed items are skipped. A model that declares the called method itself (`Setting::get($keys)`) is skipped.

Keys are matched case insensitively and ignoring separators, so `fullName`, `full_name`, and `fullname` all resolve to the same attribute. A JSON path key such as `options->theme` is validated by its base column `options`, the column Laravel writes the nested value into.

## Example

```php
// Bad: 'nmae' is a typo, so the name is never set
User::create([
    'nmae'  => $name,
    'email' => $email,
]);

// Good
User::create([
    'name'  => $name,
    'email' => $email,
]);
```

## How to fix

Correct the key to the intended attribute name. If the attribute is genuinely dynamic (set through `__set` with no column or docblock), document it with a `@property` annotation on the model, or add it to `$fillable`, so the analyzer recognizes it.

## When it stays silent (false-positive guards)

The rule is on by default and reported at error levels 1 to 4 (like Psalm's `UndefinedMagicPropertyFetch`), `info` at looser levels. Because it runs everywhere, it errs toward silence whenever it cannot be certain a key is wrong:

- **No column schema.** When migrations are disabled, or a model's table is not parsed, the column set is unknown, so the rule skips that model entirely rather than flag valid columns. With the default `columnFallback="migrations"` the columns come from your migration files.
- **Non-literal arrays.** A variable array, a spread (`[...$attributes]`), or a dynamic key carries no statically known key names, so it is never inspected.
- **Ambiguous receivers.** A static call on a non-model class, or an instance call whose receiver is not exactly one Eloquent model, is skipped. For a builder, relation, or factory, the receiver type must name exactly one concrete model: an unresolved template (`Builder<TModel>` or `Factory<TModel>` in generic code, `$this` inside a generic custom builder), `Builder<Model>` / `Factory<Model>`, a union of different models, a union with `null`, or an intersection type is skipped. A custom builder written without `@extends Builder<Post>` is checked against its only registered model, or against the model of the call (`Post::query()->create()`) when several models share it. It stays unchecked when another model's builder extends it, or when several models share it and the type does not name one. A builder with its own `@template` but no `@extends`, or with a templated ancestor, gets no such binding, so it is checked only if its declared templates already name one model. A union of one factory at different counts (`$many ? User::factory(3) : User::factory()`) is still checked.
- **`User::factory()` arguments.** Laravel uses the first argument as the state when it is an array or callable, and the second otherwise. A literal first array is checked; the second array is checked only when the first argument is absent or typed as an int, float, or null. A first argument of another type (an array variable, a string that may be callable) skips the call. The call is also skipped when the model overrides `factory()`, or when the returned factory builds a different model.
- **Userland creation overrides.** When a class other than Laravel's own builder/relation classes, in the builder or relation's hierarchy, declares any creation method of that receiver kind (for example a custom builder overriding `create()`), the rule skips all of them: the override may map keys before delegating, and Laravel's `createQuietly()` / `createManyQuietly()` go through it. The override is detected by the exact framework class that declares the method, not by namespace. An override of a lookup method (`firstOrCreate()`, `updateOrCreate()`, ...) skips the lookup methods only; on a static call (`Post::updateOrCreate()`) the model's custom builder and the model itself are scanned for one. A static lookup call is also skipped when the model's `newEloquentBuilder()` does not name the builder in its native return type. The delegated hooks count as well: a builder overriding `newModelInstance()`, or a `HasOne` / `HasMany` / `MorphOne` / `MorphMany` subclass overriding `setForeignAttributesForCreate()`.
- **Userland factory overrides.** A factory whose hierarchy (a parent factory or a trait) declares any checked factory method outside Laravel's `Factory`, or one of the hooks that turn the arrays into a model (`__construct()`, `count()`, `newModel()`, `modelName()`, `newInstance()`, `makeInstance()`, `getRawAttributes()`, `getExpandedAttributes()`, `expandAttributes()`, `store()`), is skipped for every factory call. Overriding `configure()` or registering `afterMaking()` / `afterCreating()` callbacks does not skip it. A factory method that Laravel's `Factory` does not declare in the installed version (it would run through `__call()` and macros) is skipped too.
- **Factories that build another model.** At runtime Laravel takes the model from the factory's own `#[UseModel]` attribute, else its `$model` property, else its model-name resolvers. When the first of `#[UseModel]` / `$model` that the factory declares names a class other than its `TModel` (a `::class` constant or a quoted class name), the factory is skipped. A `#[UseModel]` argument or `$model` default that is not a class-name literal (`Post::class` or a quoted class name), such as a constant, is skipped too.
- **Unprovable record lists.** A `*Many()` list containing a spread or an explicit outer key is skipped entirely, because records may be merged or overwritten.
- **Many-to-many results.** The attribute-name methods skip a receiver that is an intersection, such as the `Tag&object{pivot: ...}` a `BelongsToMany` returns: `pivot` and an `as()` name are loaded relations there.
- **Userland attribute overrides.** The attribute-name methods are skipped when a class outside Laravel's `Model` / `HasAttributes` declares the called method or one of the methods it runs through: `getOriginal()` (`getOriginalWithoutRewindingModel()`, `transformModelValue()`, `setRawAttributes()`), `isDirty()` (`getDirty()`, `getAttributes()`, `mergeAttributesFromCachedCasts()`, `hasChanges()`), `isClean()` (`isDirty()` and its hooks), and `wasChanged()` (`getChanges()`, `hasChanges()`). The mass-assignment overrides below skip them too.
- **Models that customize mass assignment.** When a model's hierarchy (parent classes and traits, such as a custom-fields package trait) redeclares `fill()`, `forceFill()`, `newInstance()`, `isFillable()`, or `fillableFromArray()` outside Laravel's `Model` / `GuardsAttributes`, the model can accept keys that are no column, so it is skipped on every path: static, instance, builder, relation, and factory calls. For factory calls a `__construct()` override counts too, because factories pass the attributes to the constructor.
- **Migration files.** A mass-assignment, attribute-name or read call inside a migration file is skipped (a file counts as a migration when its name carries the migrator's `YYYY_MM_DD_HHMMSS_` prefix or it sits in a `migrations` directory). The plugin replays every migration into one final schema, so a column a later migration drops is absent from it, and a migration that legitimately wrote that column when it ran would be wrongly flagged against the final state.

## Known limitation

- A global scope that joins another table makes that table's columns selectable by their bare name, and such a name in a column list is reported. Qualify it (`authors.name`).
- A relation is part of a model's own recognized set only when it is declared in the model's own body, so a mass-assignment key naming an inherited relation (from a parent class or a trait) may be flagged. Declare it with a `@property` annotation on the model to resolve this.
- Names the model gains only at runtime are reported by the attribute-name methods: a key a model event adds, and an `$attributes` default with no column. Declare them with a `@property` annotation.
- A stored attribute with no column, documented only by `@property`, whose name normalizes to the same key as a relation (`latest_post` and a `latestPost()` relation) is reported by the attribute-name methods. Suppress the issue at that call site.
- A model that widens mass assignment only through `setAttribute()` (a `__set`-style override that accepts extra keys) is not detected and is still checked against its recognized attributes. Suppress the issue at that call site.
- The array a factory's `definition()` returns is not checked.
- An `afterMaking()` callback (for example registered in `configure()`) that removes a virtual key before the model is saved is not modeled, so that key is still flagged. Suppress the issue at that call site, or declare the key with a `@property` annotation.
- A factory shared through `#[UseFactory]` by a model other than its `TModel`, with no `$model` property, is checked against its `TModel`.
- A receiver typed as a base factory (`Factory<User>`) is checked through Laravel's own methods, even when the object at runtime is a subclass that overrides one of them. The same holds for builders and relations.
