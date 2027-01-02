---
title: Home
nav_order: 1
permalink: /
redirect_from: /README/
---

# About plugin

The plugin helps Psalm to understand Laravel's code (which uses a lot of magic) better.
There are 2 main ways how it does it:

- **easy**: by providing stub files (you can find them in `/stubs` dir)
- **medium+**: using custom Handlers (see `/src/Handlers` dir)

## Documentation

- [Configuration](config.md): plugin XML config options and environment variables
- [Adopting on an Existing Codebase](adoption.md): first-run triage order, baselines, and turning down noise
- [GitHub Actions](github-actions.md): running Psalm in CI with GitHub Actions
- [Custom Issues](issues/index.md): Laravel-aware checks the plugin adds on top of Psalm's built-ins
- [Security (Taint) Checks](security.md): what the security analysis detects
- [Blade Template Analysis](blade.md): opt-in analysis of `.blade.php` templates
- [Projects without laravel/framework](illuminate-components.md): setup for projects that use only `illuminate/*` packages
- [Upgrading to v4](upgrade-v4.md): migration guide from v3
- Contribution:
    - [Overview](contributing/README.md): how the plugin works, getting started, adding stubs and handlers
    - [Architecture Decisions](contributing/decisions.md): the principles that set the plugin's strategy
    - [Debugging with Xdebug](contributing/xdebug.md): stepping through plugin code
    - [Laravel Magic Call Patterns](contributing/laravel-magic-call-patterns.md): how `__call`/`__callStatic` chains resolve, and how Psalm sees them
    - [Taint Analysis](contributing/taint-analysis.md): authoring taint stubs
    - [Type Syntax](contributing/types.md): what upstream Psalm docs do not say about types
    - [Docblock Annotations](contributing/annotations.md): silently ignored tags and sealing in stubs
    - [Purity and Capabilities](contributing/purity.md): capability traps and purity policy

## Troubleshooting

### `composer require` fails with a PHP platform conflict

If Composer reports that `vimeo/psalm` needs `php ~8.3.16` (or `~8.4.3`, `~8.5.0`) while your project has a lower `config.platform.php` pinned (for example `8.3.0`), raise the platform patch level:

```json
"config": { "platform": { "php": "8.3.16" } }
```

Psalm intentionally excludes PHP 8.3.0 through 8.3.15 because of Fiber and JIT bugs in those early patch releases. Staying on the same minor version is enough. Your `require.php` constraint does not need to change.
