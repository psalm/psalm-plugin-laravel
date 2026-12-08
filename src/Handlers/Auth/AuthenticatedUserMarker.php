<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Auth;

use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Tags every `user()` call of one guarded branch with the guards a condition proved authenticated.
 *
 * Walks in source order and stops at the first call that can change who is logged in, so a
 * `user()` read after it keeps its `null`. Nested functions and classes are not entered: a
 * closure can run after a logout, so what its body reads is not what the branch proved.
 *
 * @internal
 */
final class AuthenticatedUserMarker extends NodeVisitorAbstract
{
    /** Methods that log a user in or out, or swap the guard the default `auth()` resolves to. */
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
        'shoulduse' => true,
    ];

    /** @param non-empty-list<string> $guards */
    private function __construct(private readonly array $guards) {}

    /**
     * @param Node|list<Node> $branch
     * @param list<string> $guards
     */
    public static function mark(Node|array $branch, array $guards): void
    {
        if ($guards === []) {
            return;
        }

        (new NodeTraverser(new self($guards)))->traverse(\is_array($branch) ? $branch : [$branch]);
    }

    #[\Override]
    public function enterNode(Node $node): ?int
    {
        if ($node instanceof FunctionLike || $node instanceof ClassLike) {
            return NodeVisitor::DONT_TRAVERSE_CHILDREN;
        }

        if (
            !$node instanceof MethodCall && !$node instanceof NullsafeMethodCall && !$node instanceof StaticCall
            || !$node->name instanceof Identifier
        ) {
            return null;
        }

        $method = $node->name->toLowerString();

        if (isset(self::SESSION_CHANGING_METHODS[$method])) {
            return NodeVisitor::STOP_TRAVERSAL;
        }

        if ($method === 'user' && !$node instanceof NullsafeMethodCall && !$node->isFirstClassCallable() && $node->getArgs() === []) {
            /** @var list<string> $known */
            $known = $node->getAttribute(AuthenticatedUserScopeHandler::GUARDS_ATTRIBUTE, []);
            $node->setAttribute(
                AuthenticatedUserScopeHandler::GUARDS_ATTRIBUTE,
                \array_values(\array_unique([...$known, ...$this->guards])),
            );
        }

        return null;
    }
}
