<?php declare(strict_types=1);

namespace App\Sandbox;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Standard Laravel scaffold: `use HasFactory;` without the template arg.
 * `php artisan make:model -f` produces this shape, so it covers the common
 * case where downstream `Model::factory()->count(N)->make()` chains break
 * without plugin intervention.
 *
 * Tracked by ModelFactoryMethodTypeProvider (Option A) and the
 * FactoryCountTypeProvider Model fallback (Option B).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/960
 */
class Bookshelf extends Model
{
    use HasFactory;
}

/**
 * @extends Factory<Bookshelf>
 */
final class BookshelfFactory extends Factory
{
    /** @var class-string<Bookshelf> */
    protected $model = Bookshelf::class;

    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

// ----- Option A: factory() returns Factory<Bookshelf> even without `@use HasFactory<...>` -----
$_factory = Bookshelf::factory();
                                                                                                                         \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Factories\\Factory<\\App\\Sandbox\\Bookshelf, null>', $_factory);;

// ----- Option A: count(N)->make() chains through to Collection<int, Bookshelf> -----
$_shelves = Bookshelf::factory()->count(10)->make();
                                                                                                                 \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Sandbox\\Bookshelf>', $_shelves);;

// ----- Option A: bare make() (no count) returns the single model -----
$_single = Bookshelf::factory()->make();
                                                                 \Psalm\Testing\assertType('\\App\\Sandbox\\Bookshelf', $_single);;

// ----- foreach over the count(N) result must not trigger PossibleRawObjectIteration -----
foreach (Bookshelf::factory()->count(10)->make() as $_shelf) {
                                                                    \Psalm\Testing\assertType('\\App\\Sandbox\\Bookshelf', $_shelf);;
}

// ----- create() chain mirrors make() -----
$_created = Bookshelf::factory()->count(3)->create();
                                                                                                                 \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Sandbox\\Bookshelf>', $_created);;

// ----- LSB: HasFactory inherited via abstract base, still resolves to subclass -----
abstract class Entity extends Model
{
    use HasFactory;
}

class Page extends Entity
{
}

$_pageFactory = Page::factory();
                                                                                                                        \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Factories\\Factory<\\App\\Sandbox\\Page, null>', $_pageFactory);;

$_pages = Page::factory()->count(3)->make();
                                                                                                          \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Sandbox\\Page>', $_pages);;


/**
 * @extends Factory<CustomMethodModel>
 */
final class CustomMethodFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class CustomMethodModel extends Model
{
    use HasFactory;

    protected static function newFactory(): CustomMethodFactory
    {
        return CustomMethodFactory::new();
    }
}

$_customMethodFactory = CustomMethodModel::factory();
                                                                                              \Psalm\Testing\assertType('\\App\\Sandbox\\CustomMethodFactory<null>', $_customMethodFactory);;

final class DocblockCustomMethodModel extends Model
{
    use HasFactory;

    /** @return CustomMethodFactory */
    protected static function newFactory()
    {
        return CustomMethodFactory::new();
    }
}

$_docblockCustomMethodFactory = DocblockCustomMethodModel::factory();
                                                                                                      \Psalm\Testing\assertType('\\App\\Sandbox\\CustomMethodFactory<null>', $_docblockCustomMethodFactory);;

final class NullCustomMethodModel extends Model
{
    use HasFactory;

    protected static function newFactory(): null
    {
        return null;
    }
}

$_nullCustomMethodFactory = NullCustomMethodModel::factory();
                                                                                                             \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\NullCustomMethodModel, null>', $_nullCustomMethodFactory);;

final class NonFactoryCustomMethodModel extends Model
{
    use HasFactory;

    protected static function newFactory(): \stdClass
    {
        return new \stdClass();
    }
}

$_nonFactoryCustomMethodFactory = NonFactoryCustomMethodModel::factory();
                                                                                                                         \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\NonFactoryCustomMethodModel, null>', $_nonFactoryCustomMethodFactory);;

final class UnscannedCustomMethodModel extends Model
{
    use HasFactory;

    /**
     * @return NeverScannedFactory
     * @psalm-suppress UndefinedDocblockClass
     */
    protected static function newFactory()
    {
        throw new \RuntimeException();
    }
}

$_unscannedCustomMethodFactory = UnscannedCustomMethodModel::factory();
                                                                                                                       \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\UnscannedCustomMethodModel, null>', $_unscannedCustomMethodFactory);;

/**
 * @extends Factory<StaticPropertyModel>
 */
final class StaticPropertyFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class StaticPropertyModel extends Model
{
    use HasFactory;

