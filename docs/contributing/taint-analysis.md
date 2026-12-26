---
title: Taint Analysis Stubs
parent: Contributing
nav_order: 6
---

# Taint Analysis Stubs

How to write and review taint annotations for this plugin. Annotation syntax is documented upstream: [annotations](https://psalm.dev/docs/security_analysis/annotations/), [taint flow](https://psalm.dev/docs/security_analysis/taint_flow/), [custom sources](https://psalm.dev/docs/security_analysis/custom_taint_sources/), [custom sinks](https://psalm.dev/docs/security_analysis/custom_taint_sinks/).

- What the plugin detects: [Security checks](../security.md). When a source, sink or escape is justified at all: [Architecture Decisions](decisions.md#taint).
- Where the stub goes: `stubs/common/`, in the same file as the type annotations of that method. See [Stub merging](README.md#stub-merging-how-psalm-combines-annotations).
- The mechanics of a taint handler are in its docblock.

## Annotations quick reference

| Annotation | Effect | Needs `@psalm-flow`? |
|---|---|---|
| `@psalm-taint-source <kind>` | the return value is tainted | no |
| `@psalm-taint-sink <kind> $param` | tainted data in `$param` is reported | no |
| `@psalm-taint-escape <kind>` | removes the kind from the return value | **yes** |
| `@psalm-taint-escape ($param is X ? 'kind' : null)` | the same, only when the argument proves the condition | **yes** |
| `@psalm-taint-unescape <kind>` | adds the kind back (decrypt, decode) | **yes** |
| `@psalm-flow ($a, $b) -> return` | taint of the parameters reaches the return value | |
| `@psalm-flow ($this) -> return` | taint of the object the method is called on reaches the return value | |
| `@psalm-flow ($this) -> $callback()` | taint of the object reaches the arguments of the callback | |
| `@psalm-flow ($callback()) -> return` | taint of what the callback returns reaches the return value | |
| `@psalm-taint-specialize` | tracks taint per call site; on a class, per instance | no |
| `@psalm-assert-untainted $param` | clears **every** kind from the caller's variable | no |

- Kind names are the keys of `Psalm\Type\TaintKind::TAINT_NAMES`. `input` means every input kind, without secrets and personal data.
- Handler code that sources or strips all input uses `Codebase::getInputTaints()`, never `TaintKind::ALL_INPUT`: only the former holds the custom kinds a project aliases into `input`.
- `secret_key` marks a secret that Psalm's `TaintedTimingComparison` checks. A docblock with `system_secret` implies it, `user_secret` does not. Handler code that writes `removed_taints` directly adds `SECRET_KEY` itself.

## Critical rule: always pair `@psalm-taint-escape` with `@psalm-flow`

An escape without a flow drops **all** kinds, not only the named one. The same holds for `@psalm-taint-unescape` and for the conditional form.

```php
/**
 * Without the flow line, e($input) in a SQL query would not be reported.
 *
 * @psalm-taint-escape html
 * @psalm-taint-escape has_quotes
 * @psalm-flow ($value) -> return
 */
function e($value, $doubleEncode = true) {}
```

Skip the flow only when no kind can survive in the return value, as with a hash.

## Pooled call sites: `@psalm-taint-specialize`

Without it, a stub with `@psalm-flow` shares one return node between all its call sites: one tainted `Str::of($input)` taints every `Str::of('literal')`.

- Add it to a stub that returns a concrete value (model, scalar, collection, `mixed`), also when the stub escapes a kind: the other kinds still pool.
- Leave it off fluent builder methods such as `Query\Builder::where()`. There it breaks the flow of non-SQL kinds through the value arguments.
- `@psalm-flow ($this) -> return` and the callback flows need it too, on the method or on the class (`Stringable.phpstub`). Without it, a call returns what any object of the class holds.
- It can silently stop the flow inside one call. Pin both directions with a test: a `Tainted*` test for a kind the stub does not escape, and a `Safe*SpecializePerCallsite` test for the isolation (model: `SafeJsEncodeSpecializePerCallsite.phpt`). When the first one stops reporting, remove the annotation.

## Flows of collections

The flows of `Collection`, `LazyCollection`, `Eloquent\Collection` and `Enumerable` are in the tables of `CollectionTaintFlowHandler`, not in stubs. A stub would declare more than a hundred methods again, with copies of the Laravel types.

- A new Laravel method that returns items goes into a table under its path. A path says what happens to the array of items: `=` keeps the keys, `arrayvalue-fetch` takes one item out, `arrayvalue-fetch+arrayvalue-assignment` gives the items other keys.
- A method that returns only what its callback returns (`map()`) gets no `($this) -> return` flow. Otherwise a callback that escapes its argument is still reported.
- A specialized call of a vendor method clears the taint of the variable it is called on, because Psalm does not analyze the body ([vimeo/psalm#18448](https://github.com/vimeo/psalm/issues/18448)). A stub method is not affected. The handler adds the taint back after each call. Do not set `MethodStorage::$stubbed` for this: Psalm then stops reporting some `InvalidTemplateParam` issues.

## SQL: bound values versus identifiers

Column names and raw SQL are part of the query string: they are sinks. Values are bound by PDO: they are escaped.

```php
/**
 * @psalm-taint-sink sql $column
 * @psalm-taint-escape sql
 * @psalm-flow ($operator, $value) -> return
 */
public function where($column, $operator = null, $value = null, $boolean = 'and') {}
```

- `$operator` is in the flow because `where('col', $value)` passes the value there.
- Never add `@psalm-taint-escape sql` to a raw method (`whereRaw()`, `selectRaw()`, `DB::statement()`, ...).
- Keep the `$column` sink although `where([...])` takes an array: `WhereColumnTaintHandler` clears the bound positions of the array.

## Traps that fail silently

- **Wrong scope.** Psalm ignores `@psalm-taint-source`, `@psalm-taint-sink` and `@psalm-flow` on a class docblock, also for a plain `@property`. `@psalm-taint-source` works on a declared property, including in stubs and for subclasses. The plugin itself reads a class-level `@psalm-taint-source <kind> $attribute` on Eloquent models (`ModelAttributeTaintSourceHandler`).
- **Mistyped kind.** Psalm registers an unknown name as a new custom kind, so the annotation matches nothing.
- **Conditional escape on a constructor** is parsed and never applied (`ConditionalTaintEscapeConstructorKnownLimitation.phpt`). Use a `RemoveTaintsInterface` handler. An argument Psalm cannot resolve keeps the taint, so a runtime value is still reported.
- **Variadic arguments.** `@psalm-variadic` relaxes the argument count only. The sink covers the first argument: in `delete($safe, $tainted)` the second one is not checked.
- **Facade static calls.** A `@method` tag cannot carry a sink, so `Facade::method($tainted)` is checked only through one of these:
  1. an entry in `FacadeTaintForwardingHandler::FACADE_TARGETS`
  2. a facade stub with a `@mixin` of the target class, when the facade forwards its whole surface.
  3. real static methods in the facade stub, which carry their own annotations
- **Narrowed classes.** A stubbed class that no analyzed code names is safe only because `Plugin::registerStubs()` queues it. See [Stub merging](README.md#stub-merging-how-psalm-combines-annotations).
- **Overrides inherit sources and sinks.** An override that does not return tainted data opts out with `@psalm-taint-source none`.
- **Invented members.** A stub method that the vendor class does not have, such as `__toString()`, hides real errors.
- **Handlers that replace the type of a property read** must keep its `parent_nodes`, or they drop its taint.
- **Return-value sinks do not exist.** `@psalm-taint-sink` accepts parameter names only (#484).

## IDs of taint sources and graph nodes

Psalm keys the taint graph by ID. `addTaintSource()` and `addTaintSink()` build the ID from the label and the code location, so only equal labels at the same expression collide. `getTaintNode()` also adds the location, but in another ID format, so its node does not join a source or sink with the same label. Psalm merges the masks of colliding sources into one entry, and the trace cannot tell which producer reported the kind.

```php
// $label = $class . '::$email'; // Collides with the source Psalm creates for a declared property
$label = 'eloquent-attribute ' . $class . '::$email'; // A separate source, named in the trace

$sourced = $codebase->addTaintSource($type, $label, $location, TaintKind::PII);
$types->setType($expr, $sourced);
```

`addTaintSource()` returns a new type. Without writing it back, the source is not connected.

- **New source, sink or intermediate node (`getTaintNode()`):** a producer prefix plus a semantic key, as in `ModelAttributeTaintSourceHandler`. `TaintedPiiModelAttribute.phpt` covers a property that has a native `html` source and a `pii` mark.
- **Several kinds from one producer:** one call, kinds combined with `|`.
- **`AddTaintsInterface` handlers** return only the mask, as `LlmOutputTaintHandler` does. Psalm creates the node.
- **Joining a flow Psalm already tracks:** reuse the exact native node. A prefixed copy has no edges. `ViewTaintBridge` links component data to the native constructor argument and reads the native property node on purpose.
- **Existing IDs stay as they are:** their labels appear in the taint traces of users.

## URL context vs HTML escaping (`html_url`)

`e()` stops a value from leaving an HTML attribute. It does not check the URL scheme, so `<a href="{{ $url }}">` still accepts `javascript:`. The plugin models this with the custom kind `html_url`:

- `e()` does not remove `html_url`, and a URL sanitizer does not remove `html`. They are not interchangeable.
- The sink is `MailMessage::action($url)`.
- `html_url` is **not** part of `input`. Request data does not carry it, so an application marks its own boundary with `@psalm-taint-source html_url`.

An application sanitizer declares the escape together with the flow:

```php
/**
 * @psalm-taint-escape html_url
 * @psalm-flow ($url) -> return
 */
function safe_url(string $url): string
{
    return preg_match('#^(https?|mailto|tel):#i', $url) === 1 ? $url : '#';
}
```

## Escapes on validation rules

Built-in rules, as strings or as rule objects, are mapped in `ValidationRuleAnalyzer`. An application rule declares its escape on the class docblock, or directly on a closure rule in the rules array:

```php
/** @psalm-taint-escape header */
final class SingleLineRule implements ValidationRule { /* ... */ }

$request->validate([
    'table' => ['required', /** @psalm-taint-escape callable */ function ($attribute, $value, $fail) { /* ... */ }],
]);
```

- No `@psalm-flow` here: the escape applies to the validated field, not to a return value.
- Only the bare form and the built-in kinds count. A mistyped kind escapes nothing.
- The tag is read from the class named in `rules()` (`new X()` or `X::make()`). A subclass does not inherit it.

## Testing an annotation

The self-analysis `psalm.xml` does not cover taint stubs. Add a phpt under `tests/Type/tests/TaintAnalysis/` with the taint `--ARGS--` line from the [type test guide](../../tests/Type/README.md), otherwise it passes without checking anything:

```bash
./vendor/bin/phpunit --filter=TaintedHtmlUrlEDoesNotEscape tests/Type/
```

- Cover the reported flow, the safe flow, and for an escape one kind it must **not** remove.
- For an unexpected result, run Psalm with `--dump-taint-graph=taints.dot`.
- Update the detection table in [Security checks](../security.md) in the same PR.

### Testing-time pitfall: Psalm's per-sink-node taint de-duplication

All phpt files with the same arguments share one Psalm run and one taint graph. Psalm skips nodes it already visited, so two flows that meet before a shared sink can lose one report.

- Route a second test of an already covered sink through a sink function declared in the test file, as `TaintedHtmlUrlEDoesNotEscape.phpt` does.
- **An empty expectation against a shared sink proves nothing.** A test that expects no report needs its own sink and a positive control in the same file that does report, as in `CWE470/SafeRelationNameAllowlist.phpt`.
