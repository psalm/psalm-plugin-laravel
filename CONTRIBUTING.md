# Contributing

Thanks for contributing. Full guides live in [`docs/contributing/`](docs/contributing/):

* [Getting started, architecture, stubs, handlers](docs/contributing/README.md)
* [Taint analysis](docs/contributing/taint-analysis.md)
* [Psalm type syntax](docs/contributing/types.md)
* [Psalm docblock annotations](docs/contributing/annotations.md)
* [Purity and capabilities](docs/contributing/purity.md)
* [Laravel magic call patterns](docs/contributing/laravel-magic-call-patterns.md)
* [Architecture decisions](docs/contributing/decisions.md)
* [Debugging with Xdebug](docs/contributing/xdebug.md)

## Quick start

```bash
composer install
composer test
```

## Filing issues

Please include a minimal reproduction, the Psalm output, and your Laravel, Psalm, and plugin versions.

## Pull requests

The PR title is a [Conventional Commits](https://www.conventionalcommits.org/en/v1.0.0/) header, because release notes are built from PR titles:

```text
<type>(<scope>): <description>
```

Example: `fix(blade): skip MissingViewData for a declared @var the template never reads`

1. Pick the type by what the change does for plugin users. Take the first rule that matches:
    * `revert`: undoes an earlier change
    * `fix`: removes a false positive, a wrong inferred type or a crash
    * `feat`: adds a check, an option or a more precise type
    * `perf`: makes analysis faster without changing its results
    * otherwise the purpose: `refactor`, `test`, `docs`, `build` (dependencies), `ci` or `chore`
2. The scope is optional. Use the feature area: `eloquent`, `collections`, `blade`, `taint`, `schema`, `stubs`, `cli`.
3. Mark a change that users must act on with `!`: `feat(cli)!: drop the --foo option`.
4. Write the description in the imperative mood, start it with a lowercase letter, and leave out the final period and the issue number. Reference the issue in the PR body (`Fixes #123`).

`feat` and `!` raise the minor version, everything else the patch version.

## LLM usage in GitHub comments

When using LLMs to generate comments to maintainers for any purpose other than direct translation,
we would highly appreciate it if you disclosed the relevant paragraphs as such via markdown quote.
