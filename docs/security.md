---
title: Security (Taint) Checks
nav_order: 6
---

# Security (Taint) Checks

Security scanning runs automatically alongside type analysis, no extra configuration needed.

## Trust model: analysis runs your code

Analysis is not a read-only scan. A run with this plugin executes much of the analyzed repository's PHP, so whoever controls the checked-out tree controls what `vendor/bin/psalm` runs. Treat it like `php artisan` or `phpunit`.

What runs:

* Psalm itself: the project's Composer autoloader (including `autoload.files`), the `autoloader` file and the plugin classes listed in `psalm.xml`.
* The app bootstrap: `bootstrap/app.php`, `.env`, every `config/*.php`, and `register()` and `boot()` of app and package providers (every discovered vendor provider when the Testbench fallback boots a package).
* Container resolution: `make()` is called for every registered binding, so each binding closure and constructor runs once. `php artisan` does not do this.
* Eloquent metadata: each model is instantiated without its constructor, trait `initialize*()` methods run, and userland `getCasts()` and `getTable()` overrides are called.
* Translation files (`lang/**/*.php`) for literal keys, and with `<blade />` the app's `Blade::directive()`, `Blade::if()` and precompiler callbacks. Psalm's cache is read back with `unserialize()` and the Blade manifest with `include`, so the cache directory is trusted input too.

The plugin never handles an HTTP request, runs middleware or controllers, or sends a query, and migrations and schema dumps are parsed, not run. The project code above can still do anything, including opening a database connection, calling the network and writing files.

Recommendations:

* Never run it on an untrusted checkout outside a sandbox. Apply the same rule you apply to running that repository's tests.
* AI agents: do not auto-approve `vendor/bin/psalm` for branches the agent did not write. Permission to run Psalm amounts to permission to run `artisan`. Run it sandboxed, without secrets or network access.
* CI: trigger on `pull_request`, never on `pull_request_target` or `workflow_run` with the pull request head checked out and secrets available. The bundled workflow template's `permissions: {}`, `persist-credentials: false` and blocking `egress-policy` limit what a hostile checkout can reach.
* Never restore a Psalm or plugin cache written by an untrusted run. The bundled template saves the cache from the default branch only, which is a security property and not just a cache budget choice.
* Keep real secrets out of the `.env` that CI analysis loads. The plugin types config values by shape and never copies a value into an issue message or report, but the project code that reads the environment still runs.

## What it detects

