<?php declare(strict_types=1);

use App\Models\CollectionGroupingModel;
use Illuminate\Support\Collection;
use function Psalm\Testing\assertType;

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/2005 (and #1917, #2328).
 *
 * keyBy()/groupBy() by column name rebuild the result as `<class><key, value>`, which only fits a plain class
 * receiver whose own templates are (TKey, TValue). A template-bound receiver (`C of Collection<..>`) is declined,
 * and the stub's `static<...>` answers: since Psalm 7.18 (vimeo/psalm#14579) it keeps those arguments instead of
 * collapsing the result into the receiver template `C`. keyBy()/groupBy() build a new collection, so `@return C`
 * is reported in every case, even when the key type happens to match. Psalm reports the line of the `@return` tag,
 * which therefore ends on the function's line, where a marker can stand.
 * A subclass with a different template list is covered by Issue2005KeyByForeignTemplateListKnownLimitation.php.
 */

/**
 * @template C of Collection<int, CollectionGroupingModel>
 * @param C $rows
 * @return C */ function template_receiver_is_not_the_template(Collection $rows): Collection // error: MixedReturnTypeCoercion "The declared return type 'C:fn-template_receiver_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>' for template_receiver_is_not_the_template is more specific than the inferred return type 'Illuminate\Support\Collection<array-key, App\Models\CollectionGroupingModel>&static'"
{
    return $rows->keyBy('foreign_id'); // error: MixedReturnTypeCoercion "The type 'Illuminate\Support\Collection<array-key, App\Models\CollectionGroupingModel>&static' is more general than the declared return type 'C:fn-template_receiver_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>' for template_receiver_is_not_the_template"
}

/**
 * @template C of Collection<int, CollectionGroupingModel>
 * @param C $rows
 * @return C */ function group_by_nests_so_it_is_not_the_template(Collection $rows): Collection // error: InvalidReturnType "The declared return type 'C:fn-group_by_nests_so_it_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>' for group_by_nests_so_it_is_not_the_template is incorrect, got 'Illuminate\Support\Collection<array-key, C:fn-group_by_nests_so_it_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>>&static'"
{
    return $rows->groupBy('foreign_id'); // error: InvalidReturnStatement "The inferred type 'Illuminate\Support\Collection<array-key, C:fn-group_by_nests_so_it_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>>&static' does not match the declared return type 'C:fn-group_by_nests_so_it_is_not_the_template as Illuminate\Support\Collection<int, App\Models\CollectionGroupingModel>' for group_by_nests_so_it_is_not_the_template"
}

/**
 * @template C of Collection<string, CollectionGroupingModel>
 * @param C $rows
 * @return C */ function key_by_changing_the_key_is_not_the_template(Collection $rows): Collection // error: MixedReturnTypeCoercion "The declared return type 'C:fn-key_by_changing_the_key_is_not_the_template as Illuminate\Support\Collection<string, App\Models\CollectionGroupingModel>' for key_by_changing_the_key_is_not_the_template is more specific than the inferred return type 'Illuminate\Support\Collection<array-key, App\Models\CollectionGroupingModel>&static'"
{
    return $rows->keyBy('foreign_id'); // error: MixedReturnTypeCoercion "The type 'Illuminate\Support\Collection<array-key, App\Models\CollectionGroupingModel>&static' is more general than the declared return type 'C:fn-key_by_changing_the_key_is_not_the_template as Illuminate\Support\Collection<string, App\Models\CollectionGroupingModel>' for key_by_changing_the_key_is_not_the_template"
}

/** @param Collection<string, CollectionGroupingModel> $c */
function plain_receiver_still_narrows(Collection $c): void
{
    $_keyed = $c->keyBy('foreign_id');
    assertType('Collection<int, CollectionGroupingModel>', $_keyed);
}
?>
