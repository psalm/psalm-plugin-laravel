--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Testing\TestComponent;
use Illuminate\View\Component;

final class Banner extends Component
{
    #[\Override]
    public function render(): string
    {
        return '<div></div>';
    }
}

/**
 * Known limitation of `@mixin TComponent` on TestComponent (see the class docblock of
 * stubs/common/Testing/TestComponent.phpstub, vimeo/psalm#14133): a component method returning `$this`
 * is typed as the mixin host, `TestComponent<Banner>`, though at runtime it returns the component.
 */
final class BannerComponentTest extends \Illuminate\Foundation\Testing\TestCase
{
    public function test_fluent_component_call(): void
    {
        $_named = $this->component(Banner::class)->withName('x');
        /** @psalm-check-type-exact $_named = TestComponent<Banner>&static */
    }
}
?>
--EXPECTF--
