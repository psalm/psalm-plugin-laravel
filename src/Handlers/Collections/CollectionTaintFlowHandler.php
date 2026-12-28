<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\FunctionLikeAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\ExpressionIdentifier;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Type\TaintKind;

/**
 * Taint of the items of a collection reaches what its common methods return and what their callbacks get (#2107).
 *
 * Sets on the storage of the vendor methods what `@psalm-taint-specialize` and `@psalm-flow` set. Stubs would have to
 * copy the Laravel types of every method, on each class that declares it.
 *
 * Secrets do not pass: a secret in one item would be reported at each closure that gets an item (TaintedStackTrace).
 *
 * Accepted gaps, pinned in CollectionTaintFlowKnownLimitation.phpt:
 *  - `get('b')` and `pluck('b')` do not tell literal keys apart, and a callback gets the items as every parameter.
 *  - Methods that are not in FLOWS, and callbacks that only test or compare items (`filter()`, `sortBy()`).
 *  - Writes into a collection held in a variable (#2617).
 */
final class CollectionTaintFlowHandler implements AfterCodebasePopulatedInterface, AfterMethodCallAnalysisInterface
{
    /** The class-likes that declare the methods. */
    private const CLASSES = [
        'illuminate\support\traits\enumeratesvalues',
        'illuminate\support\enumerable',
        'illuminate\support\collection',
        'illuminate\support\lazycollection',
        'illuminate\database\eloquent\collection',
    ];

    private const SECRETS = TaintKind::USER_SECRET | TaintKind::SYSTEM_SECRET | TaintKind::SECRET_KEY;

    /** Every item stays under its key. */
    private const KEPT = '=';

    private const ITEM = 'arrayvalue-fetch';

    private const WRAPPED = 'arrayvalue-assignment';

    /** The items get other keys. */
    private const REKEYED = self::ITEM . '+' . self::WRAPPED;

    /** Method => path of the items into the result. */
    private const RESULT_FLOWS = [
        'all' => self::KEPT, 'toarray' => self::KEPT, 'tojson' => self::KEPT,
        'filter' => self::KEPT, 'reject' => self::KEPT, 'where' => self::KEPT, 'wherein' => self::KEPT,
        'unique' => self::KEPT, 'only' => self::KEPT, 'take' => self::KEPT,
        'sort' => self::KEPT, 'sortby' => self::KEPT, 'sortbydesc' => self::KEPT,
        'merge' => self::KEPT, 'push' => self::KEPT, 'concat' => self::KEPT, 'each' => self::KEPT,
        'first' => self::ITEM, 'firstwhere' => self::ITEM, 'last' => self::ITEM, 'get' => self::ITEM,
        'implode' => self::ITEM, 'join' => self::ITEM,
        'values' => self::REKEYED, 'keyby' => self::REKEYED,
        'groupby' => self::REKEYED . '+' . self::WRAPPED, 'chunk' => self::WRAPPED,
        'pluck' => self::ITEM . '+' . self::REKEYED, 'flatten' => self::ITEM . '+' . self::REKEYED,
    ];

    /** Method => path of what its callback, the first parameter, returns into the result. */
    private const CALLBACK_FLOWS = ['each' => null, 'map' => self::WRAPPED, 'mapwithkeys' => self::KEPT];

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $storageProvider = $event->getCodebase()->classlike_storage_provider;

        foreach (self::CLASSES as $class) {
            $methods = $storageProvider->has($class) ? $storageProvider->get($class)->methods : [];

            foreach ($methods as $name => $method) {
                $isCreation = $name === '__construct' || $name === 'make';

                if (!$isCreation && !isset(self::RESULT_FLOWS[$name]) && !\array_key_exists($name, self::CALLBACK_FLOWS)) {
                    continue;
                }

                $method->specialize_call = true;
                $method->removed_taints |= self::SECRETS;

                if ($isCreation) {
                    $method->return_source_params[0] = self::KEPT;
                }

                if (isset(self::RESULT_FLOWS[$name])) {
                    $method->return_source_this = self::RESULT_FLOWS[$name];
                }

                if (\array_key_exists($name, self::CALLBACK_FLOWS)) {
                    $method->callable_param_argument_this_sources[0] = self::ITEM;
                }

                if (isset(self::CALLBACK_FLOWS[$name])) {
                    $method->return_source_callable_params[0] = self::CALLBACK_FLOWS[$name];
                }
            }
        }
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $call = $event->getExpr();
        $declaring = MethodIdentifier::wrap($event->getDeclaringMethodId());

        if (!$call instanceof MethodCall
            || !$call->name instanceof Identifier
            || !\in_array(\strtolower($declaring->fq_class_name), self::CLASSES, true)
        ) {
            return;
        }

        $source = $event->getStatementsSource();
        $codebase = $event->getCodebase();
        $receiverNodes = $source->getNodeTypeProvider()->getType($call->var)->parent_nodes ?? [];

        // without taint analysis the parent nodes are those of the search for unused variables
        if ($receiverNodes === [] || !$codebase->tracksTaintFlow($source)) {
            return;
        }

        if (\array_key_exists($declaring->method_name, self::CALLBACK_FLOWS)) {
            // `removed_taints` is not applied to the flow into a callback: replace its path with one that removes them
            $callbackSource = DataFlowNode::getForCallReceiver(
                FunctionLikeAnalyzer::getCasedBodyMethodId($codebase, MethodIdentifier::wrap($event->getMethodId())),
                new CodeLocation($source, $call->name),
            );

            foreach ($receiverNodes as $node) {
                $codebase->addTaintPath($source, $node, $callbackSource, '=', 0, self::SECRETS);
            }
        }

        // @todo-by https://github.com/vimeo/psalm/issues/18448 remove: the call cleared the taint of the variable
        $context = $event->getContext();
        $varId = ExpressionIdentifier::getExtendedVarId($call->var, $source->getFQCLN(), $source);

        if ($varId !== null && isset($context->vars_in_scope[$varId])) {
            $context->vars_in_scope[$varId] = $context->vars_in_scope[$varId]->addParentNodes($receiverNodes);
        }
    }
}