    /** @var class-string<StaticPropertyFactory> */
    protected static $factory = StaticPropertyFactory::class;
}

$_staticPropertyFactory = StaticPropertyModel::factory();
                                                                                                  \Psalm\Testing\assertType('\\App\\Sandbox\\StaticPropertyFactory<null>', $_staticPropertyFactory);;

/**
 * @extends Factory<AttributedModel>
 */
final class AttributedFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

/** @psalm-suppress InvalidArgument Laravel's attribute accepts this concrete Factory subclass. */
#[UseFactory(AttributedFactory::class)]
final class AttributedModel extends Model
{
    use HasFactory;
}

$_attributedFactory = AttributedModel::factory();
                                                                                          \Psalm\Testing\assertType('\\App\\Sandbox\\AttributedFactory<null>', $_attributedFactory);;

final class AmbiguousCustomMethodModel extends Model
{
    use HasFactory;

    /** @var class-string<StaticPropertyFactory> */
    protected static $factory = StaticPropertyFactory::class;

    protected static function newFactory(): CustomMethodFactory|StaticPropertyFactory
    {
        return CustomMethodFactory::new();
    }
}

$_ambiguousCustomMethodFactory = AmbiguousCustomMethodModel::factory();
                                                                                                                       \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\AmbiguousCustomMethodModel, null>', $_ambiguousCustomMethodFactory);;

final class NonFactoryPropertyModel extends Model
{
    use HasFactory;

    /** @var class-string<\stdClass> */
    protected static $factory = \stdClass::class;
}

$_nonFactoryProperty = NonFactoryPropertyModel::factory();
                                                                                                          \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\NonFactoryPropertyModel, null>', $_nonFactoryProperty);;

final class UnboundFactory extends Factory // error: MissingTemplateParam "App\Sandbox\UnboundFactory has missing template params when extending Illuminate\Database\Eloquent\Factories\Factory, expecting at least 1"
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class UnboundFactoryModel extends Model
{
    use HasFactory;

    /** @var class-string<UnboundFactory> */
    protected static $factory = UnboundFactory::class;
}

$_unboundFactory = UnboundFactoryModel::factory();
                                                                                                  \Psalm\Testing\assertType('Factory<\\App\\Sandbox\\UnboundFactoryModel, null>', $_unboundFactory);;

/**
 * @extends Factory<InheritedStaticPropertyModel>
 */
final class InheritedStaticPropertyFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

abstract class InheritedStaticPropertyBase extends Model
{
    use HasFactory;

    /** @var class-string<InheritedStaticPropertyFactory> */
    protected static $factory = InheritedStaticPropertyFactory::class;
}

final class InheritedStaticPropertyModel extends InheritedStaticPropertyBase
{
}

$_inheritedStaticPropertyFactory = InheritedStaticPropertyModel::factory();
                                                                                                                    \Psalm\Testing\assertType('\\App\\Sandbox\\InheritedStaticPropertyFactory<null>', $_inheritedStaticPropertyFactory);;

/**
 * @extends Factory<LiteralStaticPropertyModel>
 */
final class LiteralStaticPropertyFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class LiteralStaticPropertyModel extends Model
{
    use HasFactory;

    /** @psalm-suppress MissingPropertyType */
    protected static $factory = LiteralStaticPropertyFactory::class;
}

$_literalStaticPropertyFactory = LiteralStaticPropertyModel::factory();
                                                                                                                \Psalm\Testing\assertType('\\App\\Sandbox\\LiteralStaticPropertyFactory<null>', $_literalStaticPropertyFactory);;

/**
 * @extends Factory<SignatureReturnModel>
 */
final class SignatureReturnFactory extends Factory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

final class SignatureReturnModel extends Model
{
    use HasFactory;

    /**
     * @return Factory
     * @psalm-suppress MismatchingDocblockReturnType
     */
    protected static function newFactory(): SignatureReturnFactory
    {
        return SignatureReturnFactory::new();
    }
}

$_signatureReturnFactory = SignatureReturnModel::factory();
                                                                                                    \Psalm\Testing\assertType('\\App\\Sandbox\\SignatureReturnFactory<null>', $_signatureReturnFactory);;

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory as ConventionHasFactory;
use Illuminate\Database\Eloquent\Model as ConventionModelBase;

final class ConventionModel extends ConventionModelBase
{
    use ConventionHasFactory;
}

namespace Database\Factories;

use App\Models\ConventionModel;
use Illuminate\Database\Eloquent\Factories\Factory as LaravelFactory;

/**
 * @extends LaravelFactory<ConventionModel>
 */
final class ConventionModelFactory extends LaravelFactory
{
    /** @return array<string, mixed> */
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}

namespace App\Models;

$_conventionFactory = ConventionModel::factory();
                                                                                                      \Psalm\Testing\assertType('\\Database\\Factories\\ConventionModelFactory<null>', $_conventionFactory);;
?>
