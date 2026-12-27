<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Session;

use Illuminate\Contracts\Session\Session;
use PhpParser\Node\Arg;
use Psalm\CodeLocation;
use Psalm\LaravelPlugin\Internal\Arg as ArgUtil;
use Psalm\Plugin\EventHandler\AfterFunctionCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFunctionCallAnalysisEvent;
use Psalm\Type\Atomic;
use Psalm\Type\Atomic\Scalar;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Stores what `session(['key' => $value])` writes in the keyed store the session stubs read.
 *
 * Not a stub: `@psalm-flow ($key) -> Session::$attributes[*]` can neither tell the keys of the array apart nor skip a
 * string `$key`, which is a read. An array whose keys are not all known is stored under any key.
 */
final class SessionArrayTaintHandler implements AfterFunctionCallAnalysisInterface
{
    /** Keep in sync with the `@psalm-flow` store in `Session/Store.phpstub` and of `session()` in `Foundation/helpers.phpstub`. */
    private const STORE = Session::class . '::$attributes';

    private const ANY_KEY = [[false, '']];

    #[\Override]
    public static function afterFunctionCallAnalysis(AfterFunctionCallAnalysisEvent $event): void
    {
        if ($event->getFunctionId() !== 'session') {
            return;
        }

        $args = \array_values($event->getExpr()->getArgs());
        $first = $args[0] ?? null;
        $arg = $first?->unpack === true ? $first : ArgUtil::byNameOrPosition($args, 0, 'key');

        if (!$arg instanceof Arg) {
            return;
        }

        $source = $event->getStatementsSource();
        $type = $source->getNodeTypeProvider()->getType($arg->value);

        if (!$type instanceof Union || $type->parent_nodes === []) {
            return;
        }

        $arrays = \array_filter(
            $type->getAtomicTypes(),
            static fn(Atomic $atomic): bool => !$atomic instanceof Scalar && !$atomic instanceof TNull && !$atomic instanceof TNamedObject,
        );

        // Any other `$key` is a read.
        if ($arrays === [] && !$arg->unpack) {
            return;
        }

        $codebase = $event->getCodebase();

        if (!$codebase->tracksTaintFlow($source)) {
            return;
        }

        $location = new CodeLocation($source, $arg->value);
        $array = $codebase->getTaintNode($source, 'session data', $location, $type);

        if ($arg->unpack) {
            $element = $codebase->getTaintNode($source, 'unpacked session data', $location);
            $codebase->addTaintPath($source, $array, $element, 'arrayvalue-fetch');
            $codebase->addTaintStoreWrite($source, self::STORE, self::ANY_KEY, $element, '=');

            return;
        }

        foreach ($arrays as $atomic) {
            if (!$atomic instanceof TKeyedArray || $atomic->fallback_params !== null) {
                $codebase->addTaintStoreWrite($source, self::STORE, self::ANY_KEY, $array, '=');

                continue;
            }

            foreach (\array_keys($atomic->properties) as $key) {
                $names = self::names((string) $key);
                $element = $codebase->getTaintNode($source, "session data '{$key}'", $location);
                $codebase->addTaintPath($source, $array, $element, "arrayvalue-fetch-'{$key}'");
                $codebase->addTaintStoreWrite($source, self::STORE, $names, $element, '=');

                // `all()` and `only()` return the values under their keys, but their stub flow adds no key.
                $entry = $codebase->getTaintNode($source, "session data entry '{$key}'", $location);
                $codebase->addTaintPath($source, $element, $entry, "arrayvalue-assignment-'{$key}'");
                $codebase->addTaintStoreWrite($source, self::STORE, $names, $entry, '=');
            }
        }
    }

    /**
     * `Arr::set()` nests a dotted key, so `a.b` is also read as part of `a`, and its own items as `a.b.*`.
     *
     * @return non-empty-list<array{bool, string}>
     *
     * @psalm-pure
     */
    private static function names(string $key): array
    {
        $names = [[true, $key], [false, $key . '.']];

        for ($dot = \strpos($key, '.'); $dot !== false; $dot = \strpos($key, '.', $dot + 1)) {
            $names[] = [true, \substr($key, 0, $dot)];
        }

        return $names;
    }
}
