<?php declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * filter()/where()/reject() call the callback for every element, and a class-typed first
 * parameter throws TypeError for any non-instance, so every surviving element is an instance
 * of that class. Only the return type is narrowed: argument checking still reports the
 * coercion (pinned in the expected output below).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1912
 */
final class CollectionFilterCallbackParamTest extends CfcpAnimal
{
    /** @param Collection<int, CfcpAnimal> $animals */
    public function narrowsSupertypeToParamClass(Collection $animals): void
    {
        $_dogs = $animals->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
                                                                         \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_dogs);
    }

    /** @param Collection<array-key, mixed> $moves */
    public function narrowsMixedToParamClass(Collection $moves): void
    {
        $_dogs = $moves->filter(fn (CfcpDog $_d): bool => true); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CfcpDog"
                                                                               \Psalm\Testing\assertType('Collection<array-key, CfcpDog>', $_dogs);
    }

    public function narrowsUntypedCollectionToParamClass(Collection $moves): void
    {
        $_dogs = $moves->filter(fn (CfcpDog $_d): bool => true); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CfcpDog"
                                                                               \Psalm\Testing\assertType('Collection<array-key, CfcpDog>', $_dogs);
    }

    /** @param Collection<int, CfcpDog> $dogs */
    public function unrelatedParamKeepsResult(Collection $dogs): void
    {
        $_result = $dogs->filter(fn (CfcpItem $_i): bool => true); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpDog, int):bool|null, but Closure[pure](CfcpItem):true provided"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function unrelatedParamOnSupertypeKeepsResult(Collection $animals): void
    {
        $_result = $animals->filter(fn (CfcpItem $_i): bool => true); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but Closure[pure](CfcpItem):true provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpDog|null> $dogs */
    public function nullableParamKeepsNullWhenValueHasNull(Collection $dogs): void
    {
        $_result = $dogs->filter(fn (?CfcpDog $_d): bool => true);
                                                                                \Psalm\Testing\assertType('Collection<int, CfcpDog|null>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function nullableParamDoesNotInventNull(Collection $animals): void
    {
        $_result = $animals->filter(fn (?CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog|null):true provided"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, mixed> $items */
    public function nullableParamOnMixedKeepsNull(Collection $items): void
    {
        $_result = $items->filter(fn (?CfcpDog $_d): bool => true); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CfcpDog|null"
                                                                                \Psalm\Testing\assertType('Collection<int, CfcpDog|null>', $_result);
    }

    /** @param Collection<int, CfcpDog|null> $dogs */
    public function nonNullableParamDropsNull(Collection $dogs): void
    {
        $_result = $dogs->filter(fn (CfcpDog $_d): bool => true); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpDog|null, int):bool|null, but Closure[pure](CfcpDog):true provided"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    // The implicit nullable (`CfcpDog $_d = null`) is deprecated since PHP 8.4 (reported as DeprecatedSyntax, see
    // --EXPECTF--); it is still the shape being tested, since the closure param keeps `null` through its default.
    /** @param Collection<int, CfcpDog|null> $dogs */
    public function defaultNullParamKeepsNull(Collection $dogs): void
    {
        $_result = $dogs->filter(fn (CfcpDog $_d = null): bool => true); // error: DeprecatedSyntax "Making the type of $_d nullable with its null default is deprecated since PHP 8.4, declare the type nullable"
                                                                                \Psalm\Testing\assertType('Collection<int, CfcpDog|null>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function rejectNarrows(Collection $animals): void
    {
        $_dogs = $animals->reject(fn (CfcpDog $_d): bool => false); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::reject expects CfcpAnimal|bool|callable[impure](CfcpAnimal, int):bool, but parent type Closure[pure](CfcpDog):false provided"
                                                                         \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_dogs);
    }

    /** @param LazyCollection<int, CfcpAnimal> $animals */
    public function lazyCollectionNarrows(LazyCollection $animals): void
    {
        $_dogs = $animals->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\LazyCollection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
                                                                             \Psalm\Testing\assertType('LazyCollection<int, CfcpDog>', $_dogs);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function whereNarrows(Collection $animals): void
    {
        $_dogs = $animals->where(fn (CfcpDog $_d): bool => true);
                                                                         \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_dogs);
    }

    /** @param Collection<int, CfcpNamed> $named */
    public function interfaceValueNarrowsToParamClass(Collection $named): void
    {
        $_result = $named->filter(fn (CfcpAnimal $_a): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpNamed, int):bool|null, but parent type Closure[pure](CfcpAnimal):true provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpSuit|CfcpDog> $items */
    public function enumParamNarrows(Collection $items): void
    {
        $_result = $items->filter(fn (CfcpSuit $_s): bool => true); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpDog|CfcpSuit, int):bool|null, but Closure[pure](CfcpSuit):true provided"
                                                                            \Psalm\Testing\assertType('Collection<int, CfcpSuit>', $_result);
    }

    /** @param Collection<int, CfcpAnimal|CfcpItem> $items */
    public function dropsUnrelatedAtomics(Collection $items): void
    {
        $_result = $items->filter(fn (CfcpDog $_d): bool => true); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal|CfcpItem, int):bool|null, but Closure[pure](CfcpDog):true provided"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function secondParamDoesNotAffectNarrowing(Collection $animals): void
    {
        $_dogs = $animals->filter(function (CfcpDog $_d, int $_key): bool { // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog, int):true provided"
            return true;
        });
                                                                         \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_dogs);
    }

    /** @param \Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model> $models */
    public function eloquentCollectionNarrows(\Illuminate\Database\Eloquent\Collection $models): void
    {
        $_result = $models->filter(fn (CfcpModel $_m): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Database\Eloquent\Collection::filter expects callable[impure](Illuminate\Database\Eloquent\Model, int):bool|null, but parent type Closure[pure](CfcpModel):true provided"
                                                                                                           \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, CfcpModel>', $_result);
    }

    /** @param Collection<int, CfcpAnimal|null> $animals */
    public function predicateAloneStillNarrows(Collection $animals): void
    {
        $_result = $animals->filter(fn (?CfcpAnimal $_a): bool => $_a instanceof CfcpDog);
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, CfcpAnimal|CfcpItem> $items */
    public function paramNarrowingFeedsPredicate(Collection $items): void
    {
        // The predicate matcher alone declines (CfcpItem is not a CfcpAnimal, so the callback would throw TypeError); it only runs on the param-narrowed TValue.
        $_result = $items->filter(fn (CfcpAnimal $_a): bool => $_a instanceof CfcpDog); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal|CfcpItem, int):bool|null, but Closure[pure](CfcpAnimal):bool provided"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, mixed> $items */
    public function mixedValueWithInstanceofPredicate(Collection $items): void
    {
        $_result = $items->filter(fn (?CfcpAnimal $_a): bool => $_a instanceof CfcpDog); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CfcpAnimal|null"
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, CfcpAnimal|CfcpItem> $animals */
    public function unrecognizedPredicateStillKeepsParamNarrowing(Collection $animals): void
    {
        $_result = $animals->filter(fn (CfcpAnimal $_a): bool => $_a->name !== ''); // error: InvalidArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal|CfcpItem, int):bool|null, but Closure[read-props](CfcpAnimal):bool provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function multiStatementBodyKeepsParamNarrowing(Collection $animals): void
    {
        $_result = $animals->filter(function (CfcpDog $_d): bool { // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
            $_unused = $_d;

            return true;
        });
                                                                           \Psalm\Testing\assertType('Collection<int, CfcpDog>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function rejectGetsNoPredicateNarrowing(Collection $animals): void
    {
        $_result = $animals->reject(fn (CfcpAnimal $_a): bool => $_a instanceof CfcpDog);
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, int|string> $items */
    public function scalarParamDeclines(Collection $items): void
    {
        $_result = $items->filter(fn (int $_i): bool => true); // error: InvalidScalarArgument "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](int|string, int):bool|null, but Closure[pure](int):true provided"
                                                                              \Psalm\Testing\assertType('Collection<int, int|string>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function untypedParamDeclines(Collection $animals): void
    {
        $_result = $animals->filter(fn ($_a): bool => true);
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function mixedParamDeclines(Collection $animals): void
    {
        $_result = $animals->filter(fn (mixed $_a): bool => true);
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal|int> $items */
    public function mixedClassAndScalarParamDeclines(Collection $items): void
    {
        $_result = $items->filter(fn (CfcpDog|int $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal|int, int):bool|null, but parent type Closure[pure](CfcpDog|int):true provided"
                                                                                  \Psalm\Testing\assertType('Collection<int, CfcpAnimal|int>', $_result);
    }

    /** @param Collection<int, object> $items */
    public function objectParamDeclines(Collection $items): void
    {
        $_result = $items->filter(fn (object $_o): bool => true);
                                                                          \Psalm\Testing\assertType('Collection<int, object>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function firstIsNotNarrowed(Collection $animals): void
    {
        $_first = $animals->first(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::first expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
                                                                 \Psalm\Testing\assertType('CfcpAnimal|null', $_first);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function twoArgumentsDecline(Collection $animals): void
    {
        $_result = $animals->where(fn (CfcpDog $_d): bool => true, '=');
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function noClosureDeclines(Collection $animals, callable $cb): void
    {
        $_result = $animals->reject($cb); // error: MixedArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::reject expects CfcpAnimal|bool|callable[impure](CfcpAnimal, int):bool, but parent type callable[impure] provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function variadicParamDeclines(Collection $animals): void
    {
        $_result = $animals->filter(fn (CfcpDog ...$_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog...):true provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param Collection<int, CfcpAnimal> $animals */
    public function firstClassCallableDeclines(Collection $animals): void
    {
        $_result = $animals->filter(self::isDog(...)); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[impure](CfcpDog):bool provided"
                                                                              \Psalm\Testing\assertType('Collection<int, CfcpAnimal>', $_result);
    }

    /** @param CfcpWithMetadata<CfcpDog, CfcpAnimal> $c */
    public function subclassWithExtraTemplateKeepsType(CfcpWithMetadata $c): void
    {
        $_result = $c->filter(fn (CfcpDog $_d): bool => true);
                                                                                        \Psalm\Testing\assertType('CfcpWithMetadata<CfcpDog, CfcpAnimal>', $_result);
    }

    /** @param CfcpBag<int, CfcpAnimal> $bag */
    public function layoutPreservingSubclassKeepsType(CfcpBag $bag): void
    {
        $_result = $bag->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of CfcpBag::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
                                                                           \Psalm\Testing\assertType('CfcpBag<int, CfcpAnimal>', $_result);
    }

    /**
     * @template C of Collection<int, CfcpAnimal>
     * @param C $c
     * @return C
     */
    public function templateReceiverKeepsType(Collection $c): Collection
    {
        $_result = $c->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
        // Returning the result pins that it stays assignable to C (no InvalidReturnStatement).
        return $_result;
    }

    /** @param Collection<int, CfcpAnimal>&CfcpNamed $c */
    public function intersectionReceiverKeepsType(Collection $c): void
    {
        $_result = $c->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided"
                                                                                        \Psalm\Testing\assertType('Collection<int, CfcpAnimal>&CfcpNamed', $_result);
    }

    /** @param Collection<int, CfcpAnimal>|\Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model> $c */
    public function unionReceiverStillNarrowsBaseBranch(Collection $c): void
    {
        $_result = $c->filter(fn (CfcpDog $_d): bool => true); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Support\Collection::filter expects callable[impure](CfcpAnimal, int):bool|null, but parent type Closure[pure](CfcpDog):true provided", InvalidArgument "Argument 1 of Illuminate\Database\Eloquent\Collection::filter expects callable[impure](Illuminate\Database\Eloquent\Model, int):bool|null, but Closure[pure](CfcpDog):true provided"
                                                                                                                                                              \Psalm\Testing\assertType('Collection<int, CfcpDog>|\\Illuminate\\Database\\Eloquent\\Collection<int, \\Illuminate\\Database\\Eloquent\\Model>', $_result);
    }

    /** @param Collection<int, mixed> $items */
    public function parentParamDeclines(Collection $items): void
    {
        $_result = $items->reject(fn (parent $_x): bool => false); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CfcpAnimal"
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /** @param Collection<int, mixed> $items */
    public function selfParamDeclines(Collection $items): void
    {
        $_result = $items->reject(fn (self $_x): bool => false); // error: MixedArgumentTypeCoercion "Type mixed should be a subtype of CollectionFilterCallbackParamTest"
                                                                         \Psalm\Testing\assertType('Collection<int, mixed>', $_result);
    }

    /**
     * reject()/where() are declared on EnumeratesValues and do not reach the handler for an
     * Eloquent\Collection receiver (filter() does), so these keep the declared type.
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model> $models
     */
    public function eloquentCollectionRejectIsNotHandled(\Illuminate\Database\Eloquent\Collection $models): void
    {
        $_result = $models->reject(fn (CfcpModel $_m): bool => false); // error: ArgumentTypeCoercion "Argument 1 of Illuminate\Database\Eloquent\Collection::reject expects Illuminate\Database\Eloquent\Model|bool|callable[impure](Illuminate\Database\Eloquent\Model, int):bool, but parent type Closure[pure](CfcpModel):false provided"
                                                                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\Illuminate\\Database\\Eloquent\\Model>', $_result);
    }

    /** @param \Illuminate\Database\Eloquent\Collection<int, \Illuminate\Database\Eloquent\Model> $models */
    public function eloquentCollectionWhereIsNotHandled(\Illuminate\Database\Eloquent\Collection $models): void
    {
        $_result = $models->where(fn (CfcpModel $_m): bool => true);
                                                                                                                                     \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\Illuminate\\Database\\Eloquent\\Model>', $_result);
    }

    private static function isDog(CfcpDog $_d): bool
    {
        return true;
    }
}

interface CfcpNamed {}

abstract class CfcpAnimal implements CfcpNamed
{
    public string $name = '';
}

final class CfcpDog extends CfcpAnimal {}

final class CfcpItem {}

enum CfcpSuit
{
    case Hearts;
}

/**
 * @template V
 * @template M
 * @extends Collection<int, V>
 */
final class CfcpWithMetadata extends Collection {}

/**
 * @template TKey of array-key
 * @template TValue
 * @extends Collection<TKey, TValue>
 */
final class CfcpBag extends Collection {}

abstract class CfcpModel extends \Illuminate\Database\Eloquent\Model {}
?>
