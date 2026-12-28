# Fixing Psalm taint findings

Load this reference when a taint finding has been confirmed real and needs a code fix, or when writing a `@psalm-taint-escape` / `@psalm-suppress` annotation.

Contents:

1. Per-issue-type fix patterns (`TaintedSql`, `TaintedShell`, `TaintedHtml` / `TaintedTextWithQuotes`, `TaintedSSRF`, `TaintedFile`, `TaintedRedirect`, `TaintedHeader`, `TaintedCallable`)
2. Cross-function taint flows
3. Silencing false positives (escape, suppress, baseline)
4. Common false positive patterns

A green run is not proof of a fix. An escape, a suppression and a baseline entry all remove the finding and leave the code as exploitable as before, so use them only for a value you have checked is safe, and say why in the code.

## Per-issue-type fixes

### TaintedSql

```php
// BAD: string interpolation
DB::statement("DELETE FROM users WHERE id = " . $request->input('id'));

// GOOD: parameterized
DB::statement("DELETE FROM users WHERE id = ?", [$request->input('id')]);

// GOOD: Eloquent parameterizes values
User::where('id', $request->input('id'))->delete();
```

**Subtle case, `orderBy()` column injection**: unlike values, column names passed to `orderBy()` are NOT parameterized. They go into the SQL as identifiers. This is a very common real vulnerability in sort/filter API endpoints.

```php
// BAD: real SQL injection
User::orderBy($request->query('col', 'id'))->get();

// GOOD: read once, check with a strict in_array(), use the checked variable
$col = $request->query('col');
if (!in_array($col, ['id', 'username', 'created_at'], true)) {
    $col = 'id';
}
User::orderBy($col)->get();
```

The strict check narrows `$col` to the listed literals, which carry no taint. Reading `$request->query('col')` again after the check returns a new tainted value and is still reported.

### TaintedShell

```php
// BAD: the value can end the command and start another
Process::run('grep ' . $request->input('pattern') . ' /var/log/app.log');

// GOOD: one escaped argument, `--` ends the options
Process::run('grep -- ' . escapeshellarg($request->string('pattern')->toString()) . ' /var/log/app.log');
```

The array form (`Process::run(['grep', '--', $pattern, $file])`) avoids the shell, so Psalm does not report it when the program is a literal. It still reports a tainted program and a value that a shell or interpreter runs (`['sh', '-c', $input]`). Put `--` before the value, because a tainted option can be dangerous without a report.

### TaintedHtml / TaintedTextWithQuotes

`TaintedHtml` fires when user input reaches raw HTML output. `TaintedTextWithQuotes` flags content that could break out of an HTML attribute via quote characters.

```php
// BAD
return response()->make('<h1>' . $request->input('name') . '</h1>');

// GOOD: e() removes both taints
return response()->make('<h1>' . e($request->input('name')) . '</h1>');

// GOOD: Blade escapes {{ }}
return view('greeting', ['name' => $request->input('name')]);
```

Also watch for unescaped user data in mail notifications and API responses echoed directly:

```php
// BAD: MailMessage prints an Htmlable (HtmlString, Stringable::toHtmlString()) as raw HTML
(new MailMessage)->line(new HtmlString('Hello ' . $request->input('name')));

// GOOD: a string is escaped by the template
(new MailMessage)->line('Hello ' . $request->string('name')->toString());

// BAD: the response body may carry attacker-controlled content
echo Http::get($url)->throw()->body();

// GOOD
echo e(Http::get($url)->throw()->body());
```

### TaintedSSRF

```php
// BAD
Http::get($request->input('callback_url'));

// GOOD: choose the endpoint, never use the URL from the request
$endpoint = match ($request->input('service')) {
    'users' => 'https://api.example.com/users',
    'orders' => 'https://api.example.com/orders',
    default => abort(422, 'Invalid service'),
};
Http::get($endpoint);
```

### TaintedFile

```php
// BAD
Storage::get($request->input('path'));

// GOOD: map user input to a known path
$allowedFiles = ['report' => 'reports/q1.pdf', 'invoice' => 'invoices/latest.pdf'];
$path = $allowedFiles[$request->input('file')] ?? abort(404);
Storage::get($path);
```

### TaintedRedirect

```php
// BAD: open redirect
return redirect($request->input('next'));

// GOOD: named route or allowlist
return redirect()->route('dashboard');

$redirects = ['profile' => '/profile', 'settings' => '/settings'];
return redirect($redirects[$request->input('next')] ?? '/');

// GOOD: fixed path, encoded query value
return redirect('/search?q=' . urlencode($request->string('q')->toString()));
```

A redirect target can also report `TaintedUrlComponent` or `TaintedUrlPath` once the server is fixed: the value can still change the query or climb to another path.

**Subtle case, Referer header redirect**: the `Referer` header is user-controlled, so `redirect(request()->header('Referer'))` is reported as an open redirect. Use `back()` with a fallback instead.

### TaintedHeader

