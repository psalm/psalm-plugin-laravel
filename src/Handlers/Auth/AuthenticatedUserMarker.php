<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Auth;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Tags every `user()` call of one guarded branch with the guards a condition proved authenticated.
 *
 * Walks in evaluation order and stops after the first call that can change who is logged in, so a `user()`
 * read after it keeps its `null` (a read in that call's own arguments happens before it and is tagged).
 * Loops, nested functions and classes are not entered: a loop body runs again after its own logout, and a
 * closure can run after one.
 *
 * @internal
 */
final class AuthenticatedUserMarker extends NodeVisitorAbstract
{
    /** Methods that log a user in or out, or switch the guard the default `auth()` resolves to. */
    private const SESSION_CHANGING_METHODS = [
        'login' => true,
        'loginusingid' => true,
        'once' => true,
        'onceusingid' => true,
        'attempt' => true,
        'attemptwhen' => true,
        'logout' => true,
        'logoutcurrentdevice' => true,
        'logoutotherdevices' => true,
        'setuser' => true,
        'forgetuser' => true,
        'forgetguards' => true,
        'shoulduse' => true,
        'setdefaultdriver' => true,
    ];

    /** @param non-empty-array<string, true> $guards */
    private function __construct(private readonly array $guards) {}

    /**
     * @param Node|list<Node> $branch
     * @param array<string, true> $guards
     */
    public static function mark(Node|array $branch, array $guards): void
    {
        if ($guards === []) {
            return;
        }

        (new NodeTraverser(new self($guards)))->traverse(\is_array($branch) ? $branch : [$branch]);
    }

    /** Whether evaluating `$node` can change who is logged in. */
    public static function changesSession(Node $node): bool
    {
        return (new NodeFinder())->findFirst($node, self::isSessionChange(...)) instanceof Node;
    }

    /** @psalm-pure */
    #[\Override]
    public function enterNode(Node $node): ?int
    {
        return $node instanceof FunctionLike
            || $node instanceof ClassLike
            || $node instanceof For_
            || $node instanceof Foreach_
            || $node instanceof While_
            || $node instanceof Do_
            ? NodeVisitor::DONT_TRAVERSE_CHILDREN
            : null;
    }

    #[\Override]
    public function leaveNode(Node $node): ?int
    {
        if (self::isSessionChange($node)) {
            return NodeVisitor::STOP_TRAVERSAL;
        }

        if (
            ($node instanceof MethodCall || $node instanceof StaticCall)
            && $node->name instanceof Identifier
            && $node->name->toLowerString() === 'user'
            && $node->getRawArgs() === []
        ) {
            /** @var array<string, true> $known */
            $known = $node->getAttribute(AuthenticatedUserScopeHandler::GUARDS_ATTRIBUTE, []);
            $node->setAttribute(AuthenticatedUserScopeHandler::GUARDS_ATTRIBUTE, $known + $this->guards);
        }

        return null;
    }

    private static function isSessionChange(Node $node): bool
    {
        // An immediately invoked closure runs a body the walk does not enter.
        if ($node instanceof FuncCall) {
            return $node->name instanceof Closure || $node->name instanceof ArrowFunction;
        }

        return ($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
            && $node->name instanceof Identifier
            && !$node->isFirstClassCallable()
            && isset(self::SESSION_CHANGING_METHODS[$node->name->toLowerString()]);
    }
}
