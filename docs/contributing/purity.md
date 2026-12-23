---
title: Purity and Capabilities
parent: Contributing
nav_order: 5
---

# Purity and Capabilities

Psalm 7 replaced the purity levels with **capabilities**, the set of side effects a function-like may perform. The model is documented upstream: [purity model](https://github.com/vimeo/psalm/blob/master/docs/annotating_code/purity_model.md), also in `vendor/vimeo/psalm/docs/annotating_code/purity_model.md`. Capability names: `vendor/vimeo/psalm/src/Psalm/Storage/Capabilities.php`.

## Traps

- A `@psalm-capabilities` line next to `@psalm-pure`, `@psalm-mutation-free`, `@psalm-external-mutation-free` or `@psalm-impure` is silently ignored.
- The legacy `mutation-free` and `external-mutation-free` tags grant no `read-globals` or `write-globals`: a method that reads or fills a static cache cannot carry them.

## Plugin policy

- Self-analysis reports `MissingPureAnnotation` and `MissingImmutableAnnotation` (`suggestPurityAnnotations="true"` in `psalm.xml`). Annotate with what the issue suggests (`psalm --alter --issues=MissingPureAnnotation`).
- Methods touching a static (memo caches, registries with `reset()`) stay unannotated.
- Prefer `@psalm-pure` / `@psalm-mutation-free` / `@psalm-external-mutation-free` where they fit exactly: they also parse on Psalm 6, so the `3.x` backport keeps them.
- In stubs, a Laravel method that takes and invokes a callback is a candidate for `Closure[_]`, so pure user code can call it with a pure callback. Only where the Laravel body has no other effect.

## Backporting to 3.x

Psalm 6 rejects `@psalm-capabilities`, `@psalm-purity-template` and `@psalm-purity-from-template` as `Unrecognised annotation` and has no `[...]` purity syntax, only `pure-callable` / `pure-Closure`. On `3.x`, translate to a legacy tag or drop the annotation.
