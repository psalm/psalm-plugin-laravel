# Type tests

The type tests live here: plain PHP files that Psalm analyses as a project, checked by
[psalm/tester](https://github.com/psalm/psalm-tester/blob/0.2.0/README.md). This page has only what is special in this
repository. The rest is in its README and in
[Psalm's documentation of `psalm --test`](https://psalm.dev/docs/running_psalm/command_line_usage/#testing-what-psalm-reports).
Macros and stubs that several suites load are in [tests/Type](../Type/README.md).

## Suites

Each directory is a [suite](https://github.com/psalm/psalm-tester/blob/0.2.0/README.md#suites) with its own
`psalm.xml`: one Laravel boot and one analysis for all of its fixtures.

| Suite | For |
|---|---|
| `default` | inferred types and issues, on the Testbench fallback a package gets |
| `taint` | everything about taint: the same config with `runTaintAnalysis="true"` |
| `opt-in` | opt-in rules and other non-default plugin settings |
| `isolated` | taint tests that the fixtures of `taint` would hide or change, and one test that needs a run without a `Collection` subclass |
| `application` | what the plugin reads from the user's own application: boots the suite's `bootstrap/app.php` |

Put a test in the suite that turns on what it tests. A `Safe*` taint fixture in `default` passes without checking
anything. Add a setting to the opt-in suite rather than creating another suite, since each one boots Laravel again.

## Writing a fixture

Add a file under `fixtures/` of a suite, e.g. `tests/psalm/default/fixtures/Collection/FirstTest.php`:

```php
<?php // Collection::first() can be null, take() wants an int

declare(strict_types=1);

namespace App\Sandbox\CollectionFirst;

use Illuminate\Support\Collection;

use function Psalm\Testing\assertType;

/** @param Collection<int, string> $items */
function first_of_items(Collection $items): void
{
    assertType('null|string', $items->first());
    $items->take('two'); // error: InvalidArgument "expects int"
}
```

- The comment on the `<?php` line is the title. It is printed when the fixture does not pass, and `--filter` searches it.
- `// error: IssueType "text"` expects that error on its line. On a line of its own it applies to the next line of code.
  The text matches any part of the message. Several errors on one line are a list:
  `// error: TaintedHtml, TaintedTextWithQuotes`.
- An `// error:` marker matches errors only. An issue at `info` level neither matches a marker nor fails the run.
- Any error without a marker fails the run, so a fixture without markers means "no errors here".
- `assertType('T', $value)` compares the inferred type exactly, the members of an `object{...}` included. Use it for every
  type, not `@psalm-check-type-exact`, which Psalm ignores in some places without a word, and not `@psalm-trace`, whose
  marker also matches a longer type such as `T|null`.
- The first exception is a type with the `&static` of another class than the one around the call, such as
  `Collection<int, string>&static` in a class that is no `Collection`: `assertType()` reads `static` as the class around
  it. Trace the value in a list there, so that the closing brace ends the type:
  `$_w = [$x]; /** @psalm-trace $_w */ // error: Trace "$_w: list{...&static}"`, with the tag on a line of its own and no
  statement after it, or Psalm reports the trace on the line of that statement.
- The second exception is a test about whether a type variable is still open, as after `collect()`: `assertType()`
  resolves it first, while the same list trace prints it (`` `_0:T ``).
- A marker holds one part of the message, also of its second line. To expect two parts that are not next to each other,
  repeat the call and expect the other part there.
- Quote only the part of a message that the fixture proves, such as the expected type of a parameter or a name: Psalm
  rewords messages and prints types differently in minor releases. Stop before `, but ... provided` unless the
  provided type is the subject. For an incidental issue, fix the code or give the issue name only.
- All fixtures of a suite share one symbol table. Use a namespace of your own, and no declaration of another fixture.
- Reuse the models in `tests/Application/app/Models/`. A model declared in a fixture is not registered, and scope calls
  on it misbehave.

### Versions and optional packages

Put [`requires` lines](https://github.com/psalm/psalm-tester/blob/0.2.0/README.md#requirements) above the first
statement. When one does not hold, the fixture is skipped:

```php
<?php
// psalm-tester: requires laravel/framework >=13.20.0
```

- A `laravel/ai` test has the lines `requires laravel/ai >=1.0.0 <2.0.0` and `requires trait Laravel\Ai\Promptable`. It
  runs in the laravel/ai CI jobs wherever the file is, and is skipped elsewhere.
- Syntax of a newer PHP needs a line such as `requires php >=8.3`: CI runs the type tests on PHP 8.2 too.

## Running

```bash
composer test:type                                                       # every suite
composer test:type -- tests/psalm/default                                # one suite
composer test:type -- tests/psalm/default/fixtures/Auth                  # a directory
composer test:type -- tests/psalm/default/fixtures/PipelineTest.php      # one fixture
composer test:type -- --filter=pivot                                     # fixtures by path or title, a regular expression
composer test:type -- --verbose tests/psalm/isolated                     # list the skipped fixtures and the infos too
```

- `composer test:type` is `composer psalm-tester -- run`. Use the Composer scripts rather than
  `vendor/bin/psalm-tester`: they set `COMPOSER=composer.fixture.json` (below) and pin `ASSET_URL`, which the booted
  application reads.
- A run of a fixture, a directory or a `--filter` analyses only these files. Run the whole suite before you push, since a
  test can depend on what the other fixtures do to the taint graph.
- An expectation in a trait, or of an unused suppression, needs the whole suite. Add `--whole-suite` for it.
- [Exit codes](https://github.com/psalm/psalm-tester/blob/0.2.0/README.md#exit-codes): 0 is a pass, 2 a mismatch, 1 a
  wrong command. 255 means that something was not checked, for example when every selected fixture is skipped.

## Filling in expectations

Write `assertType('?', $value)` and `// error: ?`, then let psalm-tester
[fill in](https://github.com/psalm/psalm-tester/blob/0.2.0/README.md#bless-fixture----local) what Psalm reports:

```bash
composer psalm-tester -- bless tests/psalm/default/fixtures/Collection/FirstTest.php
```

It prints the diff, writes the file and runs the suite again. Review the result: it is what Psalm says today, not what is
right. It refuses to run in CI. Where only `CI` is set, as some terminals do, pass `--local`.

## Good to know

- **`*KnownLimitation.php`** pins the current, known-wrong output, and its docblock points at the caveat in the source.
  When a change closes the gap it fails, which is the signal to turn it into positive coverage.
- **Taint fixtures share one taint graph.** A test that only holds without the other fixtures goes to `isolated`. See
  [the de-duplication pitfall](../../docs/contributing/taint-analysis.md#testing-time-pitfall-psalms-per-sink-node-taint-de-duplication).
- **The session is one taint store.** A write under an unknown key reaches every session read of the suite, so give it a
  taint kind that no other session fixture of the suite sinks, as `isolated/fixtures/TaintedSessionArrayUnknownKeys.php`
  does.
- **`composer.fixture.json`** in each suite is the `composer.json` Psalm looks for next to the config. Psalm counts a
  function as defined only if that file requires its package. It is not named `composer.json` because the plugin would
  then take the suite for the project root and boot Laravel from there.
- **`findUnusedCode` is off and `ClassMustBeFinal` is suppressed** in every suite. Cover dead code rules with a subprocess
  test in `tests/Unit/`.
