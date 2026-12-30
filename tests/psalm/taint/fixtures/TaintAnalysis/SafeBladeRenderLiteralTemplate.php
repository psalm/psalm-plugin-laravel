<?php declare(strict_types=1);

namespace App\Sandbox\SafeBladeRenderLiteralTemplate;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Compilers\BladeCompiler;

function inputPassedAsData(Request $request): void {
    $name = $request->string('name')->toString();

    echo Blade::render('{{ $name }}', ['name' => $name]);
    echo BladeCompiler::render('{{ $name }}', ['name' => $name]);
}

function templateWithoutData(): void {
    echo Blade::render('<p>Hello</p>');
    echo BladeCompiler::render('<p>Hello</p>');
}

// compileString() returns PHP code without running it.
function inputCompiledOnly(Request $request, BladeCompiler $compiler): void {
    Blade::compileString($request->string('name')->toString());
    $compiler->compileString($request->string('name')->toString());
}

// Positive control: the sink is live in the same run.
function inputAsTemplate(Request $request): void {
    Blade::render($request->string('name')->toString()); // error: TaintedEval
}
?>
