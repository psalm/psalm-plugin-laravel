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
 * `PendingProcess::toSymfonyProcess()` runs a string through the shell, but an array as an argument list without one.
 * So a list with a literal program is no shell sink, unless it makes an interpreter run a non-literal element: the
 * policy of Psalm core for `proc_open()`. The stub sink stays, so every argument this cannot prove safe is reported.
 * Stricter than core: a list of unknown length or with optional elements, as spreads, loops and conditions often build,
 * is still reported, as its type can hide `sh -c`.
 * Known gaps:
 * - a `PendingProcess` subclass whose override runs the array through a shell itself loses the taint too;
 * - branches pushing the same number of elements merge into plain `string`, which hides an `sh -c` in one of them.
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

        return $type instanceof Union && self::isVisibleListWithFixedProgram($type) ? TaintKind::INPUT_SHELL : 0;
    }

    /** @psalm-pure */
    private static function isVisibleListWithFixedProgram(Union $type): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TKeyedArray || !$atomic->is_list || $atomic->fallback_params !== null) {
                return false;
            }

            foreach ($atomic->properties as $element) {
                if ($element->possibly_undefined) {
                    return false;
                }
            }

            $program = $atomic->properties[0] ?? null;

            if (!$program instanceof Union
                || !$program->allStringLiterals()
                || InterpreterArguments::getSinks($atomic) !== []
            ) {
                return false;
            }
        }

        return true;
    }
}
