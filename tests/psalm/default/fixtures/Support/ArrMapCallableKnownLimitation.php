<?php declare(strict_types=1);

use Illuminate\Support\Arr;

/**
 * Known limitation: `Arr::map()` and `Arr::mapWithKeys()` take `callable(TValue, TKey)`, and Psalm rejects a
 * string or array callable that declares fewer params than that (UnionTypeComparator::isContainedBy() param-count
 * check), and since Psalm 7.40 (vimeo/psalm#17233) a first-class callable of a builtin, which throws
 * ArgumentCountError on extra arguments. Closures and other first-class callables are accepted. At runtime Laravel
 * catches that ArgumentCountError and retries `Arr::map()` with the value alone, so all of these work. A union
 * `(callable(TValue, TKey): TMapValue)|(callable(TValue): TMapValue)` param loses the closure param inference.
 * `Collection::map` has the same limitation, and ConditionableCallbackParamsHandler types only closure literals for it.
 */
final class ArrMapLimitFixture
{
    public static function shout(string $value): string
    {
        return $value;
    }

    /** @return array<string, string> */
    public static function pair(string $value): array
    {
        return [$value => $value];
    }
}

/** @param array<string, string> $array */
function string_and_array_callables(array $array): void
{
    Arr::map($array, 'strtoupper'); // error: PossiblyInvalidArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](string, string):string, but possibly different type callable[pure](string):string provided"
    Arr::map($array, 'strval'); // error: PossiblyInvalidArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](string, string):string, but possibly different type callable[pure](null|object|scalar):string provided"
    Arr::map($array, [ArrMapLimitFixture::class, 'shout']); // error: PossiblyInvalidArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](string, string):string, but possibly different type callable[impure](string):string provided"
    Arr::map($array, 'ArrMapLimitFixture::shout'); // error: PossiblyInvalidArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](string, string):string, but possibly different type callable[impure](string):string provided"
    Arr::mapWithKeys($array, 'ArrMapLimitFixture::pair'); // error: PossiblyInvalidArgument "Argument 2 of Illuminate\Support\Arr::mapWithKeys expects callable[impure](string, string):array<string, string>, but possibly different type callable[impure](string):array<string, string> provided"
}

/** @param list<string> $list */
function builtin_first_class_callable(array $list): void
{
    $_result = Arr::map($list, strtoupper(...)); // error: InvalidArgument "Argument 2 of Illuminate\Support\Arr::map expects callable[impure](string, int<0, max>):string, but Closure[pure](string):string provided"
                                                                         \Psalm\Testing\assertType('array<int<0, max>, string>', $_result);
}
