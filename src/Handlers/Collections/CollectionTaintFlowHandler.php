<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Collections;

use PhpParser\Node\Expr\MethodCall;
use Psalm\Internal\Analyzer\Statements\Expression\ExpressionIdentifier;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\Storage\MethodStorage;

/**
 * Taint a collection holds reaches what its methods return and what their callbacks get, per call (#2107).
 *
 * Sets on the storage of the real methods what Psalm derives from `@psalm-taint-specialize` and these `@psalm-flow`s:
 *
 *  - RECEIVER_FLOWS: `($this) -> return`
 *  - ARGUMENT_FLOWS: `($items) -> return`
 *  - CALLBACK_FLOWS: `($this) -> $callback()` and `($callback()) -> return`
 *  - CARRY_METHODS: `($callback()) -> $callback()`
 *
 * Not a stub: that would declare more than a hundred methods again, most of them on several classes, and a stub method
 * replaces the types of the vendor docblock, so every copied type could change inference.
 *
 * A path is what happens to an array holding the taint: KEPT leaves every item under its key, ITEM takes one out, REKEYED
 * puts the items under keys that are not known, WRAPPED puts the array into another one. A `map()` has no receiver flow,
 * so a callback that escapes its argument gives a clean result. A method has both flows only when it can return the items
 * unchanged. A method that is missing on an older Laravel is skipped.
 *
 * Accepted gaps, the main ones pinned in CollectionTaintFlowKnownLimitation.phpt:
 *  - `get('b')`, `value('b')` and `pluck('b')` do not tell literal keys apart, and every parameter of a callback gets the
 *    items, the key too: an annotation has no path per literal key or per callback parameter.
 *  - `implode()` takes a glue, a key or a callback, so it has the receiver flow even when the callback escapes the items.
 *  - `pop()`, `shift()`, `random()` and `find()` have the path of the call that returns one item, not of the one that
 *    returns a collection.
 *  - `merge()` keeps integer keys, which Laravel renumbers: the path Psalm gives `array_merge()`.
 *  - Writes into a collection held in a variable (#2617).
 *
 * @todo-by https://github.com/vimeo/psalm/issues/18448 remove afterMethodCallAnalysis()
 */
final class CollectionTaintFlowHandler implements AfterCodebasePopulatedInterface, AfterMethodCallAnalysisInterface
{
    /** The class-likes that declare the methods. */
    private const CLASSES = [
        'illuminate\support\traits\enumeratesvalues' => true,
        'illuminate\support\enumerable' => true,
        'illuminate\support\collection' => true,
        'illuminate\support\lazycollection' => true,
        'illuminate\database\eloquent\collection' => true,
    ];

    private const KEPT = '=';

    private const ITEM = 'arrayvalue-fetch';

    private const WRAPPED = 'arrayvalue-assignment';

    private const REKEYED = self::ITEM . '+' . self::WRAPPED;

    private const REKEYED_WRAPPED = self::REKEYED . '+' . self::WRAPPED;

    private const NESTED_ITEM = self::ITEM . '+' . self::ITEM;

    private const NESTED_REKEYED = self::ITEM . '+' . self::REKEYED;

