---
name: code-review
description: Review pull requests in psalm-plugin-laravel (the Psalm plugin for Laravel). Use when reviewing any PR or diff that touches stubs/ (.phpstub), src/Handlers/, src/Issues/, tests/psalm/ (type tests), taint annotations (@psalm-taint-*), or composer.json version constraints. Adds the review-only checks that the repository guide does not spell out, and the list of things not to flag.
---

# Code review for psalm-plugin-laravel

The repository guide already loaded for this review holds the hard rules and code patterns; apply them as written. This file adds only what a reviewer needs on top.

This branch is `4.x`: Psalm 7, Laravel 12 and 13 (exact constraints: `composer.json`). Fixes that also apply to Psalm 6 are backported to `3.x`.

## Procedure

1. Classify every changed file: stub, handler, issue class, type test, unit test, taint annotation, docs, CI.
2. Verify every claim about Laravel or Psalm behavior against `vendor/laravel/framework/` or `vendor/vimeo/psalm/` source, never against memory or Laravel's own PHPDoc.
3. Report a finding only when you can name the concrete input that breaks and the smallest fix.

## Size

- Compare the added lines in `src/` and `stubs/` with the expected size in the linked issue, or with the usual sizes in `AGENTS.md`, "Before writing code". Above 1.5 times without a stated reason, name the smaller design.
- Flag a guard or branch for a shape that neither the issue nor an app in `tests/ecosystem/apps.yml` contains.
- An `/ecosystem-diff` without a difference is evidence only if the measured apps call the changed feature.

## Stubs

- A method typed in `stubs/common/` must exist with that signature on every supported Laravel major (12, 13). Newer-only behavior belongs in `stubs/<version>/`.
- A `@param` narrower than what Laravel accepts causes `ArgumentTypeCoercion` false positives. Compare against the Laravel source signature.
- Never `@psalm-seal-methods` on Model, Builder, Relation, or Collection: it blocks `__call` re-dispatch.

## Handlers

- Flag static state on `ClassLikeStorage::$custom_metadata` holding non-scalar values: it does not survive forked workers.

## Taint annotations

- Annotations added to an underlying class (for example `Connection`) must also appear on the facade stub (`DB`), and vice versa.
- Generated alias stubs (`aliases.phpstub`, `class_alias()` lines) carry no taint annotations; a fix that relies on them is incomplete.
- A full-class taint stub for a class reached only through a return-type-provider narrowing (`auth('web')`, `app('encrypter')`) becomes the sole class definition and strips every non-stubbed method. That case needs a scan-phase handler on the real `MethodStorage`.

## Type tests

- Types are asserted with `assertType()`, not with `@psalm-check-type-exact`: the tag is ignored without a word inside a method or class docblock.
- Every class named in an `assertType()` string must be imported in the fixture or fully qualified.
- A type test expects exactly its `// error:` markers. They match errors only, never an issue at `info` level. A fixture without markers proves absence only next to a positive control or in the suite that enables the check.
- Reuse the model archetypes in `tests/Application/app/Models/` before declaring inline models; inline models break scope calls at `errorLevel=1`.

## Error handling

- Failed stub generation, Laravel app boot, or model and facade discovery must produce a visible warning through `src/ErrorReporting/InternalErrorReporter.php`, never silent degradation.
- Flag `catch (\Throwable)` or `catch (\Exception)` broader than the failure mode it guards.

## Do not flag

- Formatting, import order, spacing, and other output of `composer cs` or `composer rector`.
- Unit test method names that are not camelCase.
- `@psalm-` prefixed docblocks that duplicate a `@var`: Rector strips the plain form, the prefixed form is intentional.
- Anything already reported by CI (Psalm self-analysis, PHPUnit, actionlint, spelling).
