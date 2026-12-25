<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Auth;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\If_;
use Psalm\LaravelPlugin\Handlers\Auth\Concerns\ExtractsGuardNameFromCallLike;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeStatementAnalysisEvent;
use Psalm\StatementsSource;

/**
 * Narrows `user()` to non-null inside the `if` / `elseif` / `else` branch, the ternary branch or the right operand
 * of `&&` / `||` that a `check()` or `guest()` of the SAME guard proves authenticated. The Blade `@auth('member')`,
 * `@elseauth` and `@guest('member') ... @else` blocks compile to such an `if` (`if (auth()->guard('member')->check())`).
 *
 * Psalm cannot link a `check()` answer to a later `user()` call: the helper, `guard()` and facade calls are
 * different receivers, so a memoized method result on one of them says nothing about the others. Before Psalm
 * analyzes the `if` or the expression, the `user()` calls of each proven branch are tagged with the guards the
 * conditions proved, and {@see GuardHandler} / {@see AuthMethodHandler} drop `null` from a tagged call of the same
 * guard. The tag lives on the AST of the branch, so it cannot leak past it.
 *
 * Guard identity is syntactic: an explicit name (`auth('member')`, `auth()->guard('member')`,
 * `Auth::guard('member')`) or the current default (`auth()`, `auth()->guard()`, `Auth::check()`). The two
 * never match each other, because the default can be switched at runtime (`Auth::shouldUse()`).
 *
 * Not narrowed: a `user()` after an early `return` on `guest()`, a `user()` inside a loop, closure or nested
 * function that the proof is outside of, and any `user()` after a call that can change who is logged in
 * (see {@see AuthenticatedUserMarker}). Nor the right operand of an `&&` that is a `while` / `do` condition: Psalm
 * splits it and analyzes the operands one by one, so no hook sees the `&&`.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1875
 */
final class AuthenticatedUserScopeHandler implements BeforeExpressionAnalysisInterface, BeforeStatementAnalysisInterface
{
    use ExtractsGuardNameFromCallLike;

    /** Node attribute on a `user()` call: `array<string, true>` keyed by the guards a surrounding condition proved. */
    public const GUARDS_ATTRIBUTE = 'laravel_authenticated_guards';

    /** Guard key of the current default guard; a literal `''` guard name resolves to it at runtime too. */
    private const DEFAULT_GUARD = '';

    /** @inheritDoc */
    #[\Override]
    public static function beforeStatementAnalysis(BeforeStatementAnalysisEvent $event): ?bool
    {
        $stmt = $event->getStmt();
        if (!$stmt instanceof If_) {
            return null;
        }

        $source = $event->getStatementsSource();

        AuthenticatedUserMarker::mark($stmt->stmts, self::guardsProvenBy($stmt->cond, true, $source));

        if ($stmt->elseifs === [] && !$stmt->else instanceof Else_) {
            return null;
        }

        // Each later branch runs only when every earlier condition was false.
        $provenWhenEarlierFalse = self::guardsProvenBy($stmt->cond, false, $source);

        foreach ($stmt->elseifs as $elseif) {
            if ($provenWhenEarlierFalse !== [] && AuthenticatedUserMarker::changesSession($elseif->cond)) {
                $provenWhenEarlierFalse = [];
            }

            AuthenticatedUserMarker::mark($elseif->cond, $provenWhenEarlierFalse);
            AuthenticatedUserMarker::mark($elseif->stmts, $provenWhenEarlierFalse + self::guardsProvenBy($elseif->cond, true, $source));
            $provenWhenEarlierFalse += self::guardsProvenBy($elseif->cond, false, $source);
        }

        if ($stmt->else instanceof Else_) {
            AuthenticatedUserMarker::mark($stmt->else->stmts, $provenWhenEarlierFalse);
        }

        return null;
    }

    /** @inheritDoc */
    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        if ($expr instanceof Ternary) {
            $source = $event->getStatementsSource();

            if ($expr->if instanceof Expr) {
                AuthenticatedUserMarker::mark($expr->if, self::guardsProvenBy($expr->cond, true, $source));
            }

            AuthenticatedUserMarker::mark($expr->else, self::guardsProvenBy($expr->cond, false, $source));
        } elseif ($expr instanceof BooleanAnd || $expr instanceof LogicalAnd) {
            AuthenticatedUserMarker::mark($expr->right, self::guardsProvenBy($expr->left, true, $event->getStatementsSource()));
        } elseif ($expr instanceof BooleanOr || $expr instanceof LogicalOr) {
            AuthenticatedUserMarker::mark($expr->right, self::guardsProvenBy($expr->left, false, $event->getStatementsSource()));
        }