| Vulnerability   | OWASP    | Examples                                                      |
|-----------------|----------|---------------------------------------------------------------|
| SQL Injection   | A03:2021 | `DB::statement()`, `DB::unprepared()`, raw query methods      |
| Shell Injection | A03:2021 | `run()`, `start()` and `command()` on the `Process` facade, on an injected `Process\Factory` and on `PendingProcess`. An argument list with a fixed program (`['git', 'log', $input]`) is reported only when it visibly runs a shell or interpreter (`['sh', '-c', $input]`) |
| XSS             | A03:2021 | `Response::make()` with unescaped content                     |
| XSS (Blade templates) | A03:2021 | Opt-in with `<blade />`: unescaped `{!! $userInput !!}` output, view data and class component properties. [`<plainTextView>`](blade.md#plain-text-templates) exempts only the designated template's text output, not explicit HTML sinks. See [Blade coverage](blade.md#security-coverage) |
| Unsafe reflection (CWE-470) | A03:2021 | Request input used as an Eloquent relation name (`with()`, `load()`, `loadMissing()`, `whereHas()`, `withCount()`, ...) or as a container class (`app()`, `make()`), reported as `TaintedCallable`. See [Relation names](#relation-names-cwe-470) |
| Header Injection | A03:2021 | `Response::make()`, `response()`, and `new Response()` with user-controlled header values; mail sender/recipient addresses (`Mailable` `from()`, `to()`, `cc()`, `bcc()`, `replyTo()`; `MailMessage` `from()`, `cc()`, `bcc()`, `replyTo()`), reported only when the installed Laravel (below 12.60, or 13.x below 13.10) and symfony/mime (below 6.4.40, 7.4.12 or 8.0.12) both lack the CRLF address check from CVE-2026-45067 |
| SSRF            | A10:2021 | `Http::get()`, `head()`, `post()`, `put()`, `patch()`, `delete()`, `send()` and `query()` (Laravel 13.19+) with user-controlled URLs, on the facade and on `PendingRequest` |
| File Traversal  | A01:2021 | `Storage::get()`, `File::delete()` with user-controlled paths |
| Open Redirect   | A01:2021 | `redirect()`, `Redirect::to()`, `away()`, `intended()` and `response()->redirectTo()` with user-controlled URLs, reported as `TaintedRedirect` |
| Insecure Cookie | A05:2021 | `cookie()`, `Cookie::make()`, `forever()` and `$response->cookie()` with `secure: false`, reported as `InsecureCookie` |
| Crypto misuse   | A02:2021 | Tracks encryption/hashing taint escape and unescape           |
| Timing attack   | A02:2021 | Secret compared with `===`, `<=>`, `strcmp()` (CWE-208), reported as `TaintedTimingComparison`. See [Timing-safe comparisons](#timing-safe-comparisons-cwe-208) |
| Personal data in logs | A09:2021 | Opt-in: Eloquent attributes marked with `@psalm-taint-source pii $attribute` reaching `Log::info()` and the other `Log` level methods, `Log::withContext()`, `Log::shareContext()`, `Context::add()`, `logger()`, `info()`, a PSR-3 logger or `error_log()`, reported as `TaintedPii` (CWE-532). See [Personal data in logs](#personal-data-in-logs-cwe-532) |
| Prompt injection | LLM01:2025 | `laravel/ai` prompt sinks: agent prompts, messages, media, documents, reranking, classification, and tool descriptions. See [LLM integration](#llm-integration) |
| LLM output reuse | LLM01:2025 | `laravel/ai` model-output and tool-result sources: response text, reasoning, structured output, streamed deltas, transcripts, and classification answers |

`UploadedFile::getClientOriginalExtension()` is deliberately not a `file` source: Symfony's `File::getName()` and `UploadedFile::getClientOriginalExtension()` yield a slash-, backslash-, and dot-free extension, which cannot form a traversal segment.

`UploadedFile::clientExtension()` is deliberately not a taint source. The client chooses the MIME lookup key, but Symfony returns a value from the application's configured MIME registry. This avoids false positives for generated upload filenames; applications that populate that registry from untrusted data must model that boundary separately.

Inline validation returns request input, so the arrays from `$request->validate([...])` and `$request->validateWithBag($bag, [...])` are taint sources on `Request`, `FormRequest` and every subclass of them. Each field keeps the escape of its own rule: `integer` clears `$data['id']`, and `email` clears `$data['email']` for headers. A field whose rule can't be read statically, or that has nested rules (`items.*.id`), stays fully tainted. When the rules are not a literal array, spread another one, or have a key that can't be told (`*.name`, `0.name`, `v1\.name`, a variable), the whole array is tainted and no rule escape applies.

Closure-returning helpers pass the closure's taint to their return value, so `echo DB::transaction(fn () => (string) $request->input('x'))` is reported like a direct echo of the input. Covered: `value()`, `rescue()`, `retry()`, `once()`, `with()` and `DB::transaction()` (also on a connection). `with()` passes on only the closure's result, never its first argument, because a supplied callback replaces that argument in the result. Not covered: `transform()`, and `Context::remember()`. The cache helpers (`Cache::remember()`, `rememberForever()`, `sear()`, `flexible()` and the same methods on a `Cache\Repository`) deliberately do not propagate: apps cache config values and decrypted secrets far more often than request input, and propagating flagged every read of such a cached value.

Collections (`Support\Collection`, `LazyCollection`, `Eloquent\Collection`, `Enumerable`) keep the taint of their items through chains and callbacks, so `$request->collect('ids')->filter()->implode(',')` is as tainted as the input itself. The covered callbacks get the taint of the items, also those that only test, group, compare or sum them (`every()`, `groupBy()`, `sortBy()`, `sum()`). The taint of what they return is in the result: `->map(fn (User $user) => $user->email)` returns personal data when `$email` is marked, and `->map(fn ($name) => e($name))` returns escaped names. Each call has its own taint, so one tainted collection does not taint another, unless both are given the same closure (see below).

Limitations of collections:

* False positives: `get('b')`, `value('b')`, `pluck('b')` and the result of `put('b', $value)` do not tell keys apart, so one tainted key taints all of them (`all()['b']` does tell them apart on a literal array). The key parameter of a callback gets the taint of the items too. `implode()`, `max()`, `min()` and `duplicates()` with a callback that escapes its argument are still reported: use `->map(...)->implode(...)`. A closure or function given to several collections shares its taint between them: write the closure inline in each call. A key that is also the name of a function in your project (`sortBy('label')`) is read as that function.
* Also reported, although the result is safe: `except('email')`, `only('id')` and `select()` keep the taint of the fields they remove. `toJson()` and `toPrettyJson()` ignore the `JSON_HEX_*` flags, and `escapeWhenCastingToString()` is not read as an escape. In `reduce()` both parameters of the callback get the items and the initial value, so `reduce(fn ($html, $name) => $html . e($name), '')` is reported: use `->map(fn ($name) => e($name))->implode('')`.
* Changes in place: a value written into a collection held in a variable is lost (`$items->push($input); $items->first()`), and a `transform()` that escapes the items does not clear the variable. The fluent form (`$items->push($input)->first()`) works.
* After a check that the collection is not empty, `first()` reports nothing: `if ($items->isNotEmpty())`, `if (! $items->isEmpty())` and the early return `if ($items->isEmpty()) { return; }`. `last()` reports nothing after `isNotEmpty()` only.
* Not tracked: builtin functions as callbacks (`map('trim')`, `map(trim(...))`), the callback of `contains()`, `times()`, `when()` and `unless()`, `mapInto()`, `pipeInto()`, `pipeThrough()`, `reduceInto()`, `reduceSpread()`, higher-order messages (`$items->map->name`), callbacks given to `pluck()`, an array of callbacks given to `sortBy()`, callbacks that get keys (`sortKeysUsing()`, `diffKeysUsing()`), `pluck()` of a marked model attribute, the `$default` of `LazyCollection::value()`, a first-class callable given as `$default` (`first(null, fallback(...))`, a closure works), and the keys that `keyBy()` and `groupBy()` build from the items.

Artisan commands, migrations and seeders print to a terminal, not an HTML page, so their `echo`/`print`/`printf()`/`var_dump()` output is not reported as `TaintedHtml` or `TaintedTextWithQuotes` (Psalm 7's `@psalm-cli-only`, applied to `Illuminate\Console\Command`, `Illuminate\Database\Migrations\Migration`, `Illuminate\Database\Seeder` and every subclass of them, so overriding their methods, such as `Migration::getConnection()`, is not reported as `CliOnlyCall` either). The top-level code of two kinds of files, and the closures in it, counts as command-line code too: a migration file (one that returns `new class extends Migration`, in any directory) and the app's `routes/console.php`. They may call CLI-only code without `CliOnlyCall`. Code guarded by `Application::runningInConsole()` (also through the `App` facade and the `Illuminate\Contracts\Foundation\Application` contract, for example `ServiceProvider::$app`) counts as command-line code as well: inside `if ($this->app->runningInConsole()) { ... }` the same output is not reported as `TaintedHtml`, and CLI-only calls such as `AboutCommand::add()` are not reported as `CliOnlyCall`. The guard is accepted as stated even though `APP_RUNNING_IN_CONSOLE` can override it at runtime. Values stay tainted for every other sink, and printed secrets are still reported. Not covered: trait methods, functions and classes declared in those files, a console routes file with another name, scheduled closures, and overrides of methods declared by Symfony's `Command` (such as `getHelp()`). Known gap: a command run through `Artisan::call()` during an HTTP request writes raw `echo` output into the response.

## Relation names (CWE-470)

Eloquent calls every relation name as a method on a new model, and only afterwards checks that the result is a `Relation`. A name that is not a relation falls through `Model::__call()` to the query builder, so a request that picks the name picks the builder method: `?include=truncate` passed to `with()` runs `TRUNCATE TABLE` before Laravel throws. This is the mechanism behind [GHSA-5wcm-3v2w-8362](https://github.com/laravel/framework/security/advisories/GHSA-5wcm-3v2w-8362) in `JsonApiResource`. Laravel fixed that resource, not the eager loader, so application code that passes request input to these methods is still exposed on every Laravel version.

```php
$query->with(explode(',', $request->input('include')));  // TaintedCallable
```

Every relation-name parameter is a `callable` sink:

* Eager loading: `with()` (also a string second argument), `withOnly()`, `getRelation()`, the keys of `setEagerLoads()`, and `load()`, `loadMissing()`, `loadCount()`, `loadAggregate()`, `loadMax()`, `loadMin()`, `loadSum()`, `loadAvg()`, `loadExists()`, `fresh()` on a model or an Eloquent collection.
* Polymorphic loading: `loadMorph()` and `loadMorphCount()` (model and collection), `loadMorphAggregate()`, `loadMorphMax()`, `loadMorphMin()`, `loadMorphSum()`, `loadMorphAvg()`. Both the morph relation name and the nested names are sinks. The morph relation is read like a property, which calls the method of that name when the model's own class or a trait declares one (not a method of the `Model` base class or of the query builder). Known false positive: the nested names come in an array keyed by morph class, and a request-chosen key is reported too, although Laravel only uses it to look up the class.
* Existence queries: `has()`, `whereHas()`, `doesntHave()`, `whereDoesntHave()`, `withWhereHas()`, the `*Morph()` variants, `whereRelation()`, `withWhereRelation()`, `whereDoesntHaveRelation()`, `whereMorphRelation()`, `whereMorphDoesntHaveRelation()`, `whereMorphedTo()`, `whereNotMorphedTo()`, and their `or*` forms.
* Aggregates: `withCount()`, `withAggregate()`, `withMax()`, `withMin()`, `withSum()`, `withAvg()`, `withExists()`.
* Named relations: the `$relationshipName` of `whereBelongsTo()` and `orWhereBelongsTo()`, and `$model->through()`.
* Dynamic attribute reads: `$model->{$name}`. A name that is not an attribute calls the model method of that name, unless the `Model` class itself declares it (a trait method such as `markEmailAsVerified()` runs). A dynamic method name (`$model->{$name}()`) is reported by Psalm itself.

The sinks apply on a builder, through `Model::query()`, static model calls (`Post::with()`), and relation calls (`$user->posts()->with()`).

Fix it with an allowlist the analyzer can read. Each of these narrows the value to names the code wrote, which clears the taint:

```php
in_array($include, ['author', 'comments'], true)  // then with($include)
match ($include) { 'author' => 'author', 'comments' => 'comments', default => abort(400) }
Include::from($include)->value                    // a backed enum of relation names
$request->validate(['include' => 'in:author,comments'])
array_intersect(['author', 'comments'], $requested) // allowlist first: the result keeps its values
```

`array_intersect($requested, $allowlist)` is still reported, because the result keeps the values of its first argument, the request input. Packages that validate includes for you, such as `spatie/laravel-query-builder` (`allowedIncludes()`), keep the request out of these calls in your code, so nothing is reported.

Not covered:

* A relation name in the second or later positional argument of `load()`, `loadMissing()`, `loadCount()`, `fresh()`, static `Model::with()`, `withCount()`, `Eloquent\Collection::load()`, `loadMissing()` and `fresh()`, and the third or later one of `Builder::with()` (`$author->load('comments', $name)`). Laravel reads extra arguments as more names, but they have no parameter to carry the sink.
* `whereAttachedTo()` / `orWhereAttachedTo()` and `PendingHasThroughRelationship::has()` (`$user->through('posts')->has($name)`): their signatures changed within the supported Laravel versions.
* `MorphTo::morphWith()` / `morphWithCount()` (`morphWith([Post::class => $includes])`): Laravel passes the stored names to `with()` / `withCount()`, but a sink there would report the morph-class keys too (see the false positive above).
* Other attribute reads that resolve relations: `$model->getAttribute($name)`, `$model[$name]`, `data_get($model, $name)`, `$model->only($names)`, and collection key paths over models (`pluck()`, `sortBy()`, `groupBy()`).

## HTML and JSON escaping

`json_encode()` with literal HEX flags is treated as an escape. `JSON_HEX_TAG` with `JSON_HEX_AMP` clears the html taint (`TaintedHtml`, handled by Psalm itself): the output can no longer contain `<`, `>` or `&`. `JSON_HEX_APOS`, `JSON_HEX_QUOT` and `JSON_HEX_AMP` together clear the quoted-text taint (`TaintedTextWithQuotes`), because every `'`, `"` and `&` in the payload is encoded as `\u0027` / `\u0022` / `\u0026`. Any one missing keeps it: without `JSON_HEX_QUOT` a `"` becomes `\"` (a backslash escapes nothing in HTML), and without `JSON_HEX_AMP` an attribute decodes a payload `&quot;` or `&lt;` back to `"` or `<`. The Blade `@json($value)` directive defaults to all four HEX flags, so it reports nothing. Flags the analyzer cannot prove literal (a variable of unknown value, `(int) $request->input()`, a spread argument) and calls without these flags stay fully reported.

Known blind spot: `json_encode()`'s own `"` delimiters can break out of a double-quoted attribute or quoted JavaScript string, even when HEX flags escape the payload characters, so `<div data-x="@json($value)">` is an unreported attribute breakout. Scalar test data can hide it: ints, bools and null encode bare and render fine. Single-quoted attributes (`data-x='@json($value)'`) and `<script>` blocks are safe with these flags. `@js($value)` / `Js::from($value)` is a complete JavaScript expression (never wrap it in quotes) that fits a script or a double-quoted attribute.

## HTTP response exceptions: `ResponseFactory::make()` and `new Response()`

`ResponseFactory::make()`, the `response()` helper's direct 3-argument form,
and the `Illuminate\Http\Response` constructor all report XSS for unescaped
content because their default response is HTML. All three also sink their
`$headers` argument as `header`: a tainted header value lets an attacker
inject or override response headers (for example a `Content-Disposition`
filename), independent of the content sink below. The attachment/content-type
exemption applies only to the `TaintedHtml` content finding and never
suppresses a genuinely tainted header value.

For `ResponseFactory::make()` (in its direct, contract, and facade forms) and
the `Illuminate\Http\Response` constructor, the XSS finding is dropped for a
positional call whose headers array proves either that the browser downloads
the response instead of rendering it, or that the declared content type is
never sniffed as HTML. It is dropped as it is reported, so no other flow
through the same code is affected. The `response()` helper's direct 3-argument
form is not part of this exemption and always keeps its XSS finding.

The proof is deliberately syntactic, never control-flow aware. Two independent
checks over the header entries; either alone is enough:

- **Attachment disposition.** A literal `Content-Disposition: attachment`
  value, or an interpolated or concatenated value whose literal leading part
  already contains the `attachment;` token: nothing after a literal parameter
  separator can retract it. Control characters other than a horizontal tab
  keep the finding, since a runtime that drops the header serves the response
  as HTML. Parameters after the token are not validated.
- **Safe content type.** A literal, well-formed `Content-Type` that does not
  contain `html`, `xml` (XML can carry an XHTML-namespaced `<script>`) or
  `script` (the JavaScript media types), is not `multipart/*`, and is not one
  of the sniffing escapes `unknown/unknown` and `application/unknown`. Every
  other well-formed type is exempt, vendor download types included; parameters
  after the first `;` are discarded.

The headers array may be written inline or held in a local variable assigned
exactly once, as a plain statement before the call, and never reassigned,
mutated, passed elsewhere, or captured. Anything the proof cannot see keeps
the finding: `$$x`, the `extract()` family in the same scope, dynamic or
duplicate or underscore-spelled headers (names are folded the way Symfony
folds them), a malformed content type, and every named-argument call. The
exemption applies to the concrete factory, its contract, the
`Illuminate\Support\Facades\Response` facade (intersections included), and a
direct `new Illuminate\Http\Response(...)`. The root `\Response` alias and
custom classes with a `make()` method keep the sink. A receiver typed as the
factory or its contract is trusted to apply its headers argument; an
implementation that silently discards it violates that contract and is out of
scope.

One accepted gap. All `make()` calls in a project meet at a single taint graph
node (and, separately, all `new Response()` calls meet at their own), and
Psalm walks each node once, so it already reports only the shortest flow
reaching it and discards the rest. When that shortest flow is the exempt one,
the call reports nothing at all instead of reporting one of its flows. The
longer flows are discarded whether or not the exemption applies, so this costs
no coverage relative to running without the plugin.

## Timing-safe comparisons (CWE-208)

Comparing a secret with `===`, `strcmp()`, `in_array()` or another variable-time
comparison leaks it byte by byte to an attacker who can measure response time.
Psalm reports it as [`TaintedTimingComparison`](https://psalm.dev/docs/running_psalm/issues/TaintedTimingComparison/);
the plugin tells Psalm which Laravel values are secrets. Fix it with `hash_equals()`.

```php
$user->getAuthPassword() === $given;            // TaintedTimingComparison
hash_equals($user->getAuthPassword(), $given);  // no issue
```

* **Laravel sources.** `getAuthPassword()`, `getRememberToken()` and the `decrypt()` helper. `Crypt::decrypt*()` and `Encrypter::decrypt*()` are not sources.
* **Your own secrets.** Add `secret_key` next to `user_secret`: `@psalm-taint-source secret_key` on a function, `@psalm-taint-source secret_key $attribute` on a model (tag rules: [Personal data in logs](#personal-data-in-logs-cwe-532)). `user_secret` alone is not timing-checked, and `secret_key` alone is not reported at `echo` or `md5()`.

Not reported:

* An operand that holds no string (`decrypt($payload) === []`, `(int) $data['id'] === $id`), or a literal (`$token === null`, `$type === Foo::class`): nothing about the secret leaks byte by byte.
* A secret that arrives through an argument or a property, unless it is compared with user input.
* Ordering with `<`, `<=`, `>` and `>=`.

Upgrading: earlier plugin versions reported these comparisons as `TaintedUserSecret` or `TaintedSystemSecret`. Baseline entries and suppressions of those issues at a comparison are stale: remove them, then fix the comparison or suppress `TaintedTimingComparison`. Psalm can also report `TaintedStackTrace` when `hash('sha256', $user->getAuthPassword())` reaches a parameter that stack traces print, and `TaintedTimingComparison` at comparisons the plugin did not watch before (`in_array()`, `str_starts_with()`, `switch`).

## Personal data in logs (CWE-532)

Mark the model attributes that hold personal data with a class-level tag on the model, one tag per attribute:

```php
/**
 * @psalm-taint-source pii $email
 * @psalm-taint-source pii $phone
 */
final class User extends Model {}
```

Every read of a marked attribute (`$user->email`, `$this->email` inside the model, `$user?->email`, and reads naming it with a literal string: `$user->{'email'}`, or `$user->$key` where `$key` is `'email'`) is then a `pii` source, and Psalm reports `TaintedPii` where it reaches a log: the `Log` facade level methods (message and context), `Log::withContext()` and `Log::shareContext()`, the `Context` facade and `context()` repository methods that add data to every log (`add()`, `addIf()`, `push()`, `remember()`, `scope()`), `logger()`, `info()`, any `Psr\Log\LoggerInterface` method, `error_log()`, and Psalm's other personal-data sinks. Output to a page or response is not reported, since personal data may be shown to its owner. Hidden context (`Context::addHidden()`) is not reported either: Laravel keeps it out of logs.

Marking attributes is opt-in: without a tag no attribute is a source. The `Log` facade, `logger()` and `info()` sinks apply to every project, so a value already carrying Psalm's `pii` taint (a function or property marked `@psalm-taint-source pii` in your own code) is now reported when it reaches them too.

The `Log` facade and PSR-3 logger sinks come from Psalm's library stubs, so they need `loadLibraryStubs` left enabled in `psalm.xml` (the default). The plugin stubs `logger()` and `info()` itself.

* **Any attribute.** Schema columns, accessors, casts and `@property` attributes all count: the mark names the attribute, whatever its type.
* **Inheritance.** A subclass inherits its parents' marks. `@psalm-taint-source none $phone` on a subclass opts it and its own subclasses out of an inherited mark; the nearest declaration wins. A kind tagged for the same attribute in the same docblock wins over `none`, in either order.
* **Models only.** The tag is read on classes extending `Illuminate\Database\Eloquent\Model`. On any other class or on a trait it has no effect.
* **Tag syntax.** One tag per line, `@psalm-taint-source <kind> $attribute`, where the kind is a single taint name (`pii`, `user_secret`, `secret_key`, or a custom name such as `user-data`). Complements (`~html`) and conditional taints are not read. A tag quoted in prose is ignored.
* **Function arguments.** Psalm also reports a marked value passed to a parameter of your own functions and methods, because PHP 8.2+ stack traces print arguments. Mark such a parameter `#[\SensitiveParameter]` to keep it out of traces and the report.

Not sources, so a log reached through them is not reported:

* `$user->getAttribute('email')` and `$user['email']`.
* Attributes whose name in the tag has non-ASCII characters: the tag is not read.
* Reads on a receiver typed as a template param (`@template T of User`, then `T $user`) or as an intersection (`HasName&User`). A plain class, a union of classes and a nullable class (`?User`) are resolved.
* The whole model: `toArray()`, `toJson()`, `(string) $user`, or the model returned as JSON.
* Values read without the model: `pluck('email')`, `value('email')` and query builder rows.

## LLM integration

Applies to projects using `laravel/ai`, which must satisfy `>=1.0.0 <2.0.0`; other versions, including 0.11.x, are unsupported: the integration stays disabled and the plugin contributes nothing (no stubs, handlers or issue policy). Projects without a supported package pay nothing. Prompt-injection and model-output findings are errors by default; `findPromptInjection` only controls the former.

### Sources and sinks

* **Prompt sinks.** Untrusted input reaching a sink is reported as `TaintedLlmPrompt`. Set [`findPromptInjection`](config.md#findpromptinjection) to `false` only to suppress this issue; an explicit issue handler still wins, and `true` cannot bypass the version gate.
* **Model-output sources.** Model output reaching SQL, HTML, a shell command, and the like is reported as the ordinary `Tainted*` issue with the ordinary fix (parameterize or escape). `findPromptInjection` does not affect these. This models indirect prompt injection, where the payload arrives through a page, document, or tool result the model read.

Sink kinds (one example each):

* **Prompting an agent.** `$agent->prompt($input)`.
* **Ad-hoc agents, messages, and tools.** `agent()` instructions, `new UserMessage($input)`.
* **Prompt mutation.** `PendingStep::withInstructions()` inside middleware.
* **Classification questions.** `Classification::of($question)`.
* **Media and document factories.** `Image::of($description)`.
* **Tool descriptions.** `SimilaritySearch::withDescription()`.

Source kinds (one example each):

* **Response text.** `AgentResponse::$text`, including its string cast.
* **Reasoning.** `TextResponse::$reasoning`.
* **Structured payloads.** `StructuredAgentResponse::$structured`, and `$response['field']`.
* **Streamed deltas.** `TextDelta::$delta`.
* **Transcripts.** `TranscriptionResponse::$text` (and its string cast). The audio was supplied by a
  user, so the transcript is attacker-authored text a speech model merely re-typed.
* **Classification answers.** `ClassificationResponse::answer()`.
* **Tool arguments.** `Tools\Request` reads inside a tool, such as `$request['task']`.
* **Tool results.** `Contracts\Tool::handle()` returns a source so tool output keeps flowing into
  later prompt sinks.

This is a summary. The authoritative, current lists are the taint annotations under
`stubs/integrations/laravel-ai/` and `TAINTED_PROPERTIES` in
`src/Handlers/Ai/LlmOutputTaintHandler.php`.

### Marking prompt-guard middleware as trusted

For middleware authors (a guard library, or an app with its own guard): use this when your
middleware genuinely stops prompt injection before the prompt reaches the provider, so users need
not suppress the finding by hand. Two phpdoc annotations:

1. On the guard, annotate `handle()` with `@psalm-taint-escape llm_prompt` and `@psalm-flow ($step) -> return`. `laravel/ai` calls
   `handle(PendingStep $step, Closure $next)` once per generation step on each non-closure
   middleware entry (a class-string entry is resolved through the container first).
2. On the agent's unchanged `middleware()` method, declare a `@return` naming your guard class:
   `@return list<PromptGuard>` (`@return list<class-string<PromptGuard>>` works too). The agent
   must implement `HasMiddleware` (inherited counts); otherwise `laravel/ai` never calls
   `middleware()`.

What it does: `TaintedLlmPrompt` stops being reported for `prompt()` and `stream()` on that agent.
Every other taint kind keeps flowing, so the same value reaching SQL, HTML, or a shell command is
still reported.

The `@psalm-flow` line does not affect the exemption, which reads only the escape. Include it
anyway: an escape with no `@psalm-flow` leaves the return value carrying no taint at all, not just
no `llm_prompt` (see
[the pairing rule](contributing/taint-analysis.md#critical-rule-always-pair-psalm-taint-escape-with-psalm-flow)),
so a direct caller of the guard would read a fully clean value when the body is not visible to Psalm.

Not exempted (the finding keeps reporting):

* **Closure middleware.** The guard lives in the closure body, which no declared type describes.
  Write the guard as a class.
* **No `@return` on `middleware()`.** A bare `array` names nothing to check.
* **An escape anywhere but `handle()`.** `laravel/ai` never calls `__invoke()` on a middleware
  object, so a guard whose `handle()` is unannotated does not exempt, even if `__invoke()` carries
  the escape. The same applies to a guard class whose analysed subclass overrides `handle()`
  without the annotation.
* **An agent whose `middleware()` a subclass replaces.** The call site only names the parent, and
  the subclass could run a different stack. Calling on the subclass directly is still exempt when
  it keeps the guarded stack.
* **Agents that remember conversations.** This is intended, not a limit of the annotation. An agent
  remembers conversations when it uses the `Concerns\RemembersConversations` trait (anywhere up its
  parent chain), implements `Contracts\RemembersConversations`, or has an analysed subclass that
  adds either. `laravel/ai` then names each new conversation with a second model call carrying the
  first 500 characters of the raw prompt, and that call runs no agent middleware, so the guard never
  sees it. Setting `ai.conversations.generate_title` to `false` removes the second call, but the
  plugin cannot read that setting: suppress the finding explicitly once you have turned title
  generation off.
* **`queue()` and `broadcast*()`.** They run the same pipeline but are not exempted yet.

The exemption is a declaration the plugin trusts, not proof that a payload is neutralised or that a
guard blocks rather than logs. It is bounded by what the analysis can see: the middleware list comes
from the declared `@return` type, not the method body (so an empty-array body still exempts, and a
template bound such as `class-string<T>` names no guard and does not), and subclasses outside the
analysed project (a library consumer's own) or container bindings that swap a class-string entry are
invisible. Mechanics: the docblock of `src/Handlers/Ai/PromptGuardTaintHandler.php`.

### Limitations

Each is an upstream limitation rather than a judgement that the flow is safe, so treat it as a blind spot when reviewing.

* **Return-value sinks.** `Tool::description()` and `Agent::instructions()` are not covered: Psalm's `@psalm-taint-sink` matches parameter names only. Tracked in [#484](https://github.com/psalm/psalm-plugin-laravel/issues/484).
* **Prompt macros.** Prompt taint is not tracked through the `AiServiceProvider` macros `Str::summarize()`, `Stringable::summarize()`, `Stringable::toAudio()`, `Str::decide()`, `Stringable::decide()`, `Collection::decide()` and `Collection::rerank()`: a macro is a `Macroable` pseudo-method with no per-method docblock on which to attach an `llm_prompt` sink, so `Str::summarize($request->input('d'))` and `collect($items)->rerank('name', $query)` report nothing even when the argument is tainted. Call the underlying `Classification::of()`, `Audio::of()`, `Reranking::of()` (`PendingReranking::rerank()` is sunk when called directly) or an agent's `prompt()` where the input is untrusted.
* **Citation collection reads.** `StreamableAgentResponse::$citations` is a registered source, but a method called directly on the property (`$response->citations->first()`) loses the taint. A `foreach` over the property is reported, and so is a read through a variable (`$citations = $response->citations`).

Reading a single element back out of an array-typed source is covered. Both the `$structured` property and the `toArray()` return keep the taint through `$payload['body']`, so a sink reached that way reports like any other flow.

## Other detection limits

**Named arguments captured by a variadic.** A Psalm bug ([vimeo/psalm#12252](https://github.com/vimeo/psalm/issues/12252)) maps an unpacked argument onto every parameter, so `run(page: $x)` is reported against the first parameter of a `handle(...$args)` it re-spreads into. The plugin drops the taint of a named argument bound to a variadic parameter when the callee resolves exactly to a concrete method or function, so a genuine sink in the variadic's body or behind a re-spread (`handle(...$args)`) is not reported. Every other named-argument call keeps Psalm's detection.

**The `email` validation rule on older Laravel versions.** Before Laravel 12.60.0 (12.x) and 13.10.0 (13.x), the `email` rule does not reject CRLF (CVE-2026-48019), so the `header` and `cookie` taint it escapes is not safe on those versions.

## How it compares

| Tool              | Laravel-aware types | Taint analysis            | Free               |
|-------------------|---------------------|---------------------------|--------------------|
| **psalm-laravel** | Yes                 | Yes (dataflow)            | Yes                |
| Larastan          | Yes                 | No (PHPStan can't)        | Yes                |
| SonarQube         | Generic PHP         | Yes (generic)             | Paid editions only |
| Semgrep           | No                  | Yes (cross-function paid) | Limited free tier  |
| Snyk Code         | Generic             | Yes (generic)             | Freemium           |
