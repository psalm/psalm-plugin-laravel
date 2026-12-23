<?php declare(strict_types=1);

use App\Models\ProtectedizedScopeChild;
use App\Models\ProtectedizedScopeModel;
use App\Models\PublicizedScopeModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * `use HasFlaggedScope { active as public; }` makes the trait's protected #[Scope] accessible, so a static
 * call is not forwarded to __callStatic: PHP throws "Non-static method cannot be called statically".
 */
function static_call_of_a_publicized_trait_scope(): void
{
    $_result = PublicizedScopeModel::active(); // error: AssignmentToVoid "Cannot assign $_result to type void", InvalidStaticInvocation "Method App\Models\Concerns\HasFlaggedScope::active is not static, but is called statically", TooFewArguments "Too few arguments for App\Models\PublicizedScopeModel::active - expecting query to be passed"
}

/**
 * The reverse: `use HasPublicScope { published as protected; }` narrows a PUBLIC trait scope, so PHP forwards the
 * outside call to `__callStatic` for both the composing model and a child.
 */
function static_call_of_a_protectedized_trait_scope(): void
{
    $_model = ProtectedizedScopeModel::published();
                                                                             
    $_child = ProtectedizedScopeChild::published(); \Psalm\Testing\assertType('Builder<ProtectedizedScopeModel>', $_model);
                                                                              \Psalm\Testing\assertType('Builder<ProtectedizedScopeChild>', $_child);
}

class UnrelatedCaller
{
    public function callProtectedizedScope(ProtectedizedScopeModel $model): void
    {
        $_result = $model->published();
                                                                                   \Psalm\Testing\assertType('Builder<ProtectedizedScopeModel>', $_result);
    }
}

function call_protectedized_scope_from_the_hierarchy(): void
{
    new class extends ProtectedizedScopeModel {
        public function callProtectedizedScope(ProtectedizedScopeModel $model, ProtectedizedScopeChild $child): void
        {
            $query = ProtectedizedScopeModel::query();
            $model->published($query);
            $child->published($query);
        }
    };
}
?>
