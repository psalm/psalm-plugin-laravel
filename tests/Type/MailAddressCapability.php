<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Type;

use Psalm\LaravelPlugin\Internal\MailAddressGuard;

/**
 * Gate for phpt tests that depend on whether the mail address `header` sinks are loaded
 * (`stubs/gated/mail-address-sinks`, loaded only when the installed stack lacks both CRLF guards),
 * called from a phpt `--SKIPIF--` section. See {@see LaravelAiCapability} for the bootstrap shape:
 *
 *   --SKIPIF--
 *   <?php
 *   require getcwd() . '/vendor/autoload.php';
 *   \Tests\Psalm\LaravelPlugin\Type\MailAddressCapability::skipIfGuarded();
 */
final class MailAddressCapability
{
    /** For positive tests: the address sinks are not loaded on a guarded stack, so nothing reports. */
    public static function skipIfGuarded(): void
    {
        if (MailAddressGuard::isGuarded()) {
            echo 'skip needs an unguarded mail stack (the address sinks do not load on this one)';
        }
    }

    /** For tests pinning the guarded-stack behavior. */
    public static function skipUnlessGuarded(): void
    {
        if (!MailAddressGuard::isGuarded()) {
            echo 'skip needs a guarded mail stack (the address sinks load on this one)';
        }
    }
}
