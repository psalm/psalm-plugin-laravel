<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\ToolDescriptions;

/**
 * CanActAsTool::description() returns Stringable|string, not string. While the stub
 * narrowed it to string, every caller that handled the Stringable branch collected
 * RedundantCondition, TypeDoesNotContainType, MixedMethodCall and MixedReturnStatement.
 */
function normalizeDescription(\Laravel\Ai\Contracts\CanActAsTool $tool): string
{
    $description = $tool->description();

    return is_string($description) ? $description : $description->__toString();
}
?>
