<?php declare(strict_types=1);

namespace ModelOwnMixinBuilder;

use App\Builders\InheritedModelBuilder;
use App\Models\IdeHelperAnnotatedModel;
use Eloquent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * #2297: a model's own `@mixin` (laravel-ide-helper writes `@mixin \Eloquent` on every model) replaced the
 * `@mixin Builder<static>` it inherits from the Model stub, so builder calls failed. Psalm 7.5 merges inherited
 * mixins below a class's own ones (vimeo/psalm#13671) and binds `static` against the host, not an earlier
 * matching mixin (vimeo/psalm#13670). `static` must resolve to the called model, never to Model.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2297
 */

/**
 * The `models --write` shape, including its builder-or-model pseudo static methods.
 *
 * @method static Builder<static>|FqEloquentMixinModel whereId($value)
 * @method static Builder<static>|FqEloquentMixinModel withTrashed(bool $withTrashed = true)
 * @mixin \Eloquent
 */
final class FqEloquentMixinModel extends Model
{
    use SoftDeletes;
}

/**
 * ide-helper imports the alias when it does not write fully qualified names.
 *
 * @mixin Eloquent
 */
final class ImportedEloquentMixinModel extends Model {}

/** @mixin \Illuminate\Database\Eloquent\Model */
final class ModelMixinModel extends Model {}

final class HelperMixin
{
    public function marker(): string
    {
        return 'marker';
    }

    /** Clashes with Builder::first(); the model's own mixin wins. */
    public function first(): string
    {
        return 'first';
    }
}

/**
 * The `models --write-mixin` shape: a helper class carrying its own members.
 *
 * @mixin HelperMixin
 */
final class HelperMixinModel extends Model {}

/** @template T */
final class GenericHelper
{
    /** @return T|null */
    public function first(): mixed
    {
        return null;
    }
}

/** @mixin GenericHelper<static> */
final class GenericHelperModel extends Model {}

final class LeafHelper
{
    public function leafOnly(): string
    {
        return 'leaf';
    }

    /** Clashes with Builder::first(); the model's own mixin chain is looked up before the inherited Builder. */
    public function first(): string
    {
        return 'leaf';
    }
}

/** @mixin LeafHelper */
final class OuterHelper {}

/** @mixin OuterHelper */
final class TransitiveHelperModel extends Model {}

/** @mixin \Eloquent */
abstract class AbstractMixinModel extends Model
{
    public static function findFirst(): ?static
    {
        return static::find(1);
    }
}

final class ConcreteMixinChild extends AbstractMixinModel {}

/**
 * The manual workaround from #2297 keeps working unchanged.
 *
 * @mixin \Eloquent
 * @mixin Builder<static>
 */
final class ManualWorkaroundModel extends Model {}

function eloquent_alias_mixin(): void
{
    $_static = FqEloquentMixinModel::where('id', 1);
                                                                           

    $_instance = (new FqEloquentMixinModel())->where('id', 1); \Psalm\Testing\assertType('Builder<FqEloquentMixinModel>', $_static);
                                                                             

    $_find = FqEloquentMixinModel::find(1); \Psalm\Testing\assertType('Builder<FqEloquentMixinModel>', $_instance);
                                                                     

    $_instanceFind = (new FqEloquentMixinModel())->find(1); \Psalm\Testing\assertType('FqEloquentMixinModel|null', $_find);
                                                                             

    $_pseudo = FqEloquentMixinModel::whereId(1)->first(); \Psalm\Testing\assertType('FqEloquentMixinModel|null', $_instanceFind);
                                                                       

    $_trashed = FqEloquentMixinModel::withTrashed()->where('id', 1); \Psalm\Testing\assertType('FqEloquentMixinModel|null', $_pseudo);
                                                                            

    $_imported = ImportedEloquentMixinModel::where('id', 1); \Psalm\Testing\assertType('Builder<FqEloquentMixinModel>', $_trashed);
                                                                                    \Psalm\Testing\assertType('Builder<ImportedEloquentMixinModel>', $_imported);
}

function model_mixin(): void
{
    $_static = ModelMixinModel::where('id', 1);
                                                                      

    $_instanceFind = (new ModelMixinModel())->find(1); \Psalm\Testing\assertType('Builder<ModelMixinModel>', $_static);
                                                                         \Psalm\Testing\assertType('ModelMixinModel|null', $_instanceFind);
}

function helper_mixin(): void
{
    $_where = HelperMixinModel::where('id', 1);
                                                                      

    $_marker = (new HelperMixinModel())->marker(); \Psalm\Testing\assertType('Builder<HelperMixinModel>', $_where);
                                                    

    $_staticFirst = HelperMixinModel::first(); \Psalm\Testing\assertType('string', $_marker);
                                                         

    $_instanceFirst = (new HelperMixinModel())->first(); \Psalm\Testing\assertType('string', $_staticFirst);
                                                            \Psalm\Testing\assertType('string', $_instanceFirst);
}

/** A generic own mixin keeps its own binding next to the inherited Builder<static>. */
function generic_helper_mixin(): void
{
    $_first = GenericHelperModel::first();
                                                                    

    $_instanceFirst = (new GenericHelperModel())->first(); \Psalm\Testing\assertType('GenericHelperModel|null', $_first);
                                                                            

    $_where = GenericHelperModel::where('id', 1); \Psalm\Testing\assertType('GenericHelperModel|null', $_instanceFirst);
                                                                         \Psalm\Testing\assertType('Builder<GenericHelperModel>', $_where);
}

function transitive_helper_mixin(): void
{
    $_leaf = (new TransitiveHelperModel())->leafOnly();
                                                  

    $_first = (new TransitiveHelperModel())->first(); \Psalm\Testing\assertType('string', $_leaf);
                                                   

    $_where = TransitiveHelperModel::where('id', 1); \Psalm\Testing\assertType('string', $_first);
                                                                            \Psalm\Testing\assertType('Builder<TransitiveHelperModel>', $_where);
}

function inherited_mixin(): void
{
    $_find = ConcreteMixinChild::find(1);
                                                                   

    $_instance = (new ConcreteMixinChild())->where('id', 1); \Psalm\Testing\assertType('ConcreteMixinChild|null', $_find);
                                                                           

    $_lateStatic = ConcreteMixinChild::findFirst(); \Psalm\Testing\assertType('Builder<ConcreteMixinChild>', $_instance);
                                                                          \Psalm\Testing\assertType('ConcreteMixinChild|null', $_lateStatic);
}

function unchanged_receivers(): void
{
    $_manual = ManualWorkaroundModel::where('id', 1);
                                                                            

    $_model = Model::where('id', 1); \Psalm\Testing\assertType('Builder<ManualWorkaroundModel>', $_manual);
                                                            \Psalm\Testing\assertType('Builder<Model>', $_model);
}

/** Registered model: the custom builder from `newEloquentBuilder()` and the Query\Builder hop resolve. */
function registered_custom_builder(): void
{
    $_static = IdeHelperAnnotatedModel::where('id', 1);
                                                                                            

    $_instance = (new IdeHelperAnnotatedModel())->where('id', 1); \Psalm\Testing\assertType('InheritedModelBuilder<IdeHelperAnnotatedModel>', $_static);
                                                                                              

    $_find = IdeHelperAnnotatedModel::find(1); \Psalm\Testing\assertType('InheritedModelBuilder<IdeHelperAnnotatedModel>', $_instance);
                                                                        

    $_queryHop = IdeHelperAnnotatedModel::orderBy('id')->get(); \Psalm\Testing\assertType('IdeHelperAnnotatedModel|null', $_find);
                                                                                         \Psalm\Testing\assertType('Collection<int, IdeHelperAnnotatedModel>', $_queryHop);
}

function undefined_methods_still_reported(): void
{
    FqEloquentMixinModel::undefinedBuilderMethod(); // error: UndefinedMagicMethod "Magic method ModelOwnMixinBuilder\FqEloquentMixinModel::undefinedbuildermethod does not exist"
    (new HelperMixinModel())->undefinedBuilderMethod(); // error: UndefinedMagicMethod "Magic method ModelOwnMixinBuilder\HelperMixinModel::undefinedbuildermethod does not exist"
}
?>
