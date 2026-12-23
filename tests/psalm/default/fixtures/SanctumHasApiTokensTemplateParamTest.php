<?php declare(strict_types=1);

namespace Laravel\Sanctum\Contracts {
    interface HasAbilities
    {
    }
}

namespace Laravel\Sanctum {
    use Laravel\Sanctum\Contracts\HasAbilities;

    class PersonalAccessToken implements HasAbilities
    {
    }

    /** @template TToken of HasAbilities = PersonalAccessToken */
    trait HasApiTokens
    {
        /** @return TToken */
        public function currentAccessToken()
        {
            throw new \LogicException();
        }
    }
}

namespace Application {
    use Laravel\Sanctum\Contracts\HasAbilities;
    use Laravel\Sanctum\HasApiTokens;
    use Laravel\Sanctum\PersonalAccessToken;

    final class CustomToken implements HasAbilities
    {
    }

    trait UsesSanctumTokens
    {
        use HasApiTokens;
    }

    trait UsesNestedSanctumTokens
    {
        use UsesSanctumTokens;
    }

    trait UsesCustomSanctumToken
    {
        /** @use HasApiTokens<CustomToken> */
        use HasApiTokens;
    }

    /** @template TUnrelated */
    trait RequiresTemplateArgument
    {
    }

    final class DirectUser
    {
        use HasApiTokens;
    }

    final class WrappedUser
    {
        use UsesSanctumTokens;
    }

    final class NestedWrappedUser
    {
        use UsesNestedSanctumTokens;
    }

    final class ExplicitUser
    {
        use UsesCustomSanctumToken;
    }

    final class BoundaryUser
    {
        use HasApiTokens;
        use RequiresTemplateArgument; // error: MissingTemplateParam "Application\BoundaryUser has missing template params when extending Application\RequiresTemplateArgument, expecting 1"
    }

    $_directToken = (new DirectUser())->currentAccessToken();
                                                                       \Psalm\Testing\assertType('PersonalAccessToken', $_directToken);;

    $_wrappedToken = (new WrappedUser())->currentAccessToken();
                                                                        \Psalm\Testing\assertType('PersonalAccessToken', $_wrappedToken);;

    $_nestedWrappedToken = (new NestedWrappedUser())->currentAccessToken();
                                                                              \Psalm\Testing\assertType('PersonalAccessToken', $_nestedWrappedToken);;

    $_explicitToken = (new ExplicitUser())->currentAccessToken();
                                                                 \Psalm\Testing\assertType('CustomToken', $_explicitToken);;
}
?>
