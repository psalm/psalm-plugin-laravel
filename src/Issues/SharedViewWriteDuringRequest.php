<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Issues;

use Psalm\Issue\PluginIssue;

/**
 * Reported when a request handler calls `share()` on the view factory, which Octane keeps
 * between requests.
 */
final class SharedViewWriteDuringRequest extends PluginIssue
{
    public const DOCUMENTATION_URL = 'https://psalm.github.io/psalm-plugin-laravel/issues/SharedViewWriteDuringRequest/';

    // No ERROR_LEVEL override: controlled by the plugin setting findSharedViewWriteDuringRequest
}
