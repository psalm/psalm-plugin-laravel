<?php declare(strict_types=1);

function displayLiteral(): void {
    echo \Illuminate\Support\Str::of('safe literal');
    echo str('also safe');
}
?>
