<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Auth;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\If_;
use Psalm\LaravelPlugin\Stubs\FacadeMapProvider;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeStatementAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Union;

/**
 * Narrows `user()` to non-null inside the branch a `check()` / `guest()` condition guards, for the
 * SAME guard: `auth('member')->check() ? auth('member')->user()->name : ''`,
 * `check() && foo(user())`, `guest() || user()->isAdmin()`, and the compiled Blade
 * `@auth('member')` / `@guest('member') ... @else` blocks (`if (auth()->guard('member')->check())`).
 *
 * Psalm cannot express "this call being true makes that call non-null" (an `@psalm-assert-if-true`
 * on `$this->user()` is ignored, and a plain method call has no variable id to narrow), so the
 * condition is read here instead: before Psalm analyzes the `if` / ternary / `&&` / `||`, the
 * `user()` calls of the guarded branch are tagged with the guards the condition proved, and
 * {@see GuardHandler} / {@see AuthMethodHandler} drop `null` from the type of a tagged call whose
 * resolved guard matches. The tag lives on the AST, so it cannot leak past the branch.
 *
 * Deliberately not narrowed: a guard Psalm cannot resolve to a name, a `user()` after an early
 * `return` on `guest()` (needs flow analysis), a `user()` inside a closure, and any `user()` after
 * a call that can log a user in or out (see {@see AuthenticatedUserMarker}).
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1875
 */
final class AuthenticatedUserScopeHandler implements BeforeExpressionAnalysisInterface, BeforeStatementAnalysisInterface
{
    /** Node attribute: `list<string>` of guard names a surrounding condition proved authenticated. */
    public const GUARDS_ATTRIBUTE = 'laravel_authenticated_guards';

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

        // Each later branch runs only when every earlier condition was false.
        $guardsWhenEarlierFalse = self::guardsProvenBy($stmt->cond, false, $source);

        foreach ($stmt->elseifs as $elseif) {
            AuthenticatedUserMarker::mark($elseif->cond, $guardsWhenEarlierFalse);
            AuthenticatedUserMarker::mark(
                $elseif->stmts,
                [...$guardsWhenEarlierFalse, ...self::guardsProvenBy($elseif->cond, true, $source)],
            );
            $guardsWhenEarlierFalse = [
                ...$guardsWhenEarlierFalse,
                ...self::guardsProvenBy($elseif->cond, false, $source),
            ];
        }

        if ($stmt->else instanceof \PhpParser\Node\Stmt\Else_) {
            AuthenticatedUserMarker::mark($stmt->else->stmts, $guardsWhenEarlierFalse);
        }

        return null;
    }

    /** @inheritDoc */
    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        if ($expr instanceof Ternary) {
            if (!$expr->if instanceof \PhpParser\Node\Expr) {
                return null; // `$a ?: $b` has no branch that runs only when the condition held
            }

            $source = $event->getStatementsSource();
            AuthenticatedUserMarker::mark($expr->if, self::guardsProvenBy($expr->cond, true, $source));
            AuthenticatedUserMarker::mark($expr->else, self::guardsProvenBy($expr->cond, false, $source));

            return null;
        }

        if ($expr instanceof BooleanAnd || $expr instanceof LogicalAnd) {
            AuthenticatedUserMarker::mark($expr->right, self::guardsProvenBy($expr->left, true, $event->getStatementsSource()));

            return null;
        }

        if ($expr instanceof BooleanOr || $expr instanceof LogicalOr) {
            AuthenticatedUserMarker::mark($expr->right, self::guardsProvenBy($expr->left, false, $event->getStatementsSource()));
        }

        return null;
    }

    /**
     * Drops `null` from the type of a `user()` call a condition proved authenticated for `$guard`.
     */
    public static function withoutNullWhenAuthenticated(Union $type, Expr $userCall, string $guard): Union
    {
        /** @var list<string> $guards */
        $guards = $userCall->getAttribute(self::GUARDS_ATTRIBUTE, []);
        if (!\in_array($guard, $guards, true)) {
            return $type;
        }

        $builder = $type->getBuilder();
        $builder->removeType('null');

        return $builder->freeze();
    }

    /**
     * The guards whose `user()` is non-null when `$cond` evaluates to `$outcome`.
     *
     * @return list<string>
     */
    private static function guardsProvenBy(Expr $cond, bool $outcome, StatementsSource $source): array
    {
        if ($cond instanceof BooleanNot) {
            return self::guardsProvenBy($cond->expr, !$outcome, $source);
        }

        if ($cond instanceof BooleanAnd || $cond instanceof LogicalAnd) {
            return $outcome
                ? [...self::guardsProvenBy($cond->left, true, $source), ...self::guardsProvenBy($cond->right, true, $source)]
                : [];
        }

        if ($cond instanceof BooleanOr || $cond instanceof LogicalOr) {
            return $outcome
                ? []
                : [...self::guardsProvenBy($cond->left, false, $source), ...self::guardsProvenBy($cond->right, false, $source)];
        }

        if (!$cond instanceof MethodCall && !$cond instanceof StaticCall) {
            return [];
        }

        if (!$cond->name instanceof Identifier || $cond->isFirstClassCallable() || $cond->getArgs() !== []) {
            return [];
        }

        $method = $cond->name->toLowerString();

        // check() answers true for an authenticated user, guest() answers true for none.
        if (($method !== 'check' || !$outcome) && ($method !== 'guest' || $outcome)) {
            return [];
        }

        $guard = $cond instanceof MethodCall
            ? GuardHandler::findGuardNameInCallChain($cond, $source)
            : self::defaultGuardOfAuthFacade($cond);

        return \is_string($guard) ? [$guard] : [];
    }

    /** `Auth::check()` / `Auth::guest()` ask the default guard. */
    private static function defaultGuardOfAuthFacade(StaticCall $call): ?string
    {
        if (!$call->class instanceof Name) {
            return null;
        }

        /** @var string|null $resolved */
        $resolved = $call->class->getAttribute('resolvedName');
        $resolved = \strtolower($resolved ?? $call->class->toString());

        $facades = [
            \strtolower(\Illuminate\Support\Facades\Auth::class),
            ...\array_map(static fn(string $facade): string => \strtolower($facade), FacadeMapProvider::getFacadeClasses(\Illuminate\Auth\AuthManager::class)),
        ];

        return \in_array($resolved, $facades, true) ? AuthConfigAnalyzer::instance()->getDefaultGuard() : null;
    }
}
