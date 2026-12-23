<?php declare(strict_types=1);

use App\Models\InheritedScopeAliasModel;
use App\Models\OverriddenScopeAliasModel;
use App\Models\PrivateScopeModel;
use App\Models\PrivatizedScopeModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pins #[Scope] VISIBILITY handling: a private #[Scope] is never a usable scope on any
 * supported Laravel (12-13) — 12.59+ and 13.8+ reject it in Model::isScopeMethodWithAttribute,
 * and earlier versions break at runtime anyway (it recurses through __call). So the plugin must
 * not treat it as a scope.
 *
 * Before the dispatch-truth work the plugin's #[Scope] detection was visibility-blind, so a
 * private #[Scope] alone was wrongly resolved as a scope (Builder<Model>). Now it is rejected:
 * a legacy scopeXxx twin wins, and a private #[Scope] with no twin stays unresolved.
 */

/** Private #[Scope] shadowed by a legacy twin: resolves via the legacy scopePublished(). */
function test_private_attribute_scope_falls_through_to_legacy(): void
{
    $_result = PrivateScopeModel::query()->published();
                                                                         \Psalm\Testing\assertType('Builder<PrivateScopeModel>', $_result);
}

/**
 * Private #[Scope] with no legacy twin: not a usable scope, so the call is not resolved by the
 * scope handler and stays mixed (Builder::__call's runtime default), exactly as a nonexistent
 * builder method does.
 */
function test_private_attribute_scope_alone_is_not_a_scope(): void
{
    $_result = PrivateScopeModel::query()->archived();
                                                    \Psalm\Testing\assertType('mixed', $_result);
}

/** A trait scope narrowed to private is also rejected by Laravel's reflection check. */
function test_privatized_trait_scope_is_not_a_scope(): void
{
    $_result = PrivatizedScopeModel::query()->published();
                                                    \Psalm\Testing\assertType('mixed', $_result);
}

function test_protected_alias_of_privatized_scope_is_forwarded(): void
{
    $_builder = PrivatizedScopeModel::query()->visible();
                                                                            
    $_static = PrivatizedScopeModel::visible(); \Psalm\Testing\assertType('Builder<PrivatizedScopeModel>', $_builder);
                                                                            \Psalm\Testing\assertType('Builder<PrivatizedScopeModel>', $_static);
}

function test_overridden_alias_falls_through_to_legacy_scope(): void
{
    $_result = OverriddenScopeAliasModel::query()->visible('admin');
                                                  \Psalm\Testing\assertType('int', $_result);
}

function test_inherited_alias_remains_a_scope(): void
{
    $_result = InheritedScopeAliasModel::query()->visible();
                                                                                \Psalm\Testing\assertType('Builder<InheritedScopeAliasModel>', $_result);
}
?>
