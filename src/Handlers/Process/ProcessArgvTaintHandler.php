<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Process;

use Psalm\Internal\Codebase\InterpreterArguments;
use Psalm\Plugin\EventHandler\Event\AddRemoveCallTaintsEvent;
use Psalm\Plugin\EventHandler\RemoveCallTaintsInterface;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * Laravel runs a string command through the shell, but an array as an argument list without one, so a list with a
 * literal program is no shell sink unless it makes an interpreter run an element. This is the policy of Psalm core for
 * `proc_open()` (`ShellCommandTaints`, which has no entry point for other functions).
 * Accepted gap: an `sh -c` the list type does not show, such as one pushed after a loop, is not reported.
 *
 * @internal
 */
final class ProcessArgvTaintHandler implements RemoveCallTaintsInterface
{
    /** Lowercase ids. `Factory`, `Pool` and `Pipe` calls arrive as `PendingProcess`. */
    private const COMMAND_METHODS = [
        'illuminate\process\pendingprocess::command' => true,
        'illuminate\process\pendingprocess::run' => true,
        'illuminate\process\pendingprocess::start' => true,
        'illuminate\support\facades\process::command' => true,
        'illuminate\support\facades\process::run' => true,
        'illuminate\support\facades\process::start' => true,
    ];

    /** @psalm-pure */
    #[\Override]
    public static function removeCallTaints(AddRemoveCallTaintsEvent $event): int
    {
        // Only `$command`: a `[Foo::class, 'bar']` callable given as `$output` is a list of literals too.
        if ($event->getArgumentOffset() !== 0 || !isset(self::COMMAND_METHODS[\strtolower($event->getFunctionId())])) {
            return 0;
        }

        $type = $event->getArgumentType();
        if (!$type instanceof Union) {
            return 0;
        }

        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TKeyedArray || !$atomic->is_list) {
                return 0;
            }

            $program = $atomic->properties[0] ?? null;

            if (!$program instanceof Union
                || $program->possibly_undefined
                || !$program->allStringLiterals()
                || InterpreterArguments::getSinks($atomic) !== []
            ) {
                return 0;
            }
        }

        return TaintKind::INPUT_SHELL;
    }
}
