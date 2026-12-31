<?php declare(strict_types=1);

namespace TaintedNamedArgumentVariadicOverrideReports;

/** @psalm-taint-source input */
function tainted(): string { return 'attacker'; }

// The handler must NOT strip a named argument whose call may dispatch to an override that binds it
// to a fixed parameter: PHP binds `sink:` by name to the override's `$sink`, a genuine sink.

class Base
{
    /** @psalm-impure */
    public function go(string ...$rest): void {}

    /** @psalm-impure */
    public static function s(string ...$rest): void {}

    /**
     * @psalm-impure
     * @psalm-suppress UnusedParam
     */
    private static function p(string ...$rest): void {}

    public static function viaStatic(): void
    {
        static::s(sink: tainted());
    }

    /**
     * Calling a private method through `static::` is the case itself. Psalm reports it since 7.60.0;
     * older versions report the suppression as unused.
     *
     * @psalm-suppress UnsafeStaticAccess, UnusedPsalmSuppress
     */
    public static function viaStaticPrivate(): void
    {
        static::p(sink: tainted());
    }
}

class Child extends Base
{
    #[\Override]
    public function go(string $sink = '', string ...$rest): void { system($sink); } // error: TaintedShell "Detected tainted shell code"

    #[\Override]
    public static function s(string $sink = '', string ...$rest): void { system($sink); } // error: TaintedShell "Detected tainted shell code"

    public static function p(string $sink = '', string ...$rest): void { system($sink); } // error: TaintedShell "Detected tainted shell code"
}

/**
 * A single receiver class only bounds an instance call, and `static::` is late-bound; a private
 * parent method does not pin `static::` (PHP dispatches to the child's public method).
 */
function inexactDispatch(Base $receiver): void
{
    $receiver->go(sink: tainted());
    Child::viaStatic();
    Child::viaStaticPrivate();
}
?>
