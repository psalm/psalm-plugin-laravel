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
                                                                    

        $_component = $alert->component; \Psalm\Testing\assertType('TestComponent<Alert>', $alert);
                                                          

        $_dismissible = $alert->isDismissible(); \Psalm\Testing\assertType('Alert', $_component);
                                                           

        $_type = $alert->type; \Psalm\Testing\assertType('bool', $_dismissible);
                                                      

        $_asserted = $alert->assertSee('error')->assertDontSee('info'); \Psalm\Testing\assertType('string', $_type);
                                                                        

        $_html = (string) $alert; \Psalm\Testing\assertType('TestComponent<Alert>', $_asserted);
                                                      

        $_macro = $alert->testTestComponentMacro('error'); \Psalm\Testing\assertType('string', $_html);
                                                     

        $_view = $this->view('welcome'); \Psalm\Testing\assertType('bool', $_macro);
                                                        

        $_blade = $this->blade('<x-alert />'); \Psalm\Testing\assertType('TestView', $_view);
                                                         

        $alert->notAComponentMethod(); \Psalm\Testing\assertType('TestView', $_blade); // error: UndefinedMagicMethod "Magic method Illuminate\Testing\TestComponent::notacomponentmethod does not exist"
        $_missing = $alert->notAComponentProperty; // error: UndefinedMagicPropertyFetch "Magic instance property Illuminate\Testing\TestComponent::$notAComponentProperty is not defined"

        $_dynamic = $this->component($componentClass);
                                                                           

        $_bound = $this->component(BoundAlert::class); \Psalm\Testing\assertType('TestComponent<Component>', $_dynamic);
                                                                         

        $_alias = $this->component('alert'); \Psalm\Testing\assertType('TestComponent<Component>', $_bound);
                                                                         

        $_either = $this->component($flag ? Alert::class : Notice::class); \Psalm\Testing\assertType('TestComponent<Component>', $_alias);
                                                                             

        $mixed = $this->component($flag ? Alert::class : BoundAlert::class); \Psalm\Testing\assertType('TestComponent<Alert|Notice>', $_either);
                                                                                             
        $mixed->isDismissible(); \Psalm\Testing\assertType('TestComponent<Alert>|TestComponent<Component>', $mixed); // error: UndefinedMagicMethod "Magic method Illuminate\Testing\TestComponent::isdismissible does not exist"
    }
}

function bare_test_component(TestComponent $rendered): void
{
    $_renders = $rendered->shouldRender();
                                                   

    $_component = $rendered->component; \Psalm\Testing\assertType('bool', $_renders);
                                                           \Psalm\Testing\assertType('Component', $_component);
}
?>
