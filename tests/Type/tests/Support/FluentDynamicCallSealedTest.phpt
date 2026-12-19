--FILE--
<?php declare(strict_types=1);

namespace App\Sandbox\FluentDynamicCallSealed;

use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Database\Schema\IndexDefinition;
use Illuminate\Support\Fluent;

// A seal the class states itself (`@method` tags, `@psalm-seal-methods`) or inherits, and a `__call` of its own,
// keep Psalm's reporting; the value is checked against the receiver's `TValue`.

/**
 * @method string declaredByTag()
 * @extends Fluent<string, mixed>
 */
class Tagged extends Fluent {}

final class ChildOfTagged extends Tagged {}

/**
 * @psalm-seal-methods
 * @extends Fluent<string, int>
 */
final class ExplicitSeal extends Fluent {}

/** @extends Fluent<string, int> */
final class OwnCall extends Fluent
{
    /**
     * @param string $method
     * @param array<array-key, mixed> $parameters
     * @return $this
     */
    #[\Override]
    public function __call($method, $parameters)
    {
        return $this;
    }
}

/** @param Fluent<string, int> $f */
function rejected(Fluent $f, Tagged $t, ChildOfTagged $ct, ExplicitSeal $e, OwnCall $o, ColumnDefinition $c, IndexDefinition $i): void
{
    $f->wrongValue('x');
    $t->undeclared();
    $ct->undeclared();
    $e->undeclared();
    $o->undeclared();
    $c->indexed();
    $i->bogus();
}
?>
--EXPECTF--
InvalidArgument on line %d: Argument 2 of Illuminate\Support\Fluent::__call expects array{0?: int|null, ...<array-key, mixed>}, but list{'x'} provided
  offset 0 expects int|null, 'x' provided
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDynamicCallSealed\Tagged::undeclared does not exist
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDynamicCallSealed\ChildOfTagged::undeclared does not exist
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDynamicCallSealed\ExplicitSeal::undeclared does not exist
UndefinedMagicMethod on line %d: Magic method App\Sandbox\FluentDynamicCallSealed\OwnCall::undeclared does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Database\Schema\ColumnDefinition::indexed does not exist
UndefinedMagicMethod on line %d: Magic method Illuminate\Database\Schema\IndexDefinition::bogus does not exist
