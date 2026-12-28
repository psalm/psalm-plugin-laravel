---
title: Psalm Type Syntax
parent: Contributing
nav_order: 3
---

# Psalm Type Syntax

The type syntax is documented upstream: [type syntax](https://github.com/vimeo/psalm/tree/master/docs/annotating_code/type_syntax) and [templates](https://github.com/vimeo/psalm/blob/master/docs/annotating_code/templated_annotations.md), also shipped in `vendor/vimeo/psalm/docs/annotating_code/`. This page holds only what upstream does not say. Related: [Docblock Annotations](annotations.md), [Purity and Capabilities](purity.md).

When docs and behavior disagree, the source wins: `Internal/Type/TypeTokenizer.php` (reserved words) and `Type/Atomic.php` `createInner()` (keyword to `Atomic` class, the one a handler gets back or constructs) under `vendor/vimeo/psalm/src/Psalm/`. To see what Psalm makes of an expression, put `/** @psalm-trace $x */` on a statement and run `vendor/bin/psalm --no-cache --threads=1` on a scratch file.

## Accepted but misleading

Do not use these in stubs.

| Written | What Psalm does |
|---|---|
| `uppercase-string`, `non-empty-uppercase-string` | No uppercase check (unimplemented) |
| `empty` | `never`, not "empty value" (except as a conditional type's condition) |
| `object{a: int, ...}` | Unsealed marker silently dropped |
| `non-empty-countable` | Internal to Psalm, `InvalidDocblock` even in `@psalm-assert` |

## Plugin traps

- In a conditional on a relation stub, write `static` on the chainable branch (hard rule 3 in `AGENTS.md`). On other fluent methods write `$this`, because `static` makes a caller with `@return $this` report `InvalidReturnStatement`.
- A `func_num_args()` conditional is unsound under a leading spread argument.
- Psalm does not fill template defaults into a type built by a plugin handler or provider: emit every slot (see `ModelRelationReturnTypeHandler`, all four `BelongsToMany` slots).