    /** Path => the methods whose result holds what the collection holds. */
    private const RECEIVER_FLOWS = [
        self::KEPT => [
            'all', 'collect', 'eager', 'escapewhencastingtostring', 'lazy', 'remember', 'toarray', 'tobase', 'jsonserialize',
            'tojson', 'toprettyjson', '__tostring',
            // filters
            'diff', 'diffassoc', 'diffassocusing', 'diffkeys', 'diffkeysusing', 'diffusing', 'duplicates',
            'duplicatesstrict', 'except', 'filter', 'forget', 'forpage', 'intersect', 'intersectassoc',
            'intersectassocusing', 'intersectbykeys', 'intersectusing', 'only', 'reject', 'select', 'skip', 'skipuntil',
            'skipwhile', 'slice', 'take', 'takeuntil', 'takeuntiltimeout', 'takewhile', 'unique', 'uniquestrict', 'where',
            'wherebetween', 'wherein', 'whereinstanceof', 'whereinstrict', 'wherenotbetween', 'wherenotin',
            'wherenotinstrict', 'wherenotnull', 'wherenull', 'wherestrict',
            // order
            'reverse', 'sort', 'sortby', 'sortbydesc', 'sortdesc', 'sortkeys', 'sortkeysdesc', 'sortkeysusing',
            // additions
            'add', 'concat', 'merge', 'mergerecursive', 'pad', 'push', 'put', 'replace', 'replacerecursive', 'union',
            // the collection itself, or what a callback returns for the last four
            'dump', 'each', 'eachspread', 'ensure', 'tap', 'tapeach', 'throttle', 'withheartbeat',
            'unlessempty', 'unlessnotempty', 'whenempty', 'whennotempty',
            // Eloquent
            'append', 'load', 'loadaggregate', 'loadavg', 'loadcount', 'loadexists', 'loadmax', 'loadmin', 'loadmissing',
            'loadmorph', 'loadmorphcount', 'loadsum', 'makehidden', 'makevisible', 'mergehidden', 'mergevisible',
            'setappends', 'sethidden', 'setvisible', 'withoutappends', 'withrelationshipautoloading',
        ],
        self::ITEM => [
            'after', 'before', 'find', 'findorfail', 'first', 'firstorfail', 'firstwhere', 'get', 'getorput', 'last', 'max',
            'min', 'offsetget', 'pop', 'pull', 'random', 'shift', 'sole',
            // a string of the items, without their keys
            'implode', 'join',
            // merges the items, which are arrays, and keeps their keys
            'collapsewithkeys',
        ],
        self::REKEYED => [
            'getdictionary', 'keyby', 'multiply', 'nth', 'prepend', 'shuffle', 'splice', 'undot', 'unshift', 'values',
        ],
        self::WRAPPED => ['chunk', 'chunkby', 'chunkwhile', 'partition', 'sliding', 'splitin'],
        self::REKEYED_WRAPPED => ['crossjoin', 'groupby', 'split', 'zip'],
        self::NESTED_ITEM => ['value'],
        self::NESTED_REKEYED => ['collapse', 'dot', 'flatten', 'pluck'],
        'arraykey-fetch' => ['search'],
        'arraykey-fetch+arrayvalue-assignment' => ['keys'],
        'arrayvalue-fetch+arraykey-assignment' => ['combine', 'countby'],
        'arrayvalue-fetch+arraykey-assignment|arraykey-fetch+arrayvalue-assignment' => ['flip'],
    ];

    /** Parameter name => method => path of the argument into the result. */
    private const ARGUMENT_FLOWS = [
        'items' => [
            '__construct' => self::KEPT, 'make' => self::KEPT,
            'merge' => self::KEPT, 'mergerecursive' => self::KEPT, 'union' => self::KEPT,
            'replace' => self::KEPT, 'replacerecursive' => self::KEPT,
            'zip' => self::REKEYED_WRAPPED,
        ],
        'source' => ['__construct' => self::KEPT, 'concat' => self::REKEYED],
        'json' => ['fromjson' => self::KEPT],
        'value' => [
            'getorput' => self::KEPT, 'unwrap' => self::KEPT, 'wrap' => self::KEPT,
            'pad' => self::WRAPPED, 'prepend' => self::WRAPPED, 'put' => self::WRAPPED,
        ],
        'item' => ['add' => self::WRAPPED],
        'values' => ['combine' => self::REKEYED, 'push' => self::WRAPPED, 'unshift' => self::WRAPPED],
        'lists' => ['crossjoin' => self::REKEYED_WRAPPED],
        'arrays' => ['crossjoin' => self::REKEYED_WRAPPED],
        'initial' => ['reduce' => self::KEPT, 'reducewithkeys' => self::KEPT],
    ];

