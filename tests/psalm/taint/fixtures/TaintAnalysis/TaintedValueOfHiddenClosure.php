<?php // value() runs a Closure passed as callable-object, and hands an object back with its taint

declare(strict_types=1);

namespace App\Sandbox\TaintedValueOfHiddenClosure;

/** @psalm-taint-source html */
function taintedHtml(): string
{
    return '<b>';
}

final class Box
{
    public string $html = '';
}

/** @param callable-object(): string $factory */
function render(object $factory): void
{
    /** @psalm-suppress MixedAssignment the closure's return type is lost behind callable-object */
    $html = value($factory);

    if (\is_string($html)) {
        echo $html; // error: TaintedHtml
    }
}

/** @param string|(\Closure(): int) $union */
function renderCallableForm(string|\Closure $union): void
{
    $value = value(...);
    /** @psalm-suppress MixedAssignment the callable form may return anything */
    $html = $value($union);

    if (\is_string($html)) {
        echo $html; // error: TaintedHtml
    }
}

function reported(): void
{
    render(static fn(): string => taintedHtml());
    renderCallableForm(taintedHtml());

    $box = new Box();
    $box->html = taintedHtml();
    echo value($box)->html; // error: TaintedHtml
}
