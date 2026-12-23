---
title: Type Coverage
parent: Contributing
nav_order: 7
---

# Keeping self-analysis at 100% type coverage

Plugin self-analysis must report `Psalm was able to infer types for 100% of the codebase`; the Psalm workflow fails a pull request below that. List the files with mixed expressions:

```bash
composer psalm -- --no-progress --no-suggestions --stats 2>&1 | grep -E "mixed\)" | grep -vE '\b0 mixed'
```

Empty output means 100%, but also appears when Psalm itself failed, so confirm the run succeeded.

The counter fires on mixed expressions, mostly assignments to locals. Closure and function parameters do not count.

## Fix patterns

- **Inline a mixed value consumed once**: `return Reflector::reflect($repo->get($key));`.
- **Iterate mixed values with `array_map`, not `foreach`**: a `mixed` closure parameter does not count. Arrow functions capture by value, so keep `function () use (&$budget)` where by-reference state matters.
- **String and array callables in `array_map` count one mixed** and report no issue. Use a typed closure or a first-class callable (`strval(...)`).
- **Narrow a container lookup in a helper**: a mixed argument to a `mixed` parameter does not count, so `return $this->asFactory($container->make('view'));` works (`asFactory()` in `src/Blade/BladeBootstrapper.php`).
- **Narrow a needed local with `assert()` or an early exit.** A ternary or a positive `if ($x instanceof Factory)` guard does not remove the count.
- **`@psalm-var mixed` does not help**: it silences `MixedAssignment`, but the counter still fires. Use it only when restructuring is impossible.
- **`@psalm-suppress MixedAssignment` is banned**, and self-analysis has no baseline file and must not get one.
- **A value stored in `try` for use after the catch counts when mixed.** Consume it inside the `try` when the inner call cannot throw (comment why), as `ConfigKeyResolver::warm()` does.

## Locating the expression

`--stats` prints only per-file counts. To get lines, back up `vendor/vimeo/psalm/src/Psalm/Internal/Codebase/Analyzer.php` and add this at the top of `incrementMixedCount()`:

```php
foreach (debug_backtrace() as $frame) {
    foreach ($frame['args'] ?? [] as $arg) {
        if ($arg instanceof \PhpParser\Node) {
            file_put_contents('/tmp/mixed.log', $file_path . ':' . $arg->getStartLine() . "\n", FILE_APPEND);
            break 2;
        }
    }
}
```

Run `vendor/bin/psalm --no-cache --threads=1 --no-progress --stats <file>`, then read the log (a file, because forked workers swallow stdout). It lists every increment, including ones a guard later removes. Restore the backup.
