<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Issues;

use Psalm\Issue\PluginIssue;

/**
 * Reported when a key in an array passed to a mass-assignment method (`create()` / `fill()` /
 * `update()` and their `forceCreate` / `forceFill` / `Quietly` / `updateOrFail` variants), to a
 * builder or relation creation method, or to a model factory (`create()` / `make()` / `state()` /
 * `sequence()` and kin, `Model::factory([...])`) is not a known attribute of the receiving Eloquent
 * model — typically a typo like `['nmae' => ...]` — or when a literal name passed to `getOriginal()` /
 * `isDirty()` / `isClean()` / `wasChanged()` is not (those also accept aggregates such as `posts_count`),
 * or when the literal column list of an Eloquent read (`Post::query()->get(['titel'])`) names one.
 * The recognized set unions the model's columns,
 * casts, accessors, mutators, relations, `$appends`, `$fillable`, and `@property*` docblocks
 * (`$fillable` only widens it: factories build unguarded); the check is skipped when the schema is
 * unknown (migrations off), so it stays silent rather than risk false positives.
 */
final class UnknownModelAttribute extends PluginIssue
{
    public const DOCUMENTATION_URL = 'https://psalm.github.io/psalm-plugin-laravel/issues/UnknownModelAttribute/';

    // Level 4 mirrors Psalm's UndefinedMagicPropertyFetch: model attributes are magic properties.
    public const ERROR_LEVEL = 4;
}
