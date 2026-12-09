<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Internal;

use Composer\InstalledVersions;
use Composer\Semver\Semver;

/**
 * Whether the analyzed project's installed stack already rejects CR/LF in mail addresses, so the
 * `header` sinks on address arguments (stubs/gated/mail-address-sinks) can stay unloaded (#2382).
 *
 * CVE-2026-45067: an address with a quoted local part or domain literal carrying CRLF reached the
 * header verbatim. Either layer closes it, so a sink is a false positive unless both are missing:
 * Laravel's `Message::ensureAddressIsSafe()` and symfony/mime's `Address` control-character check.
 *
 * @internal
 */
final class MailAddressGuard
{
    /** First tags carrying `Message::ensureAddressIsSafe()`; 12.59.x and 13.9.x lack it. */
    public const LARAVEL_CONSTRAINT = '^12.60 || ^13.10';

    /** symfony/mime 7.0 to 7.3 and 6.0 to 6.3 are end-of-life without the fix, so they never satisfy this. */
    public const MIME_CONSTRAINT = '^6.4.40 || ^7.4.12 || ^8.0.12';

    public static function isGuarded(): bool
    {
        return self::isGuardedBy(
            self::installedVersion('laravel/framework'),
            self::installedVersion('symfony/mime'),
        );
    }

    public static function isGuardedBy(?string $laravelVersion, ?string $mimeVersion): bool
    {
        return self::meets($laravelVersion, self::LARAVEL_CONSTRAINT) || self::meets($mimeVersion, self::MIME_CONSTRAINT);
    }

    /** A missing package or a dev/branch version is unproven, never guarded: a lock can pin a commit older than the fix. */
    private static function meets(?string $version, string $constraint): bool
    {
        return $version !== null
            && !\str_starts_with($version, 'dev-')
            && !\str_ends_with($version, '-dev')
            && Semver::satisfies($version, $constraint);
    }

    private static function installedVersion(string $package): ?string
    {
        return InstalledVersions::isInstalled($package) ? InstalledVersions::getVersion($package) : null;
    }
}
