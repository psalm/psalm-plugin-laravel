<?php
/** @var \Laravel\Boost\Install\GuidelineAssist $assist */
?>
## psalm-plugin-laravel

Package provides Laravel-aware static analysis and taint (security) checks to Psalm.
Enabled via `<pluginClass class="Psalm\LaravelPlugin\Plugin"/>` in `psalm.xml`.

### Running

- Types and security: `{{ $assist->binCommand('psalm') }}`
- Security when `psalm.xml` sets `runTaintAnalysis="false"`: add `--taint-analysis`. Type issues are still reported.

For the full security workflow (incremental vs full audit, triage, JSON report parsing), invoke the `psalm-security-analysis` skill instead of running commands directly.

### Rules

- For type issues, never add `@psalm-suppress`. Use `psalm-baseline.xml` instead: generate with `{{ $assist->binCommand('psalm') }} --set-baseline=psalm-baseline.xml`, prune fixed entries with `--update-baseline`.
- For taint (security) findings, fix the flow. Silence a finding only when the value is safe for a reason Psalm cannot see, and write that reason in the code.
- Prefer `@psalm-taint-escape <kind>` on the assignment where the value becomes safe, one kind per line (`sql`, `html`, `has_quotes`, `shell`, `ssrf`, `file`, `redirect`, `header`, `callable`, ...). It has no effect inside a call argument.
- Otherwise use `@psalm-suppress Tainted<Issue> -- reason` on the one statement that is the sink. Never use `@psalm-suppress TaintedInput`: it hides every kind of taint finding in the annotated scope.
- For fix patterns by issue type and the issue-to-kind table, invoke the `psalm-security-analysis` skill.
- Running Psalm with this plugin executes project code (it boots the app and resolves container bindings), so permission to run it amounts to permission to run `artisan`. Do not run it on an untrusted checkout outside a sandbox.

### Issue docs

For any reported issue code, the full description ships in `vendor/`. Try Psalm core first, then the plugin:

- Psalm core (majority of codes): `vendor/vimeo/psalm/docs/running_psalm/issues/{IssueType}.md`
- Laravel plugin: `vendor/psalm/plugin-laravel/docs/issues/{IssueType}.md`

To enumerate plugin-emitted codes, list `vendor/psalm/plugin-laravel/docs/issues/`.
