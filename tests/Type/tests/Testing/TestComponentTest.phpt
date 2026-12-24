--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Testing\TestComponent;
use Illuminate\Testing\TestView;
use Illuminate\View\Component;

final class Alert extends Component
{
    public string $type = 'info';

    public function isDismissible(): bool
    {
        return true;
    }

    #[\Override]
    public function render(): string
    {
        return '<div>{{ $type }}</div>';
    }
}

/** On Psalm 6 a template on TestComponent would report MissingTemplateParam here. */
final class CustomTestComponent extends TestComponent {}

/**
 * TestComponent forwards `__get` / `__call` (after its macros) to the component it wraps. Which component that is
 * stays unknown on Psalm 6, so the component's own members are accepted and `mixed`.
 */
final class AlertComponentTest extends \Illuminate\Foundation\Testing\TestCase
{
    public function test_component(string $componentClass): void
    {
        $alert = $this->component(Alert::class, ['type' => 'error']);
        /** @psalm-check-type-exact $alert = TestComponent */

        $_component = $alert->component;
        /** @psalm-check-type-exact $_component = Component */

        $_dismissible = $alert->isDismissible();
        /** @psalm-check-type-exact $_dismissible = mixed */

        $_renders = $alert->shouldRender();
        /** @psalm-check-type-exact $_renders = bool */

        $_asserted = $alert->assertSee('error')->assertDontSee('info');
        /** @psalm-check-type-exact $_asserted = TestComponent&static */

        $_html = (string) $alert;
        /** @psalm-check-type-exact $_html = string */

        $_macro = $alert->testTestComponentMacro('error');
        /** @psalm-check-type-exact $_macro = bool */

        $_view = $this->view('welcome');
        /** @psalm-check-type-exact $_view = TestView */

        $_dynamic = $this->component($componentClass);
        /** @psalm-check-type-exact $_dynamic = TestComponent */
    }
}

function custom_test_component(CustomTestComponent $rendered): void
{
    $_renders = $rendered->shouldRender();
    /** @psalm-check-type-exact $_renders = bool */
}
?>
--EXPECTF--
