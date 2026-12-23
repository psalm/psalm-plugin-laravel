<?php declare(strict_types=1);

use Illuminate\Support\Collection;

/**
 * `$collection->groupBy->field` and `->keyBy->field` type the outer key like the direct `groupBy('field')` form:
 * Laravel casts bool to int and an int-backed enum to its value, so those keys are `int`. A `string` value is not a
 * provable `string` key (PHP casts numeric-string array keys to int), and unknown values stay `array-key`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/2341
 */

enum HoGroupIntEnum: int
{
    case One = 1;
    case Two = 2;
}

enum HoGroupStringEnum: string
{
    case Draft = 'draft';
    case Live = 'live';
}

final class HoGroupItem
{
    public int $count = 0;
    public bool $active = true;
    public string $name = '';
    public ?int $nullable = null;
    public HoGroupIntEnum $level = HoGroupIntEnum::One;
    public HoGroupStringEnum $status = HoGroupStringEnum::Draft;
    public mixed $anything = null;

    public function level(): HoGroupIntEnum
    {
        return HoGroupIntEnum::One;
    }
}

/** @param Collection<int, HoGroupItem> $items */
function test_group_by_property(Collection $items): void
{
    $_bool = $items->groupBy->active;
                                                                                         

    $_int = $items->groupBy->count; \Psalm\Testing\assertType('Collection<int, Collection<int, HoGroupItem>>', $_bool);
                                                                                        

    $_intEnum = $items->groupBy->level; \Psalm\Testing\assertType('Collection<int, Collection<int, HoGroupItem>>', $_int);
                                                                                            

    $_method = $items->groupBy->level(); \Psalm\Testing\assertType('Collection<int, Collection<int, HoGroupItem>>', $_intEnum);
                                                                                           

    $_string = $items->groupBy->name; \Psalm\Testing\assertType('Collection<int, Collection<int, HoGroupItem>>', $_method);
                                                                                                 

    $_stringEnum = $items->groupBy->status; \Psalm\Testing\assertType('Collection<array-key, Collection<int, HoGroupItem>>', $_string);
                                                                                                     

    $_nullable = $items->groupBy->nullable; \Psalm\Testing\assertType('Collection<array-key, Collection<int, HoGroupItem>>', $_stringEnum);
                                                                                                   

    $_mixed = $items->groupBy->anything; \Psalm\Testing\assertType('Collection<array-key, Collection<int, HoGroupItem>>', $_nullable);
                                                                                                 \Psalm\Testing\assertType('Collection<array-key, Collection<int, HoGroupItem>>', $_mixed);
}

/** @param Collection<int, HoGroupItem> $items */
function test_key_by_property(Collection $items): void
{
    $_bool = $items->keyBy->active;
                                                                        

    $_int = $items->keyBy->count; \Psalm\Testing\assertType('Collection<int, HoGroupItem>', $_bool);
                                                                       

    $_intEnum = $items->keyBy->level; \Psalm\Testing\assertType('Collection<int, HoGroupItem>', $_int);
                                                                           

    $_string = $items->keyBy->name; \Psalm\Testing\assertType('Collection<int, HoGroupItem>', $_intEnum);
                                                                                

    $_mixed = $items->keyBy->anything; \Psalm\Testing\assertType('Collection<array-key, HoGroupItem>', $_string);
                                                                                \Psalm\Testing\assertType('Collection<array-key, HoGroupItem>', $_mixed);
}
