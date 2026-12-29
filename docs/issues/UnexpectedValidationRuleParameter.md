---
title: UnexpectedValidationRuleParameter
parent: Custom Issues
nav_order: 15
---

# UnexpectedValidationRuleParameter

A validation rule that takes no parameters is given some, for example `required:boolean`. The built-in check of the rule ignores them. See [Reporting level](#reporting-level).

## Why it matters

`required:boolean` reads as if both checks run, but only `required` does, and `string:255` does not limit the length. Laravel raises no error, so invalid input passes.

## Example

```php
$request->validate([
    'flag' => 'required:boolean',    // UnexpectedValidationRuleParameter: 'boolean' is not checked
    'name' => 'required|string:255', // UnexpectedValidationRuleParameter: '255' is not checked
]);
```

## How to fix

Separate rules with `|`, and use the rule that takes the limit:

```php
$request->validate([
    'flag' => 'required|boolean',
    'name' => 'required|string|max:255',
]);
```

## What is checked

String literals in a literal rule array, in these call forms:

* `$this->validate()` from the `ValidatesRequests` trait.
* `$request->validate()`.
* `Validator::make()`, the factory `make()` method and the `validator()` helper.
* The array returned by the `rules()` method of a `FormRequest`.

A field's rules can be a pipe string (`'required|string'`) or an array (`['required', 'string']`).

The reported rules:

`accepted`, `active_url`, `ascii`, `bail`, `date`, `declined`, `exclude`, `file`, `filled`, `hex_color`, `ip`, `ipv4`, `ipv6`, `json`, `lowercase`, `mac_address`, `missing`, `nullable`, `present`, `required`, `sometimes`, `string`, `ulid`, `uppercase`.

## Known limitations

* Rules that are not literals are not checked: variables, concatenations, ternaries, `Rule::when()`.
* Rule arrays built with `array_merge()` or other calls, Livewire rules and `$rules` properties are not checked.
* In a pipe string, nothing after `regex` or `not_regex` is checked, because it may belong to the pattern.
* A custom replacer, a custom resolver or a `Validator` subclass may read the parameters. The issue is still reported; suppress it there.

## Reporting level

The issue is experimental. Without an explicit issue handler, it is reported as `info` by default. Promote that default to an error in `psalm.xml`:

```xml
<pluginClass class="Psalm\LaravelPlugin\Plugin">
    <experimental value="true" />
</pluginClass>
```

An explicit `<PluginIssue name="UnexpectedValidationRuleParameter">` entry in `<issueHandlers>` takes precedence over `<experimental>`.