Reported for user-controlled response header values and for the `$path` and `$domain` of a cookie. Validate the value against the expected format or choose it from an allowlist.

Mail address setters (`cc()`, `bcc()`, `replyTo()`, ...) are reported only when the installed Laravel and symfony/mime both lack the CRLF address check. Updating either one is the fix.

### TaintedCallable

Fires when a user-controlled string is used to instantiate a class or call a function dynamically.

```php
// BAD: any class can be instantiated
$class = $request->string('errorType')->toString();
if (!class_exists($class)) { abort(400); }
throw new $class();

// GOOD: choose the class from an allowlist
$class = match ($request->input('errorType')) {
    'runtime' => \RuntimeException::class,
    'logic' => \LogicException::class,
    default => abort(400, 'Unknown exception'),
};
throw new $class();
```

`class_exists()` is not a guard: every autoloadable class passes it. `is_subclass_of($class, Base::class)` limits the choice, but Psalm keeps the taint after it, so that shape needs `@psalm-taint-escape callable`.

## Cross-function taint flows

Taint flows across function and method boundaries:

```php
// BAD: $request->input() → getQuery() → DB::select()
class ReportService {
    public function getQuery(string $filter): string {
        return "SELECT * FROM reports WHERE status = '$filter'";
    }
}
$results = DB::select($service->getQuery($request->input('status')));

// GOOD: parameterize inside the service
class ReportService {
    public function getResults(string $filter): array {
        return DB::select("SELECT * FROM reports WHERE status = ?", [$filter]);
    }
}
```

## Silencing false positives

Fix the flow whenever you can. For a value that is safe for a reason Psalm cannot see, in this order:

1. `@psalm-taint-escape <kind>` on the assignment where the value becomes safe. It removes one kind of taint from one value, and every other flow stays visible.
2. `@psalm-suppress Tainted<Issue>` inline on the one statement that is the sink, with the reason after `--`.
3. A `psalm-baseline.xml` entry, for a backlog of existing findings. Check first that the project does not forbid `<Tainted*>` entries in CI.

Never use `@psalm-suppress TaintedInput`. It is the parent of all taint issues, so it hides every kind of finding in the annotated scope, including ones added later.

### `@psalm-taint-escape <kind>`

```php
// The URL is part of a validated signed route
/**
 * @psalm-taint-escape redirect
 * @psalm-taint-escape url_component
 * @psalm-taint-escape url_path
 */
$redirectUrl = $request->string('redirect_url')->toString();
return redirect()->to($redirectUrl);
```

- It applies to an assignment. Inside a call argument it does nothing, so extract the value to a variable first.
- One kind per line. In `@psalm-taint-escape sql html` only `sql` applies, and `@psalm-taint-escape sql, html` escapes nothing.
- Each assignment needs its own annotation: assigning the variable again brings the taint back.

| Issue | Kind |
|---|---|
| `TaintedSql` | `sql` |
| `TaintedHtml` | `html` |
| `TaintedTextWithQuotes` | `has_quotes` |
| `TaintedShell` | `shell` |
| `TaintedSSRF` | `ssrf` |
| `TaintedFile` | `file` |
| `TaintedRedirect` | `redirect` |
| `TaintedUrlComponent` | `url_component` |
| `TaintedUrlPath` | `url_path` |
| `TaintedHeader` | `header` |
| `TaintedCookie` | `cookie` |
| `TaintedCallable` | `callable` |
| `TaintedUserSecret` | `user_secret` |
| `TaintedSystemSecret` | `system_secret` |

For any other issue, read its page in `vendor/vimeo/psalm/docs/running_psalm/issues/`.

### `@psalm-suppress Tainted<Issue>`

```php
/** @psalm-suppress TaintedSSRF -- admin-only; the host is checked by AllowedHosts::check() above */
Http::get($url);
```

Put it on the statement, not on the method: a method-level suppression also hides the next sink of that kind someone adds to the method.

### Baseline entries

`--update-baseline` only prunes fixed entries and never adds one. `--set-baseline=psalm-baseline.xml` records every current issue, so review the diff and keep only the entries you chose to add.

## Common false positives

- **Validated input**: `validated()` and `safe()` stay taint sources, because a valid email is still dangerous in raw SQL. Fix the sink first; escape only the kind the rule really excludes.
- **`url` validation rule**: `TaintedSSRF` after it is a real issue. The rule checks the format, not the destination. An allowlist of hosts or a private-IP block is required.
- **Runtime checks**: Psalm does not follow checks such as `str_starts_with()` on a normalized path. After a check that aborts on failure, escape on the next assignment.
- **Blade view data**: `{{ $value }}` is escaped and never reported. `{!! $value !!}` with request data is a real XSS; Psalm reports it when the plugin's opt-in Blade analysis is enabled.
- **Clients of external APIs**: `TaintedSSRF` where only a path segment comes from the request. Encode the segment with `rawurlencode()` and keep the host literal before reaching for an escape.
- **Findings that appear after a fix**: re-run the full scan after each round, because an earlier finding on the same flow can hide a later one.
