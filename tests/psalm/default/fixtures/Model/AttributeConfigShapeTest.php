<?php
// psalm-tester: requires class Illuminate\Database\Eloquent\Attributes\Appends
declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\AttributeSerializableModel;

/**
 * #[Appends]/#[Hidden] PHP-attribute config feeds the serialized shape end-to-end.
 *
 * newInstanceWithoutConstructor() skips Laravel's initializers, so the registry replays the attribute
 * config at warm-up (ModelInstancePreparer::prepare()). The harness runs no migrations, so the shape comes
 * entirely from #[Appends]: `full_name` (accessor-backed) is present, while `secret_token` is appended
 * but dropped by #[Hidden]. Without the fix getAppends() would miss #[Appends] and the shape would
 * collapse to the loose array<string, mixed> stub.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/923
 *
 * @return array<string, mixed>
 */
function test_attribute_config_shapes_the_serialized_array(AttributeSerializableModel $model): array
{
                                                                                         
    $shape = $model->toArray(); \Psalm\Testing\assertType('array{full_name?: string, ...<string, mixed>}', $shape);

    return $shape;
}
?>
