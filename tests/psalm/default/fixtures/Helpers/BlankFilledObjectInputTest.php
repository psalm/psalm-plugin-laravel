<?php declare(strict_types=1);

use App\Models\Customer;
use function Psalm\Testing\assertType;

// A Stringable object also matches the `''` literal arm of a conditional on
// Psalm 7, so blank($stringable) used to infer `true`. Laravel returns false for
// a model, and decides Countable / Stringable objects at runtime (bool).
function probe(Customer $model, ?Customer $maybe, \Stringable $str, \Countable $cnt, mixed $mixed, Customer|string $union, \Stringable|null $maybeStr): void
{
    $_blankModel = blank($model);
    assertType('false', $_blankModel); ;
    $_blankMaybe = blank($maybe);
    assertType('bool', $_blankMaybe); ;
    $_blankStr = blank($str);
    assertType('bool', $_blankStr); ;
    $_blankCnt = blank($cnt);
    assertType('bool', $_blankCnt); ;
    $_blankMixed = blank($mixed);
    assertType('bool', $_blankMixed); ;
    $_blankUnion = blank($union);
    assertType('bool', $_blankUnion); ;
    $_blankMaybeStr = blank($maybeStr);
    assertType('bool', $_blankMaybeStr); ;

    $_filledModel = filled($model);
    assertType('true', $_filledModel); ;
    $_filledMaybe = filled($maybe);
    assertType('bool', $_filledMaybe); ;
    $_filledStr = filled($str);
    assertType('bool', $_filledStr); ;
    $_filledCnt = filled($cnt);
    assertType('bool', $_filledCnt); ;
    $_filledMixed = filled($mixed);
    assertType('bool', $_filledMixed); ;
    $_filledUnion = filled($union);
    assertType('bool', $_filledUnion); ;

    $_transformModel = transform($model, fn (Customer $c): int => \count($c->getAttributes()), fn () => 'd');
    assertType('int<0, max>', $_transformModel); ;
    $_transformMaybe = transform($maybe, fn (?Customer $c): int => $c === null ? 0 : 1, fn () => 'd');
    assertType('\'d\'|0|1', $_transformMaybe); ;
}

// An empty SimpleXMLElement casts to false, so it is not "any other object": blank() / filled() /
// transform() decide at runtime (bool). A final userland object is always truthy.
final class PlainObject
{
}

function probe_falsy_objects(\SimpleXMLElement $xml, PlainObject $plain): void
{
    $_blankXml = blank($xml);
    assertType('bool', $_blankXml); ;
    $_blankPlain = blank($plain);
    assertType('false', $_blankPlain); ;

    $_filledXml = filled($xml);
    assertType('bool', $_filledXml); ;
    $_filledPlain = filled($plain);
    assertType('true', $_filledPlain); ;

    $_transformXml = transform($xml, fn (\SimpleXMLElement $_x): int => 1, 'd');
    assertType('\'d\'|1|mixed', $_transformXml); ;
    $_transformPlain = transform($plain, fn (PlainObject $_p): int => 1, 'd');
    assertType('1', $_transformPlain); ;
}
?>
