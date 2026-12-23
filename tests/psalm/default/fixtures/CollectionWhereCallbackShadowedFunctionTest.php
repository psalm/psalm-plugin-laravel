<?php declare(strict_types=1);

/**
 * The Collection where()/filter() predicate matcher only trusts calls that resolve to the
 * global builtin: a same-named namespaced function or a `use function` import wins at
 * runtime and may mean anything.
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1648
 */

namespace CollectionWhereCallbackShadowedFunctionTest\Helpers {
    function is_string(mixed $value): bool
    {
        return $value !== null;
    }
}

namespace {
    /** PHP 8 removed is_real(), so userland may declare a global function with that name. */
    function is_real(mixed $value): bool
    {
        return $value !== null;
    }
}

namespace CollectionWhereCallbackShadowedFunctionTest {
    use Illuminate\Support\Collection;

    use function CollectionWhereCallbackShadowedFunctionTest\Helpers\is_string;

    function is_a(mixed $value, string $class): bool
    {
        return $value !== $class;
    }

    final class CollectionWhereCallbackShadowedFunctionTest
    {
        /** @param Collection<int, string|\stdClass> $items */
        public function namespacedFunctionDoesNotNarrow(Collection $items): void
        {
            $_result = $items->where(fn (string|\stdClass $value) => is_a($value, \stdClass::class));
                                                                                        \Psalm\Testing\assertType('Collection<int, \\stdClass|string>', $_result);
        }

        /** @param Collection<int, string|int> $items */
        public function importedFunctionDoesNotNarrow(Collection $items): void
        {
            $_result = $items->where(fn (string|int $value) => is_string($value));
                                                                                  \Psalm\Testing\assertType('Collection<int, int|string>', $_result);
        }

        // The two-argument is_a() on a string is deprecated since PHP 8.6 (reported as DeprecatedFunction,
        // see --EXPECTF--); the call stays because the narrowing of the unshadowed builtin is what is tested.
        /** @param Collection<int, string|\stdClass> $items */
        public function fullyQualifiedBuiltinNarrows(Collection $items): void
        {
            $_result = $items->where(fn (string|\stdClass $value) => \is_a($value, \stdClass::class)); // error: DeprecatedFunction "Calling is_a() with a class name when allow_string is false is deprecated since PHP 8.6, check class_exists() first and pass true for allow_string"
                                                                                 \Psalm\Testing\assertType('Collection<int, \\stdClass>', $_result);
        }

        /** @param Collection<int, string|null> $items */
        public function unshadowedBuiltinFallbackNarrows(Collection $items): void
        {
            $_result = $items->where(fn (?string $value) => !is_null($value));
                                                                              \Psalm\Testing\assertType('Collection<int, string>', $_result);
        }

        /** @param Collection<int, float|string|null> $items */
        public function userlandGlobalIsRealDoesNotNarrow(Collection $items): void
        {
            $_result = $items->filter(fn (mixed $value): bool => is_real($value));
                                                                                         \Psalm\Testing\assertType('Collection<int, float|null|string>', $_result);
        }
    }
}
?>
