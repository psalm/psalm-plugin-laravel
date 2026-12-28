<?php declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Admin;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use function Psalm\Testing\assertType;

/** Laravel Nova's NovaRequest shape: inherits the parent's `mixed` docblock and forwards the guard. */
class NovaLikeRequest extends FormRequest
{
    /** {@inheritDoc} */
    #[\Override]
    public function user($guard = null)
    {
        $guard ??= 'web';

        return parent::user($guard);
    }
}

/** Registers itself: its `user()` still resolves to the parent's untyped override. */
final class NovaLikeChildRequest extends NovaLikeRequest
{
}

/** The app's explicit return type wins over the guard's provider model. */
final class AdminRequest extends FormRequest
{
    #[\Override]
    public function user($guard = null): ?Admin
    {
        return Admin::query()->first();
    }
}

trait AdminUserAlias
{
    /** @param string|null $guard */
    public function currentUser($guard = null): ?Admin
    {
        return Admin::query()->first();
    }
}

/** An aliased trait method keeps its original name in storage; its declared type still wins. */
final class AliasedAdminRequest extends FormRequest
{
    use AdminUserAlias {
        currentUser as user;
    }
}

trait DocAdminUserAlias
{
    /**
     * @param string|null $guard
     * @return Admin|null
     */
    public function documentedUser($guard = null)
    {
        return Admin::query()->first();
    }
}

/** The parent's alias is typed in its docblock only, which documents the child's untyped alias. */
class ParentAliasRequest extends FormRequest
{
    use DocAdminUserAlias {
        documentedUser as user;
    }
}

trait UntypedUserAlias
{
    /**
     * @param string|null $guard
     * @psalm-suppress MissingReturnType
     */
    public function other($guard = null)
    {
        return parent::user($guard);
    }
}

final class ChildAliasRequest extends ParentAliasRequest
{
    use UntypedUserAlias {
        other as user;
    }
}

/** Documents `user()` in a docblock only; a child's `: mixed` signature stays documented by it. */
class DocAdminParentRequest extends FormRequest
{
    /**
     * @param string|null $guard
     * @return Admin|null
     */
    #[\Override]
    public function user($guard = null)
    {
        return Admin::query()->first();
    }
}

final class MixedChildOfDocAdminRequest extends DocAdminParentRequest
{
    #[\Override]
    public function user($guard = null): mixed
    {
        return parent::user($guard);
    }
}

final class PlainFormRequest extends FormRequest
{
}

trait ForwardsUserGuard
{
    /**
     * @param string|null $guard
     * @return mixed
     */
    public function user($guard = null)
    {
        return parent::user($guard);
    }
}

/** A trait-imported override is dispatched under the trait, so registration targets the using class. */
class TraitOverrideRequest extends FormRequest
{
    use ForwardsUserGuard;
}

final class TraitOverrideChildRequest extends TraitOverrideRequest
{
}

/** A `: mixed` signature is documented by `Request::user()`'s `mixed`, so the guard still narrows. */
final class MixedSignatureRequest extends FormRequest
{
    #[\Override]
    public function user($guard = null): mixed
    {
        return parent::user($guard);
    }
}

function overrideWithExplicitGuard(
    NovaLikeRequest $request,
    NovaLikeChildRequest $child,
    TraitOverrideRequest $traitRequest,
    TraitOverrideChildRequest $traitChild,
    MixedSignatureRequest $mixedSignature,
): void {
    $_web = $request->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_web);

    $_identifierName = $request->user('web')?->getAuthIdentifierName();
    assertType('string|null', $_identifierName);

    $_childApi = $child->user('api');
    assertType('\Illuminate\Foundation\Auth\User|null', $_childApi);

    $_traitWeb = $traitRequest->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_traitWeb);

    $_traitChildWeb = $traitChild->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_traitChildWeb);

    $_traitNoArg = $traitRequest->user();
    assertType('mixed', $_traitNoArg);

    $_mixedSignatureWeb = $mixedSignature->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_mixedSignatureWeb);
}

/** The override may pick its own default guard (Nova reads `nova.guard`), so no-arg and null decline. */
function overrideDeclines(NovaLikeRequest $request, string $dynamicGuard): void
{
    $_noArg = $request->user();
    assertType('mixed', $_noArg);

    $_null = $request->user(null);
    assertType('mixed', $_null);

    $_dynamic = $request->user($dynamicGuard);
    assertType('mixed', $_dynamic);

    $_unknown = $request->user('nonexistent-guard');
    assertType('mixed', $_unknown);
}

function overrideWithDeclaredReturnType(
    AdminRequest $request,
    AliasedAdminRequest $aliased,
    ChildAliasRequest $childAlias,
    DocAdminParentRequest $docParent,
    MixedChildOfDocAdminRequest $mixedChild,
): void {
    $_admin = $request->user('web');
    assertType('Admin|null', $_admin);

    $_aliasedWeb = $aliased->user('web');
    assertType('Admin|null', $_aliasedWeb);

    $_childAliasWeb = $childAlias->user('web');
    assertType('Admin|null', $_childAliasWeb);

    $_docParentWeb = $docParent->user('web');
    assertType('Admin|null', $_docParentWeb);

    $_mixedChildWeb = $mixedChild->user('web');
    assertType('Admin|null', $_mixedChildWeb);
}

function requestWithoutOverride(Request $request, PlainFormRequest $formRequest): void
{
    $_requestDefault = $request->user();
    assertType('\Illuminate\Foundation\Auth\User|null', $_requestDefault);

    $_requestWeb = $request->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_requestWeb);

    $_formRequestDefault = $formRequest->user();
    assertType('\Illuminate\Foundation\Auth\User|null', $_formRequestDefault);

    $_formRequestWeb = $formRequest->user('web');
    assertType('\Illuminate\Foundation\Auth\User|null', $_formRequestWeb);
}
?>
