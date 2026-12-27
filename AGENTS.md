# psalm-plugin-laravel

Psalm plugin for Laravel. It boots a real Laravel application (the analyzed project's own `bootstrap/app.php`, with Orchestra Testbench as the package fallback), then hooks Psalm's event system and registers stubs to type Laravel's magic. It also ships taint sources, sinks, and escapes for security analysis.

Active majors:
- `4.x` is the Psalm 7 line (Laravel 12 and 13), the default branch
- `3.x` is the Psalm 6 line (Laravel 11, 12 and 13), backports only

Taint: Psalm 6 runs in exactly one mode per invocation: plain `psalm` reports type issues only, `psalm --taint-analysis` reports taint issues only, so full coverage takes two runs. Psalm 7 runs taint BY DEFAULT and emits type and taint issues together in one run, on a rewritten engine with different internals; `psalm-laravel init` additionally writes `runTaintAnalysis="true"` to make that explicit.
On `3.x`, `psalm-laravel init` deliberately omits `runTaintAnalysis` (on Psalm 6 it switches to taint-only mode and silently drops type analysis, #1139), and self-analysis CI runs type mode only, so run `vendor/bin/psalm --taint-analysis` locally before touching taint handlers or stubs.

Psalm 6 and Psalm 7 diverge in API, so a `4.x` change backported to `3.x` must translate:
- `$statements_source->taint_flow_graph` is Psalm 7 only; Psalm 6 exposes `$data_flow_graph` on the analyzer. `$codebase->taint_flow_graph` exists on both.
- `DataFlowNode::make()` and `TKeyedArray::make()` are Psalm 7 only; Psalm 6 uses `new TaintSink()`, `new TaintSource()`, and the atomic constructors.
- `TaintKind` is an int bitmask on Psalm 7 (`TaintKind::ALL_INPUT`, `1 << n`) and a set of strings (`'sql'`, `'html'`) on Psalm 6.
- Psalm 6 rejects `@psalm-mutation-free`, `@psalm-external-mutation-free`, and `@psalm-pure` when a callee lacks the annotation; Psalm 7 accepts more.
- `@psalm-capabilities`, `@psalm-purity-template`, `@psalm-purity-from-template`, and `Closure[...]` purity syntax are Psalm 7 only (`docs/contributing/purity.md`).
- Issue message wording differs; a phpt `--EXPECT--` copied across majors needs re-checking.

## Read before re-deriving

These documents are maintained and source-verified. Consult them before exploring source; prefer them over re-deriving from code.

| Topic | Where |
|---|---|
| How to add a stub or handler; boot flow, hook phases, stub layout/merging, version dirs, SKIPIF gating, experimental issue lifecycle | `docs/contributing/README.md` |
| Strategy: principles, version policy, scope, stub or handler, taint philosophy, performance budget | `docs/contributing/decisions.md` |
| How Laravel `__call` / `__callStatic` / macros / forwarding resolve, and the handlers modeling them | `docs/contributing/laravel-magic-call-patterns.md` |
| Taint annotation authoring | `docs/contributing/taint-analysis.md` |
| Blade template analysis: pipeline, handler registration, shadow cache, typing, contracts, taint bridge, remapping, limits | `docs/contributing/blade.md` (user guide: `docs/blade.md`) |
| Type and docblock syntax | Psalm's own docs, `vendor/vimeo/psalm/docs/annotating_code/` |
| Type forms that Psalm accepts but reads differently | `docs/contributing/types.md` |
| Docblock tags that Psalm ignores silently, sealing in stubs | `docs/contributing/annotations.md` |
| Purity policy and capability traps | `docs/contributing/purity.md` |
| Keeping self-analysis at 100% type coverage | `docs/contributing/type-coverage.md` |
| Handler, stub, and test authoring patterns | `docs/contributing/code-patterns.md` |
| Type test (.phpt) format and assertions | `tests/Type/README.md` |
| Application fixture and archetype models (reuse before adding) | `tests/Application/README.md` |
| Custom issue documentation, one page per `src/Issues/` class | `docs/issues/<Name>.md` + `docs/issues/index.md` |
| Plugin XML config flags (opt-in issues, `columnFallback`, ...) | `docs/config.md` |
| Step-debugging a handler | `docs/contributing/xdebug.md` |

Ground truth for stub signatures is Laravel source in `vendor/laravel/framework/`, never Laravel's own PHPDoc and never another tool's stubs.

## Commands

Use these forms by default (verbose output only when debugging):

```bash
composer test:unit -- --no-progress --colors=never --display-errors --display-warnings  # PHPUnit unit tests
composer test:type -- --no-progress                                    # type tests (psalm-tester)
composer test:app                                                      # plugin on a fresh Laravel app
composer psalm -- --no-progress --no-suggestions --output-format=compact  # self-analysis
composer cs                                                            # auto-fix code style (quiet flags baked in)
composer rector -- --no-progress-bar --no-ansi                         # rector refactoring
vendor/bin/structarmed analyse --no-progress                           # architecture rules (PSR-4, layer ruleset)

# single test file, cheaper than the suite
./vendor/bin/phpunit tests/Unit/PluginConfigTest.php
./vendor/bin/phpunit --filter=AuthTest tests/Type/
```

Gotchas:

- The final pre-commit psalm gate must DROP `--no-suggestions` to match CI, which runs bare `psalm` (`.github/workflows/psalm.yml`) and reports what the flag hides locally. Keep the flag for iteration only.
- `structarmed.php` maps each `src/` directory (plus `src/Plugin.php` and the two `src/*Module.php` files) to a layer and lists the layers it may depend on. A new cross-directory dependency fails the `StructArmed` workflow: add it to the ruleset only when the direction is intended, and register a layer for any new top-level `src/` directory.
- Before citing Psalm source or defaults, confirm `vendor/composer/installed.json` carries the Psalm major that composer.json requires: a stale vendor from an interrupted install answers every source read and probe with the PREVIOUS major's behavior, convincingly.
- `composer.json` sets a one-day Composer cooldown (`config.policy.cooldown`, Composer 2.11+), with `vimeo/psalm` and `psalm/*` exempt. A requirement floor that only a release younger than a day satisfies fails to resolve, both locally and in CI (no `composer.lock` is committed). Wait out the cooldown, or exempt the package in `config.policy.cooldown.ignore` when it must land the same day.

## Git and PRs

- `4.x` is the default branch: base PRs on it (Blade included). Psalm-6-only bugs base on `3.x`. `master` is stale, never base on it.
- The `style: auto-fix` workflow commits style fixes back to pushed branches. Run `composer rector` and `composer cs` locally BEFORE pushing, and `git pull --ff-only` before any further local edits after a push.
- Worktrees: run `composer install` inside the worktree; never symlink `vendor/` from the primary checkout. Write and Edit tools must target worktree-absolute paths, never the primary root.
- Commits follow Conventional Commits. The subject describes the change, not the issue it closes; issue ref is required in the PR body and optional in the commit message body.

### Pull request descriptions

The title is the release-note line in Conventional Commits form, checked by `pr_title.yml`: ``feat(eloquent): type relations registered with `resolveRelationUsing()` ``. The description is the user-visible change: imperative, lowercase first letter, symbols in backticks, no issue number, no final period. The type picks the release-notes section and the version bump (types: `CONTRIBUTING.md`, "Pull requests").

The body is as short as possible: what changes for plugin users, shown with code.

````markdown
After `Arr::pull()`, a sealed array shape loses its remaining keys.

**Before**
```php
/** @var array{name: string, age: int} $data */
Arr::pull($data, 'name');
$data; // array<array-key, mixed>
```

**After**
```php
$data; // array{age: int}
```

Fixes #2345
````

- One sentence naming the change as a user sees it (false positive, missed issue, wrong inferred type, crash, new check), not the implementation.
- **Before**: code from a type test of the PR that fails on the base branch (hard rule 5), trimmed to the lines that matter. Trailing comments carry what the base branch reports on that line: the issue name (`// UndefinedMagicPropertyFetch`), or the inferred type. Copy them from the base branch's actual output, never invent them.
- **After**: only the lines whose result changes, with the new result (`// no issue`, `// TaintedSql`, the new type).
- Several fixes in one PR: a `###` heading per fix, each with its own sentence and Before/After pair.
- No code example fits (CI, docs, performance, boot): one plain sentence. Numbers only when they are the change.
- Reviewer notes, one line each, only for what the diff does not show: a behavior change users must act on, a known limitation and its `*KnownLimitation.phpt`, the upstream issue a workaround waits for.
- Leave out background, implementation walkthroughs, lists of handled edge cases, test lists, checklists, and measurements that are not the point.
- End with `Fixes #123` for each issue the branch fully fixes, otherwise `Refs #123`.
- After a rebase or a scope change, recheck the title and the Before block against the current base.

## Hard rules

Each rule exists because violating it shipped a bug. The pointer holds the full story.

1. Every handler registered in `Plugin`, `EloquentModule` or `CollectionsModule` keeps its paired `require_once`. Rationale: decisions.md, "Class Loading and Discovery".
2. A stub that re-declares a class must copy the full Laravel class header, above all the `implements` clause (for an interface stub, its `extends` list): Psalm resets `class_implements` / `parent_interfaces` on re-declaration and silently strips the contracts. See "Stub merging" in the contributing README.
3. In template positions of relation stubs (the declaring-model argument of `HasRelationships` factory returns, the chainable branch of conditional returns), write `static`, and keep `TDeclaringModel` covariant (`@template-covariant`); do not make it invariant to match other tools. Psalm substitutes both `$this` and `static` there, but on a non-final receiver it keeps the late-static marker (`Order&static`), and an invariant slot then rejects a call-site `@return BelongsTo<..., self>`. Plain fluent `@return $this` on non-generic methods is fine. Full rationale: docblock of `stubs/common/Database/Eloquent/Relations/Relation.phpstub` and psalm/psalm-plugin-laravel#913.
4. Keep all annotations for one method in the SAME file. Across stub files, types are last-loaded-wins; a re-declared method keeps the `@psalm-taint-sink` and `@psalm-assert-untainted` of the earlier declaration only on a parameter of the SAME NAME (vimeo/psalm#12479), and method-level taints (`@psalm-taint-source`, `@psalm-taint-escape`, `@psalm-taint-unescape`) accumulate. Restate the sink or assertion when a re-declaration renames the parameter, and always for a re-declared free function, whose last-loaded declaration replaces them. See "Stub merging" in the contributing README.
5. A regression test must fail before the fix (`bin/ci/base-check.php` checks it on PRs, advisory). For trivial stub syncs a write-then-delete throwaway test suffices; commit a type test for the fragile cases (conditional returns, template tricks, version-gated behavior). New narrowing handlers need positive AND negative coverage (handler declines, fallback stays intact).
6. Plugin self-analysis has no baseline and must never gain one. The only baseline is the Application-fixture snapshot `tests/Application/laravel-test-psalm-baseline.xml` (refresh via `tests/Application/laravel-test.sh -u`). Never `@psalm-suppress` before trying hard to fix the issue at its source, and write the reason behind the issue name (`bin/ci/silence-check.php` lists new suppressions on PRs, advisory).
7. Grep the diff for `CLAUDE` before committing. Comments and docs state facts directly and never cite agent instruction files.
8. Fix upstream first. When a bug or gap lives in vimeo/psalm, laravel/framework or another dependency, fix or report it there (a psalm.dev reproduction for Psalm) before writing plugin code, and say which layer owns it. A plugin-level workaround is the exception, for when upstream cannot fix it in time or declines. Every workaround links its upstream issue or PR with `@todo-by <URL> <what to remove or change once it lands>` next to the workaround code (handler docblock, stub method or the line itself). The `todo-by` CI workflow fails once that issue or PR closes, so the workaround is revisited instead of left behind. When a Psalm fix merges before it is released, keep the URL in the comment and switch the tag to `@todo-by >v<latest Psalm release>`: `todo-by.toml` resolves version triggers to the latest vimeo/psalm release.

## Before writing code

Most oversized PRs here guarded shapes no application contains. Settle these two before the first line of `src/` or `stubs/`, and write them into the issue:

1. **Real use.** Name the code in a real application that the change fixes or helps, and count the call sites in the apps of `bin/ci/test-apps.yml`. No occurrence there and no user report: propose to close the issue instead.
2. **Expected size**, in added lines of `src/` plus `stubs/`. Usual sizes: false positive fix 100, narrowing or inference 150, new rule 300.

At 1.5 times the expected size, stop: look for a smaller design (a stub, an existing resolver, declining the rare shape) or ask the maintainer with the reason. Do not guard a shape without an occurrence, let the handler decline it.

## Writing code

Pattern catalog: `docs/contributing/code-patterns.md`. Non-negotiables:

- Pick the mechanism by failure shape, stubs first: docblock-expressible semantics = stub; newer-Laravel-only behavior = `stubs/<version>/`; call-site or flow context = handler; whole-codebase per-model facts = `ModelMetadataRegistry`. Record a probed dead end in the docblock of the handler or stub it concerns, in one to four lines; `decisions.md` holds strategy only.
- Handlers decline with `null`, never a guessed type: a non-null answer permanently overrides Psalm's own inference and issues.
- Method providers register per CLASS: gate on the method name first, order bails cheapest first, touch `$codebase` last. Taint handlers bail when `$source->taint_flow_graph` is absent.
- Narrow only a receiver resolved to exactly one known class; unions and userland subclasses turn narrowing into false positives. Taint strips and sinks gate on the receiver, not the argument shape.
- A facade `@method` pseudo-method answer pairs the return-type AND params providers on one `methodExists()` lookup, or Psalm fatals in `getMethodParams()`.
- Static state carrying booted-app or per-run facts gets `reset()` registered in `Plugin::resetInvocationState()`; storage lookups that can fire pre-population sit in `catch (InvalidArgumentException|UnpopulatedClasslikeException)` treated as "not proven"; custom issues always pass the suppressed-issues list to `IssueBuffer::accepts()`.
- After fixing one family member, sweep the siblings (Builder, Collection, relations; facade and static forms) by reusing the same resolver, not a copy.

## Layout

- `src/Plugin.php`: entry point (parse config, boot app, build migration schema, register handlers, register stubs).
- `src/EloquentModule.php`, `src/CollectionsModule.php`: registration of the handlers of `illuminate/database`, and of `illuminate/collections` and `illuminate/conditionable`. `Plugin::registerHandlers()` calls them.
- `src/Handlers/<Feature>/`: Psalm hook handlers, one directory per feature area.
- `src/Handlers/Eloquent/Metadata/`: `ModelMetadataRegistry`, the per-model metadata store; completeness-gating semantics are in code-patterns.md.
- `src/Bootstrap/`: Laravel app boot. `ApplicationProvider::doGetApp()` holds the resolution logic.
- `src/Stubs/` providers plus `stubs/` files. Layout and merging rules: contributing README.
- `src/Cli/`: the `psalm-laravel` binary (init, add GitHub, diagnose, analyze). `<ignoreFiles>` skips analysis, not scanning: a dir listed in `<projectFiles>` under an ignored parent gets scanned but never analyzed and silently reports zero issues.
- `src/Issues/`: custom issue classes, each paired with `docs/issues/<Name>.md` via `DOCUMENTATION_URL`.
- `tests/Type/` phpt type tests, `tests/Unit/` PHPUnit, `tests/Application/` integration against a real app.
- `.agents/skills/`: public agent skills. Each one needs a symlink in `.claude/skills/` and its own two lines in `.gitignore`, which ignores every skill it does not name.

## Tests: where a regression goes

| Bug kind | Home |
|---|---|
| Wrong inferred type, stub or handler regression | `tests/Type/tests/*.phpt` |
| Internal logic (config parsing, schema aggregation, registries) | `tests/Unit/` |
| CLI command behavior and output | `tests/Unit/Cli/` |
| Boot behavior, fresh-app integration, whole-project scans | `tests/Application/` |

Prefer Type over Unit when both fit (suite overview: `tests/README.md`). A test asserting a `stubs/<version>/` override needs a `--SKIPIF--` section with `LaravelVersion::skipBelow()` (worked example in the contributing README).

Regression phpts use minimal abstracted fixtures (house style), but reduce toward them FROM the reported shape while the test stays red: simplifying before the first honest failure can delete the trigger (a trait, a docblock, a magic `__get` is often load-bearing).

- Taint, opt-in-rule and application-boot phpts need one of the three `--ARGS--` strings from `tests/Type/README.md` (taint, `tests/Type/psalm-with-optin-custom-issues.xml`, or `tests/Type/app/psalm.xml` for what the plugin reads from the user's own app), or they pass vacuously under plain defaults. Never invent a variant: each distinct `--ARGS--` string is its own Psalm boot.
- Unit tests gate version-dependent behavior on capability probes (`class_exists` + `markTestSkipped`), never version numbers; phpts use `--SKIPIF--`.
- A deliberately accepted soundness gap gets a `*KnownLimitation.phpt` test pointing at the source caveat docblock.

## Debugging

- `/** @psalm-trace $var */` above a line dumps the inferred type of `$var` during analysis.
- Runtime-debugging a handler: plant `var_dump()` and run `vendor/bin/psalm --threads=1 --no-cache` on a small fixture (forked workers swallow output).

## Policies

- Doc pairing: a change to the boot order, the way handlers register, the stub directory layout or an integration gate updates `docs/contributing/README.md` in the same PR. A single handler is described in its own docblock. A change to which Blade handlers register, or on which gate, updates the handler table in `docs/contributing/blade.md` ("Handler registration").
- Every new class in `src/Issues/` ships its `docs/issues/<Name>.md` page plus an entry in `docs/issues/index.md` in the same PR. Opt-in issues also document their `PluginConfig` flag in `docs/config.md`; severity defaults go through the experimental lifecycle (contributing README).
- Taint source/sink/escape changes update the detection table in `docs/security.md` in the same PR.
- Code style is delegated to tooling: `composer rector` + `composer cs`.
    - When Rector strips a `@var` needed for type coverage, use `@psalm-var` (Rector ignores `@psalm-` prefixed annotations).
    - Unit test method names are exempt from camelCase.
- Comments state the non-obvious WHY that a reader cannot get from the code, keep them concise (written for senior engineers).
- Docs use short engineering bullets over prose. PR bodies follow "Pull request descriptions" above.
- "I do not understand why X is needed" from a reviewer or user is a request to investigate whether X is still needed, not to defend it.
