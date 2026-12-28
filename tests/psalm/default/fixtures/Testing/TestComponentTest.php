<?php declare(strict_types=1);

namespace App;

use Illuminate\Testing\TestComponent;
use Illuminate\Testing\TestView;
use Illuminate\View\Component;
use function Psalm\Testing\assertType;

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

        $_component = $alert->component;
        assertType('TestComponent<Alert>', $alert);

        $_dismissible = $alert->isDismissible();
        assertType('Alert', $_component);

        $_type = $alert->type;
        assertType('bool', $_dismissible);

        $_asserted = $alert->assertSee('error')->assertDontSee('info');
        assertType('string', $_type);

        $_html = (string) $alert;
        assertType('TestComponent<Alert>', $_asserted);

        $_macro = $alert->testTestComponentMacro('error');
        assertType('string', $_html);

        $_view = $this->view('welcome');
        assertType('bool', $_macro);

        $_blade = $this->blade('<x-alert />');
        assertType('TestView', $_view);

        $alert->notAComponentMethod(); // error: UndefinedMagicMethod "Magic method Illuminate\Testing\TestComponent::notacomponentmethod does not exist"
        assertType('TestView', $_blade);
        $_missing = $alert->notAComponentProperty; // error: UndefinedMagicPropertyFetch "Magic instance property Illuminate\Testing\TestComponent::$notAComponentProperty is not defined"

        $_dynamic = $this->component($componentClass);

        $_bound = $this->component(BoundAlert::class);
        assertType('TestComponent<Component>', $_dynamic);

        $_alias = $this->component('alert');
        assertType('TestComponent<Component>', $_bound);

        $_either = $this->component($flag ? Alert::class : Notice::class);
        assertType('TestComponent<Component>', $_alias);

        $mixed = $this->component($flag ? Alert::class : BoundAlert::class);
        assertType('TestComponent<Alert|Notice>', $_either);
        $mixed->isDismissible(); // error: UndefinedMagicMethod "Magic method Illuminate\Testing\TestComponent::isdismissible does not exist"
        assertType('TestComponent<Alert>|TestComponent<Component>', $mixed);
    }
}

function bare_test_component(TestComponent $rendered): void
{
    $_renders = $rendered->shouldRender();

    $_component = $rendered->component;
    assertType('bool', $_renders);
    assertType('Component', $_component);
}
?>
