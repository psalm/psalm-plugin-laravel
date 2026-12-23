# psalm-tester suites

The type tests live here: plain PHP files that Psalm analyses as a project, checked by
[`psalm-tester run`](https://github.com/alies-dev/psalm-tester/blob/feat/tester-1.1-adoption/README.md#10-suites).
Macros and stubs that several suites load are in [tests/Type](../Type/README.md).

Each directory is a suite with its own `psalm.xml`: one Laravel boot and one analysis for all of its fixtures.
Most names come from `psalm-tester migrate`, which named them after the config of the earlier `.phpt` tests.

| Suite | For |
|---|---|
| `default` | inferred types and issues, on the Testbench fallback a package gets |
| `default-psalm-taint` | everything about taint: the same config with `runTaintAnalysis="true"` |
| `default-psalm-with-optin-custom-issues` | opt-in rules and other non-default plugin settings |
| `isolated` | taint tests that the fixtures of `default-psalm-taint` would hide or change, and one test that needs a run without a `Collection` subclass |
| `default-psalm` | what the plugin reads from the user's own application: boots the suite's `bootstrap/app.php` |

Put a test in the suite that turns on what it tests. A `Safe*` taint fixture in `default` passes without checking
anything. Add a setting to the opt-in suite rather than creating another suite, since each one boots Laravel again.

## Writing a fixture

Add a file under `fixtures/` of a suite, e.g. `tests/psalm/default/fixtures/Collection/FirstTest.php`:

```php
<?php

declare(strict_types=1);

use Illuminate\Support\Collection;

use function Psalm\Testing\assertType;

/** @param Collection<int, string> $items */
function first_of_items(Collection $items): void
{
    assertType('null|string', $items->first());
    $items->take('two'); // error: InvalidArgument "expects int, but 'two' provided"
}
```

- `// error: IssueType "text"` at the end of a line expects that issue on the line. On a line of its own it applies to
  the next line of code. The text is optional and matches any part of the message. Several issues on one line are a
  list: `// error: TaintedHtml, TaintedTextWithQuotes`.
- Any error without a marker fails the run, so a fixture without markers means "no issues here". Issues at `info`
  level are counted and do not fail.
- `assertType('T', $value)` compares the inferred type exactly. A call that Psalm never reaches fails the run, unlike
  a `@psalm-check-type-exact` in a place where Psalm ignores it.
- All fixtures of a suite share one symbol table, so keep class and function names unique (or use a namespace), and do
  not use a declaration of another fixture.
- Reuse the models in `tests/Application/app/Models/`. A model declared in a fixture is not registered, and scope calls
  on it misbehave.

### Versions and optional packages

Put `requires` lines above the first statement. When one does not hold, the fixture is reported as `SKIPPED`:

```php
<?php
// psalm-tester: requires laravel/framework >=13.20.0
```

- `requires laravel/ai >=1.0.0 <2.0.0` plus `requires trait Laravel\Ai\Promptable` gates a `laravel/ai` test. It runs in
  the laravel/ai CI jobs wherever the file is, and is skipped elsewhere.
- `requires php ^8.4`, `requires ext-redis` and `requires class Some\Name` work too.

## Running

```bash
composer test:type                                                       # every suite
composer test:type -- tests/psalm/default                                # one suite
composer test:type -- tests/psalm/default/fixtures/Auth                  # a directory
composer test:type -- tests/psalm/default/fixtures/PipelineTest.php      # one fixture
composer test:type -- --verbose tests/psalm/isolated                     # list the infos too
```

`composer test:type` is `composer psalm-tester -- run`. Use the Composer scripts rather than `vendor/bin/psalm-tester`: they set `COMPOSER=composer.fixture.json` (below) and pin
`ASSET_URL`, which the booted application reads.

Exit code 2 is a mismatch. 255 means that something was not checked: a fixture Psalm did not analyse, an `assertType()`
it never reached, a plugin that was not loaded, or a selection in which every fixture is skipped.

## Filling in expectations

Write `assertType('?', $value)` and `// error: ?`, then let psalm-tester fill in what Psalm reports:

```bash
composer psalm-tester -- bless tests/psalm/default/fixtures/Collection/FirstTest.php
```

It prints the diff, writes the file and reruns the suite. Review the result: it is what Psalm says today, not what is
right. It refuses to run in CI. Where only `CI` is set, as some terminals do, pass `--local`.

## Good to know

- **`*KnownLimitation.php`** pins the current, known-wrong output, and its docblock points at the caveat in the source.
  When a change closes the gap it fails, which is the signal to turn it into positive coverage.
- **Taint fixtures share one taint graph.** A test that only holds without the other fixtures goes to `isolated`. See
  [the de-duplication pitfall](../../docs/contributing/taint-analysis.md#testing-time-pitfall-psalms-per-sink-node-taint-de-duplication).
- **`composer.fixture.json`** in each suite is the `composer.json` Psalm looks for next to the config. Psalm counts a
  function as defined only if that file requires its package. It is not named `composer.json` because the plugin would
  then take the suite for the project root and boot Laravel from there.
- **`findUnusedCode` is off and `ClassMustBeFinal` is suppressed**, as the earlier `.phpt` tests never saw either. Cover dead code
  rules with a subprocess test in `tests/Unit/`.
