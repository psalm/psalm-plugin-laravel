<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Rules;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use PhpParser\Node;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\MethodAnalyzer;
use Psalm\IssueBuffer;
use Psalm\LaravelPlugin\Handlers\Validation\ValidationRuleAnalyzer;
use Psalm\LaravelPlugin\Handlers\Validation\ValidatorMakeTaintHandler;
use Psalm\LaravelPlugin\Internal\Arg;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Issues\UnexpectedValidationRuleParameter;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterStatementAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TNamedObject;

/** Reports {@see UnexpectedValidationRuleParameter} at the string literals of a literal rule array (#2745). */
final class UnexpectedValidationRuleParameterHandler implements AfterExpressionAnalysisInterface, AfterStatementAnalysisInterface
{
    /** Not `prohibited` (expands `*` in its parameters) and not `list` (`list:x` changes the validated data). */
    private const RULES_WITHOUT_PARAMETERS = [
        'accepted', 'active_url', 'ascii', 'bail', 'date', 'declined', 'exclude', 'file', 'filled', 'hex_color', 'ip', 'ipv4',
        'ipv6', 'json', 'lowercase', 'mac_address', 'missing', 'nullable', 'present', 'required', 'sometimes', 'string', 'ulid',
        'uppercase',
    ];

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $source = $event->getStatementsSource();

        if (ValidatorMakeTaintHandler::makesAValidator($source, $expr)) {
            self::checkRules(Arg::byNameOrPosition(\array_values($expr->getArgs()), 1, 'rules')?->value, $source);
        } elseif ($expr instanceof Node\Expr\MethodCall && !$expr->isFirstClassCallable()) {
            $position = self::rulesPosition($expr, $source, $event->getCodebase());
            $rules = $position === null ? null : Arg::byNameOrPosition(\array_values($expr->getArgs()), $position, 'rules');
            self::checkRules($rules?->value, $source);
        }

        return null;
    }

    /** Per `return`, so a suppression above it applies. The context's `self` is the using class of a trait's `rules()`. */
    #[\Override]
    public static function afterStatementAnalysis(AfterStatementAnalysisEvent $event): ?bool
    {
        $stmt = $event->getStmt();
        $source = $event->getStatementsSource();

        if (
            $stmt instanceof Node\Stmt\Return_
            // a closure inside `rules()` has a ClosureAnalyzer here
            && ($function = $source->getSource()) instanceof MethodAnalyzer
            && \strtolower((string) $function->getMethodName()) === 'rules'
            && ClassLineage::isA($event->getCodebase(), $event->getContext()->self ?? '', FormRequest::class)
        ) {
            self::checkRules($stmt->expr, $source);
        }

        return null;
    }

    /** Null unless the call runs Laravel's own method: a class may declare another `validate()`. */
    private static function rulesPosition(Node\Expr\MethodCall $call, StatementsSource $source, Codebase $codebase): ?int
    {
        $isValidate = $call->name instanceof Node\Identifier && $call->name->toLowerString() === 'validate';
        $type = $isValidate ? $source->getNodeTypeProvider()->getType($call->var) : null;
        $receiver = $type?->isSingleAtomic() ? $type->getSingleAtomic() : null;

        if (!$receiver instanceof TNamedObject) {
            return null;
        }

        $declaring = ClassLineage::storage($codebase, $receiver->value)->declaring_method_ids['validate'] ?? null;

        // a controller takes the request first; on the request itself the method is a macro, so nothing declares it
        return match ($declaring?->fq_class_name) {
            ValidatesRequests::class => 1,
            null => ClassLineage::isA($codebase, $receiver->value, Request::class) ? 0 : null,
            default => null,
        };
    }

    private static function checkRules(?Node\Expr $rules, StatementsSource $source): void
    {
        foreach ($rules instanceof Node\Expr\Array_ ? $rules->items : [] as $item) {
            // in the array form of a field's rules, `|` is not a separator
            $list = $item->value instanceof Node\Expr\Array_ && !$item->unpack ? $item->value->items : null;

            foreach ($list ?? [$item] as $rule) {
                if ($rule->value instanceof Node\Scalar\String_) {
                    self::checkLiteral($rule->value, $list === null, $source);
                }
            }
        }
    }

    private static function checkLiteral(Node\Scalar\String_ $literal, bool $piped, StatementsSource $source): void
    {
        foreach ($piped ? \explode('|', $literal->value) : [$literal->value] as $rule) {
            [$name, $parameters] = ValidationRuleAnalyzer::splitRule($rule);
            $name = \trim($name);

            if ($name === 'regex' || $name === 'not_regex') {
                return; // the rest may be a part of the pattern
            }

            if (($parameters ?? '') !== '' && \in_array($name, self::RULES_WITHOUT_PARAMETERS, true)) {
                $message = "The built-in validation rule '{$name}' takes no parameters: its check ignores '{$parameters}'";
                $issue = new UnexpectedValidationRuleParameter($message, new CodeLocation($source, $literal));
                IssueBuffer::accepts($issue, $source->getSuppressedIssues());
            }
        }
    }
}
