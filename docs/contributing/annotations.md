---
title: Docblock Annotations
parent: Contributing
nav_order: 4
---

# Docblock Annotations

Tags are documented upstream: [supported annotations](https://github.com/vimeo/psalm/blob/master/docs/annotating_code/supported_annotations.md) and [adding assertions](https://github.com/vimeo/psalm/blob/master/docs/annotating_code/adding_assertions.md), also shipped in `vendor/vimeo/psalm/docs/annotating_code/`. This page holds only what upstream does not say. Related: [Psalm Type Syntax](types.md), [Purity and Capabilities](purity.md), [Taint Analysis Stubs](taint-analysis.md).

The allowed `@psalm-` tags are `PSALM_ANNOTATIONS` in `vendor/vimeo/psalm/src/Psalm/DocComment.php`.

## Silently ignored

An unknown `@psalm-` tag is an error, but an unknown unprefixed or `@phpstan-` tag is ignored without a word. These do nothing: `@phpstan-method`, `@phpstan-property`, bare `@assert`, bare `@self-out`, bare `@immutable` / `@mutation-free` / `@impure`.

Do not use bare `param-taint` / `return-taint`: Psalm reads them only as a MediaWiki shim.

## Accepted but not listed upstream

| Tag | Target | Effect |
|---|---|---|
| `@psalm-variadic` | function-like | Accepts any number of arguments without `...` |
| `@psalm-scope-this Foo` | statement holding a closure | `$this` inside is `Foo` |
| `@since X.Y` | stubbed class, function-like | PHP version that introduced the symbol |

`@psalm-stub-override` catches a stale stub but does not change merge order.

## Sealing in stubs

- `sealAllProperties` / `sealAllMethods` from `psalm.xml` apply only to user-defined classes (`ClassLikeStorage::hasSealedMethods()` / `hasSealedProperties()`).
- A stub class docblock replaces the reflected class's seal flag. A stub re-declaring a class Laravel seals through `@method` / `@property` tags must restate `@psalm-seal-methods` / `@psalm-seal-properties`, otherwise the class resolves to unsealed.
- A class sealed only by the config default (a Macroable class without tags, or one forwarding `__call` / `__get` to a stub `@mixin` or a wrapped object, like `AnonymousResourceCollection`) gets no tag: list it in `RedeclaredClassSealHandler`.
- A re-declared class whose `__call` accepts every name (`Fluent`) stays unsealed with no tag: Psalm copies an explicit parent seal onto every child.
