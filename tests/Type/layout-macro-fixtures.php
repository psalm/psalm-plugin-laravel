<?php

declare(strict_types=1);

/**
 * Closure layouts the code style would rewrite, so this file is excluded from php-cs-fixer and Rector. Required by
 * macro-fixtures-vendor-style.php: Psalm never scans it either.
 *
 * PHP reports an arrow function's end line as the line of the token after it (the `)` below), php-parser the line
 * of its last token: a closure is found by its start line alone.
 */

use Tests\Psalm\LaravelPlugin\Type\Fixtures\MacroFixtureBag;

MacroFixtureBag::macro(
    'astNextLineArrowFnTest',
    static fn() => 'next'
);
