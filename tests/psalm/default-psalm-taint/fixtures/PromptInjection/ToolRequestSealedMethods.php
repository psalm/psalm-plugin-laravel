<?php
// psalm-tester: requires laravel/ai >=1.0.0 <2.0.0
// psalm-tester: requires trait Laravel\Ai\Promptable
declare(strict_types=1);

use function Psalm\Testing\assertType;

// The stub re-declaration of Tools\Request must keep the class sealed: Macroable::__call() throws
// for anything that is not a registered macro, so an unknown method is a runtime error.
// get() and input() exist on Illuminate\Http\Request, not here.
function toolRequestUndeclared(\Laravel\Ai\Tools\Request $request): void {
    $request->get('q'); // error: UndefinedMagicMethod "Magic method Laravel\Ai\Tools\Request::get does not exist"
    $request->input('q'); // error: UndefinedMagicMethod "Magic method Laravel\Ai\Tools\Request::input does not exist"
}

// Declared, trait (InteractsWithData, Conditionable) and ArrayAccess members keep resolving.
function toolRequestDeclared(\Laravel\Ai\Tools\Request $request): array {
    $string = $request->string('q');
    assertType('\\Illuminate\\Support\\Stringable', $string);
    $has = $request->has('q');
    assertType('bool', $has);
    $all = $request->all();
    assertType('array<string, mixed>', $all);
    $self = $request->when(true, static fn (\Laravel\Ai\Tools\Request $r): \Laravel\Ai\Tools\Request => $r);
    assertType('\\Laravel\\Ai\\Tools\\Request', $self);
    // Registered in tests/Type/macro-fixtures.php; MacroHandler declares it as a pseudo-method.
    $macro = $request->testToolRequestMacro('q');
    assertType('bool', $macro);

    return [$request->exists('q'), $string, $has, $all, $self, $macro, $request['q'], $request->toolCallId()];
}
?>
