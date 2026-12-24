<!--
Title: `<type>(<scope>): <description>`, for example `fix(collections): keep the remaining keys after Arr::pull()`.
Types and rules: CONTRIBUTING.md, "Pull requests".

Keep the description short: what changes for plugin users, shown with code.

1. One sentence naming the change as a user sees it (false positive, missed issue, wrong inferred type, crash).
2. Before: code from a type test of this PR that fails without the change, with what the base branch reports.
3. After: only the lines whose result changes.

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

No code example fits (CI, docs, performance)? One plain sentence instead.
Leave out background, implementation details, test lists and checklists: the diff shows them.
End with "Fixes #123" for each issue this PR fully fixes, otherwise "Refs #123".
-->
