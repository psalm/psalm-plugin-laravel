<?php declare(strict_types=1);

namespace App\Sandbox\TaintedEvalBladeRender;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Compilers\BladeCompiler;

use function Psalm\Testing\assertType;

function facade(Request $request): void {
    $html = Blade::render($request->string('template')->toString()); // error: TaintedEval "Detected tainted code passed to eval or similar"
    assertType('string', $html);
}

function reorderedNamedArguments(Request $request): void {
    Blade::render(data: [], string: $request->string('template')->toString()); // error: TaintedEval
}

function escapedWithE(Request $request): void {
    Blade::render(e($request->string('template')->toString())); // error: TaintedEval
}

function rootAlias(Request $request): void {
    \Blade::render($request->string('template')->toString()); // error: TaintedEval
}

function compilerStatic(Request $request): void {
    BladeCompiler::render($request->string('template')->toString()); // error: TaintedEval
}

function injectedCompiler(BladeCompiler $compiler, Request $request): void {
    $compiler->render($request->string('template')->toString()); // error: TaintedEval
}

function containerCompiler(Request $request): void {
    app('blade.compiler')->render($request->string('template')->toString()); // error: TaintedEval
}
?>
