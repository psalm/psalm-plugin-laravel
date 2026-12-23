<?php declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Contains;
use Illuminate\Validation\Rules\DoesntContain;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Rules\NotIn;

/**
 * Issue #798: Rule::in() and siblings emitted TooManyArguments on variadic
 * calls because Laravel reads args via func_get_args() inside the body.
 *
 * Covers array, single string, variadic string, Arrayable, and UnitEnum forms.
 */

enum SortOrder: string
{
    case Asc = 'asc';
    case Desc = 'desc';
}

function test_rule_in_with_array(Arrayable $arrayable): void
{
    $_array = Rule::in(['asc', 'desc']);
                                               

    $_single = Rule::in('asc'); \Psalm\Testing\assertType('In', $_array);
                                                

    $_variadic = Rule::in('asc', 'desc', 'rand'); \Psalm\Testing\assertType('In', $_single);
                                                  

    $_arrayable = Rule::in($arrayable); \Psalm\Testing\assertType('In', $_variadic);
                                                   

    $_enum = Rule::in(SortOrder::Asc); \Psalm\Testing\assertType('In', $_arrayable);
                                               \Psalm\Testing\assertType('In', $_enum);
}

function test_rule_not_in(Arrayable $arrayable): void
{
    $_array = Rule::notIn(['banned', 'blocked']);
                                                  

    $_single = Rule::notIn('banned'); \Psalm\Testing\assertType('NotIn', $_array);
                                                   

    $_variadic = Rule::notIn('banned', 'blocked', 'removed'); \Psalm\Testing\assertType('NotIn', $_single);
                                                     

    $_arrayable = Rule::notIn($arrayable); \Psalm\Testing\assertType('NotIn', $_variadic);
                                                       \Psalm\Testing\assertType('NotIn', $_arrayable);
}

function test_rule_contains_variadic(): void
{
    $_array = Rule::contains(['foo', 'bar']);
                                                     

    $_variadic = Rule::contains('foo', 'bar', 'baz'); \Psalm\Testing\assertType('Contains', $_array);
                                                         \Psalm\Testing\assertType('Contains', $_variadic);
}

function test_rule_doesnt_contain_variadic(): void
{
    $_array = Rule::doesntContain(['foo', 'bar']);
                                                          

    $_variadic = Rule::doesntContain('foo', 'bar', 'baz'); \Psalm\Testing\assertType('DoesntContain', $_array);
                                                              \Psalm\Testing\assertType('DoesntContain', $_variadic);
}
?>
