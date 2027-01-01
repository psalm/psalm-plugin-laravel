---
title: Projects without laravel/framework
nav_order: 9
---

# Projects without laravel/framework

The plugin needs a Laravel application to boot. A project that uses only some `illuminate/*` packages (Eloquent in a Symfony or Slim app, collections in a library) has none. There the plugin prints a warning and disables itself, and Psalm continues without it.

To use the plugin in such a project, install Psalm together with [Orchestra Testbench](https://github.com/orchestral/testbench) in a directory of its own. Testbench brings `laravel/framework` and an application, and the `vendor/` of the project stays as it is.

## Setup

1. Remove **all** Psalm packages from the `composer.json` of the project: `vimeo/psalm` and every Psalm plugin. A second copy of Psalm stops the run with `Cannot redeclare class`.

   ```bash
   composer remove --dev vimeo/psalm psalm/plugin-laravel
   ```

2. Install them in `tools/psalm`, with the other Psalm plugins of the project:

   ```bash
   mkdir -p tools/psalm
   composer require --working-dir=tools/psalm --dev vimeo/psalm psalm/plugin-laravel "orchestra/testbench:^11.0"
   ```

   Use the Testbench major of your `illuminate/*` packages:

   | `illuminate/*` | `orchestra/testbench` |
   |----------------|-----------------------|
   | 13.x           | `^11.0`               |
   | 12.x           | `^10.0`               |

3. Run Psalm from the root of the project:

   ```bash
   tools/psalm/vendor/bin/psalm --init # only without a psalm.xml
   tools/psalm/vendor/bin/psalm
   ```

   The `psalm.xml`, new or existing, needs `<pluginClass class="Psalm\LaravelPlugin\Plugin" />` in `<plugins>`: `--init` does not add it to every project. If `<projectFiles>` covers the root of the project, it also needs `<directory name="tools/psalm/vendor" />` in `<ignoreFiles>`.

Commit `tools/psalm/composer.json` and `tools/psalm/composer.lock`, ignore `tools/psalm/vendor/`. In CI, run `composer install --working-dir=tools/psalm` after the `composer install` of the project.

## Column types of Eloquent models

The plugin reads column types from migrations and SQL dumps. A project without migrations can give it a dump:

1. Put the dump (`mysqldump --no-data`, `pg_dump --schema-only`) in `database/schema/`, with the extension `.sql`.
2. Add a `bootstrap/app.php` that points the application to `database/`. Only the plugin reads this file:

   ```php
   <?php

   return Orchestra\Testbench\Foundation\Application::create()
       ->useDatabasePath(dirname(__DIR__) . '/database');
   ```

## Limits

- The helpers of `laravel/framework`, such as `app()`, `config()` and `view()`, look defined, because the framework is installed next to Psalm. At run time they are not, and Psalm does not report a call to them.
- The plugin boots a `bootstrap/app.php` in the root of the project if there is one. If that file belongs to another framework, the plugin disables itself with a warning.