    /** Parameter name => method => path of the collection into the callback, and of what it returns into the result. */
    private const CALLBACK_FLOWS = [
        'callback' => [
            'each' => [self::ITEM, null], 'eachspread' => [self::NESTED_ITEM, null], 'tapeach' => [self::ITEM, null],
            'filter' => [self::ITEM, null], 'reject' => [self::ITEM, null],
            'first' => [self::ITEM, null], 'last' => [self::ITEM, null],
            'map' => [self::ITEM, self::WRAPPED], 'transform' => [self::ITEM, self::WRAPPED],
            'mapspread' => [self::NESTED_ITEM, self::WRAPPED],
            'flatmap' => [self::ITEM, self::REKEYED], 'mapwithkeys' => [self::ITEM, self::KEPT],
            'maptodictionary' => [self::ITEM, self::REKEYED_WRAPPED], 'maptogroups' => [self::ITEM, self::REKEYED_WRAPPED],
            'reduce' => [self::ITEM, self::KEPT], 'reducewithkeys' => [self::ITEM, self::KEPT],
            'pipe' => [self::KEPT, self::KEPT], 'tap' => [self::KEPT, null],
            'unlessempty' => [self::KEPT, self::KEPT], 'unlessnotempty' => [self::KEPT, self::KEPT],
            'whenempty' => [self::KEPT, self::KEPT], 'whennotempty' => [self::KEPT, self::KEPT],
        ],
        'value' => ['implode' => [self::ITEM, self::KEPT]],
        'default' => [
            'unlessempty' => [self::KEPT, self::KEPT], 'unlessnotempty' => [self::KEPT, self::KEPT],
            'whenempty' => [self::KEPT, self::KEPT], 'whennotempty' => [self::KEPT, self::KEPT],
        ],
    ];

    /** The methods that give their callback what it returned for the item before. */
    private const CARRY_METHODS = ['reduce', 'reducewithkeys'];

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();

        foreach (\array_keys(self::CLASSES) as $class) {
            if ($codebase->classlike_storage_provider->has($class)) {
                self::addFlows($codebase->classlike_storage_provider->get($class)->methods);
            }
        }
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $call = $event->getExpr();

        if (!$call instanceof MethodCall) {
            return;
        }

        $declaringClass = \strtolower(\explode('::', $event->getDeclaringMethodId(), 2)[0]);
        $source = $event->getStatementsSource();

        // without taint analysis the parent nodes are those of the search for unused variables
        if (!isset(self::CLASSES[$declaringClass]) || !$event->getCodebase()->tracksTaintFlow($source)) {
            return;
        }

        $receiverNodes = $source->getNodeTypeProvider()->getType($call->var)->parent_nodes ?? [];

        if ($receiverNodes === []) {
            return;
        }

        $context = $event->getContext();
        $varId = ExpressionIdentifier::getExtendedVarId($call->var, $source->getFQCLN(), $source);

        if ($varId !== null && isset($context->vars_in_scope[$varId])) {
            $context->vars_in_scope[$varId] = $context->vars_in_scope[$varId]->addParentNodes($receiverNodes);
        }
    }

    /**
     * @param array<lowercase-string, MethodStorage> $methods
     */
    private static function addFlows(array $methods): void
    {
        foreach (self::RECEIVER_FLOWS as $path => $names) {
            foreach ($names as $name) {
                if (isset($methods[$name])) {
                    $methods[$name]->specialize_call = true;
                    $methods[$name]->return_source_this = $path;
                }
            }
        }

        foreach (self::ARGUMENT_FLOWS as $param => $paths) {
            foreach ($paths as $name => $path) {
                $offset = ($methods[$name] ?? null)?->getParamOffset($param);

                if ($offset !== null) {
                    $methods[$name]->specialize_call = true;
                    $methods[$name]->return_source_params[$offset] = $path;
                }
            }
        }

        foreach (self::CALLBACK_FLOWS as $param => $paths) {
            foreach ($paths as $name => [$argumentPath, $resultPath]) {
                $offset = ($methods[$name] ?? null)?->getParamOffset($param);

                if ($offset === null) {
                    continue;
                }

                $method = $methods[$name];
                $method->specialize_call = true;
                $method->callable_param_argument_this_sources[$offset] = $argumentPath;

                if ($resultPath !== null) {
                    $method->return_source_callable_params[$offset] = $resultPath;
                }

                if (\in_array($name, self::CARRY_METHODS, true)) {
                    $method->callable_param_argument_callable_sources[$offset][$offset] = self::KEPT;
                }
            }
        }
    }
}