        return null;
    }

    /**
     * Whether a condition around `$userCall` proved its guard authenticated.
     */
    public static function isAuthenticated(MethodCall|StaticCall $userCall, StatementsSource $source): bool
    {
        $guards = $userCall->getAttribute(self::GUARDS_ATTRIBUTE);
        if (!\is_array($guards)) {
            return false;
        }

        $guard = self::guardKey($userCall, $source);

        return $guard !== null && isset($guards[$guard]);
    }

    /**
     * The guards whose `user()` is non-null when `$cond` evaluates to `$outcome`.
     *
     * @return array<string, true>
     */
    private static function guardsProvenBy(Expr $cond, bool $outcome, StatementsSource $source): array
    {
        $guards = self::guardsAnsweredBy($cond, $outcome, $source);

        // A condition that logs a user in or out answers for the session before that call, not after it.
        return $guards !== [] && AuthenticatedUserMarker::changesSession($cond) ? [] : $guards;
    }

    /** @return array<string, true> */
    private static function guardsAnsweredBy(Expr $cond, bool $outcome, StatementsSource $source): array
    {
        if ($cond instanceof BooleanNot) {
            return self::guardsAnsweredBy($cond->expr, !$outcome, $source);
        }

        if ($cond instanceof BooleanAnd || $cond instanceof LogicalAnd) {
            return $outcome
                ? self::guardsAnsweredBy($cond->left, true, $source) + self::guardsAnsweredBy($cond->right, true, $source)
                : [];
        }

        if ($cond instanceof BooleanOr || $cond instanceof LogicalOr) {
            return $outcome
                ? []
                : self::guardsAnsweredBy($cond->left, false, $source) + self::guardsAnsweredBy($cond->right, false, $source);
        }

        if (
            !$cond instanceof MethodCall && !$cond instanceof StaticCall
            || !$cond->name instanceof Identifier
            || $cond->isFirstClassCallable()
            || $cond->getArgs() !== []
        ) {
            return [];
        }

        // check() answers true for an authenticated user, guest() answers true for none.
        $method = $cond->name->toLowerString();
        if (($method !== 'check' || !$outcome) && ($method !== 'guest' || $outcome)) {
            return [];
        }

        $guard = self::guardKey($cond, $source);

        return $guard === null ? [] : [$guard => true];
    }

    /**
     * The guard a `check()` / `guest()` / `user()` call asks, or null when its receiver is not Laravel's auth:
     * `auth('g')->x()`, `auth()->guard('g')->x()`, `Auth::guard('g')->x()` name a guard; `auth()->x()`,
     * `auth()->guard()->x()` and `Auth::x()` ask the current default.
     */
    private static function guardKey(MethodCall|StaticCall $call, StatementsSource $source): ?string
    {
        if ($call instanceof StaticCall) {
            return self::isAuthFacade($call->class) ? self::DEFAULT_GUARD : null;
        }

        $receiver = $call->var;

        if ($receiver instanceof FuncCall) {
            return self::isAuthHelper($receiver) ? self::guardArgument($receiver, $source) : null;
        }

        if (
            !$receiver instanceof MethodCall && !$receiver instanceof StaticCall
            || !$receiver->name instanceof Identifier
            || $receiver->name->toLowerString() !== 'guard'
            || $receiver->isFirstClassCallable()
        ) {
            return null;
        }

        $isAuthManager = $receiver instanceof StaticCall
            ? self::isAuthFacade($receiver->class)
            : $receiver->var instanceof FuncCall && self::isAuthHelper($receiver->var) && $receiver->var->getArgs() === [];

        return $isAuthManager ? self::guardArgument($receiver, $source) : null;
    }

    private static function guardArgument(CallLike $call, StatementsSource $source): ?string
    {
        return $call->isFirstClassCallable() ? null : self::getGuardNameFromFirstArgument($call, self::DEFAULT_GUARD, $source);
    }

    private static function isAuthHelper(FuncCall $call): bool
    {
        return $call->name instanceof Name && $call->name->toLowerString() === 'auth' && !$call->isFirstClassCallable();
    }

    private static function isAuthFacade(Expr|Name $class): bool
    {
        if (!$class instanceof Name) {
            return false;
        }

        /** @var string|null $resolved */
        $resolved = $class->getAttribute('resolvedName');
        $resolved ??= $class->toString();

        if (\strcasecmp($resolved, \Illuminate\Support\Facades\Auth::class) === 0) {
            return true;
        }

        foreach (FacadeMapProvider::getFacadeClasses(\Illuminate\Auth\AuthManager::class) as $alias) {
            if (\strcasecmp($resolved, $alias) === 0) {
                return true;
            }
        }

        return false;
    }
}
