<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Controllers;

use Illuminate\Container\Attributes\Context;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use IndirectMethodReferencesFixture\Models\Post;
use IndirectMethodReferencesFixture\Models\User;

/** Unread parameters, one per line so that each finding names one (#2682). */
final class ReviewController extends Controller
{
    public function __construct(
        string $unreadConstructorFirst,
        string $unreadConstructorLast,
    ) {}

    public function mixedParameters(
        StoreReview $unreadFormFirst,
        $unreadUntyped,
        ReviewState $unreadEnum,
        int|string $unreadUnion,
        User $unreadModelFirst,
        string $unreadBeforeService,
        ReviewService $unreadService,
        string $unreadBeforeForm,
        StoreReview $unreadFormMiddle,
        Post $unreadModelLast,
    ): void {}

    public function scalars(
        string $unreadScalarFirst,
        string $unreadBeforeOnlyForm,
        StoreReview $unreadFormLast,
    ): void {}

    public function beforeContainer(
        string $unreadBeforeOnlyRequest,
        Request $unreadRequest,
    ): void {}

    public function optionalForm(
        ?StoreReview $unreadOptionalForm = null,
    ): void {}

    public function contextual(
        #[CurrentUser]
        ?User $unreadCurrentUserFirst,
        string $unreadBeforeOnlyCurrentUser,
        #[CurrentUser]
        ?User $unreadCurrentUserLast,
        #[Context('draft')]
        ?StoreReview $unreadAttributeForm,
    ): void {}

    public static function staticReview(
        string $unreadStaticFirst,
        string $unreadStaticLast,
    ): void {}

    private function reviewHelper(
        string $unreadHelperFirst,
        string $unreadHelperLast,
    ): void {}
}

/** No base class: the name is all that tells that this is a controller. */
final class PlainReviewController
{
    public function review(
        string $unreadPlainFirst,
        string $unreadPlainLast,
    ): void {}
}

final class ReviewPresenter
{
    public function present(
        string $unreadPresenterFirst,
        string $unreadPresenterLast,
    ): void {}
}

final class StoreReview extends FormRequest {}

final class ReviewService {}

enum ReviewState: string
{
    case Open = 'open';
}
