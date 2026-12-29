<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Issues;

use Psalm\Issue\PluginIssue;

/** Reported when a validation rule that takes no parameters is given some (`required:boolean`): its built-in check ignores them. */
final class UnexpectedValidationRuleParameter extends PluginIssue
{
    public const DOCUMENTATION_URL = 'https://psalm.github.io/psalm-plugin-laravel/issues/UnexpectedValidationRuleParameter/';

    public const ERROR_LEVEL = 4; // like Psalm's TooManyArguments
}
