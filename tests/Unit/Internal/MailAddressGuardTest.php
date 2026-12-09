<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Internal;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psalm\LaravelPlugin\Internal\MailAddressGuard;

/**
 * Pure matrix over {@see MailAddressGuard::isGuardedBy()}: it must not read the installed versions,
 * because the CI floor lane runs this suite on an unguarded Laravel.
 */
#[CoversClass(MailAddressGuard::class)]
final class MailAddressGuardTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string, bool}> */
    public static function versions(): iterable
    {
        // laravel/framework alone, symfony/mime absent or unfixed
        yield 'laravel 12.59.2 has no guard' => ['12.59.2', null, false];
        yield 'laravel 12.60.0 is the first 12.x guard' => ['12.60.0', null, true];
        yield 'laravel 12.99.0' => ['12.99.0', '7.3.11', true];
        yield 'laravel 13.9.1 has no guard' => ['13.9.1', null, false];
        yield 'laravel 13.10.0 is the first 13.x guard' => ['13.10.0', null, true];
        yield 'laravel 13.46.0' => ['13.46.0', '8.0.9', true];
        yield 'laravel 12.x-dev is unproven' => ['12.x-dev', null, false];
        yield 'laravel dev-main is unproven' => ['dev-main', null, false];
        yield 'laravel 11.x is not guarded' => ['11.45.0', null, false];

        // symfony/mime alone, laravel/framework absent or unguarded
        yield 'mime 6.4.39' => [null, '6.4.39', false];
        yield 'mime 6.4.40' => [null, '6.4.40', true];
        yield 'mime 7.3.11 is end-of-life unfixed' => [null, '7.3.11', false];
        yield 'mime 7.4.11' => [null, '7.4.11', false];
        yield 'mime 7.4.12' => [null, '7.4.12', true];
        yield 'mime 8.0.11' => [null, '8.0.11', false];
        yield 'mime 8.0.12' => [null, '8.0.12', true];
        yield 'mime 8.1.0' => [null, '8.1.0', true];
        yield 'mime 7.4.x-dev is unproven' => [null, '7.4.x-dev', false];
        yield 'mime dev-main is unproven' => [null, 'dev-main', false];
        yield 'dev laravel with released patched mime' => ['12.x-dev', '8.2.0', true];
        yield 'dev mime with released patched laravel' => ['13.46.0', '7.4.x-dev', true];
        yield 'mime 8.2.0 with unguarded laravel' => ['12.59.0', '8.2.0', true];
        yield 'mime 7.4.9 with unguarded laravel' => ['12.59.0', '7.4.9', false];

        // neither layer
        yield 'both absent' => [null, null, false];
        yield 'both unguarded' => ['12.27.0', '6.4.37', false];

        // both layers
        yield 'both guarded' => ['13.46.0', '8.2.0', true];
    }

    #[Test]
    #[DataProvider('versions')]
    public function decides_from_the_two_installed_versions(?string $laravel, ?string $mime, bool $expected): void
    {
        $this->assertSame($expected, MailAddressGuard::isGuardedBy($laravel, $mime));
    }
}
