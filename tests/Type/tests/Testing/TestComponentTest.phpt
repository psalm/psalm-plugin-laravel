--FILE--
<?php declare(strict_types=1);

namespace App;

use Illuminate\Testing\TestComponent;
use Illuminate\Testing\TestView;
use Illuminate\View\Component;

interface BoundAlert
{
}

final class Notice extends Component
{
    #[\Override]
    public function render(): string
    {
        return '<p></p>';
    }
}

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

/**
 * InteractsWithViews::component() instantiates the given class, and TestComponent forwards
 * `__get` / `__call` (after its macros) to that component, so the component type rides a
 * TestComponent template. Unknown names still throw at runtime, so they stay reported. A non-literal
 * string or a container-bound interface may resolve to any component, so it is accepted at the bound.
 */
final class AlertComponentTest extends \Illuminate\Foundation\Testing\TestCase
{
    public function test_component(string $componentClass, bool $flag): void
    {
        $alert = $this->component(Alert::class, ['type' => 'error']);
        /** @psalm-check-type-exact $alert = TestComponent<Alert> */

        $_component = $alert->component;
        /** @psalm-check-type-exact $_component = Alert */

        $_dismissible = $alert->isDismissible();
        /** @psalm-check-type-exact $_dismissible = bool */

        $_type = $alert->type;
        /** @psalm-check-type-exact $_type = string */

        $_asserted = $alert->assertSee('error')->assertDontSee('info');
        /** @psalm-check-type-exact $_asserted = TestComponent<Alert>&static */

        $_html = (string) $alert;
        /** @psalm-check-type-exact $_html = string */

        $_macro = $alert->testTestComponentMacro('error');
        /** @psalm-check-type-exact $_macro = bool */

        $_view = $this->view('welcome');
        /** @psalm-check-type-exact $_view = TestView */

        $_blade = $this->blade('<x-alert />');
        /** @psalm-check-type-exact $_blade = TestView */

        $alert->notAComponentMethod();
        $_missing = $alert->notAComponentProperty;

        $_dynamic = $this->component($componentClass);
        /** @psalm-check-type-exact $_dynamic = TestComponent<Component> */

        $_bound = $this->component(BoundAlert::class);
        /** @psalm-check-type-exact $_bound = TestComponent<Component> */

        $_alias = $this->component('alert');
        /** @psalm-check-type-exact $_alias = TestComponent<Component> */

        $_either = $this->component($flag ? Alert::class : Notice::class);
        /** @psalm-check-type-exact $_either = TestComponent<Alert|Notice> */

        $mixed = $this->component($flag ? Alert::class : BoundAlert::class);
        /** @psalm-check-type-exact $mixed = TestComponent<Alert|BoundAlert>|TestComponent<Component> */
        $mixed->isDismissible();
    }
}

function bare_test_component(TestComponent $rendered): void
{
    $_renders = $rendered->shouldRender();
    /** @psalm-check-type-exact $_renders = bool */

    $_component = $rendered->component;
    /** @psalm-check-type-exact $_component = Component */
}
?>
--EXPECTF--
UndefinedMagicMethod on line %d: Magic method Illuminate\Testing\TestComponent::notacomponentmethod does not exist
UndefinedMagicPropertyFetch on line %d: Magic instance property Illuminate\Testing\TestComponent::$notAComponentProperty is not defined
UndefinedMagicMethod on line %d: Magic method Illuminate\Testing\TestComponent::isdismissible does not exist
