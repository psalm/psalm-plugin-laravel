<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Type;

use AliesDev\PsalmTester\PsalmPhptTestCase;
use AliesDev\PsalmTester\PsalmTester;

final class PsalmTest extends PsalmPhptTestCase
{
    #[\Override]
    protected static function phptDirectory(): string
    {
        return __DIR__ . \DIRECTORY_SEPARATOR . 'tests';
    }

    #[\Override]
    protected static function tester(): PsalmTester
    {
        // ASSET_URL is pinned to env()'s '(null)' literal: the test app reads it for `app.asset_url`, and the tester
        // inherits the caller's environment, so an exported ASSET_URL would otherwise change the config leaf's type.
        return PsalmTester::create()
            ->withConfig(__DIR__ . \DIRECTORY_SEPARATOR . 'psalm.xml')
            ->withEnv(['ASSET_URL' => '(null)'])
            ->withArguments('--no-progress', '--no-diff');
    }
}
