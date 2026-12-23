<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

namespace App\ToolSchemaTypes;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Ai\Contracts\Tool;

/** @return array<string, Type> */
function readSchema(Tool $tool, JsonSchema $schema): array
{
    // Vendor declares the element type. A `mixed` element in the stub would
    // degrade every consumer of a tool schema to an untyped array.
                                                                    
    $definition = $tool->schema($schema); \Psalm\Testing\assertType('array<string, Type>', $definition);

    return $definition;
}
?>
