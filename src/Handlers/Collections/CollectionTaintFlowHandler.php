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
 *  - ITEM_CALLBACKS: `($this) -> $callback()`
 *  - CARRY_METHODS: `($initial, $callback()) -> $callback()`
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
 *  - `implode()`, `max()`, `min()`, `duplicates()` and `countBy()` have the receiver flow even when a callback escapes the
 *    items, because they return the items without one.
 *  - A key that is also the name of a function of the project (`sortBy('label')`) is read as that function.
 *  - One closure given to several collections shares its taint between them: Psalm has one node per closure.
 *  - An array of callbacks (`sortBy()`) and callbacks that get keys (`sortKeysUsing()`) have no flow.
 *  - A `contains()` callback has no flow. `specialize_call` makes Psalm analyze a loop that calls the method on an outer
 *    variable once more, and `contains()` is common there: 3 % of the analysis of Monica. The flow without
 *    `specialize_call` would mix the items of all collections.
 *  - `pop()`, `shift()`, `random()` and `find()` have the path of the call that returns one item, not of the one that
 *    returns a collection.
 *  - `merge()`, `mergeRecursive()` and `pad()` renumber integer keys, so a later read of a literal integer key can be
 *    missed. REKEYED would lose the string keys they keep, and add false positives.
 *  - The same read can be missed after `chunk(preserveKeys: false)`, the Eloquent `unique()`, `only()`, `except()`,
 *    `merge()`, `diff()` and `intersect()`, the lazy `concat()` and, on older Laravel, the lazy `select()`: all classes
 *    and arguments share one path per method name, that of the eager collection with its defaults.
 *  - `zip()` reads more arguments than it declares, and only the declared one has a flow.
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

    /** The array a callback returns gives the key of a group and an item of it. */
    private const GROUPED = self::REKEYED_WRAPPED . '|arraykey-fetch+arraykey-assignment';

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
            'getdictionary', 'keyby', 'mode', 'multiply', 'nth', 'prepend', 'shuffle', 'splice', 'undot', 'unshift', 'values',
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
        'default' => ['first' => self::KEPT, 'last' => self::KEPT],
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
            'eachspread' => [self::NESTED_ITEM, null], 'tap' => [self::KEPT, null],
            'duplicates' => [self::ITEM, self::WRAPPED], 'duplicatesstrict' => [self::ITEM, self::WRAPPED],
            'max' => [self::ITEM, self::KEPT], 'min' => [self::ITEM, self::KEPT],
            'map' => [self::ITEM, self::WRAPPED], 'transform' => [self::ITEM, self::WRAPPED],
            'mapspread' => [self::NESTED_ITEM, self::WRAPPED],
            'flatmap' => [self::ITEM, self::REKEYED], 'mapwithkeys' => [self::ITEM, self::KEPT],
            'maptodictionary' => [self::ITEM, self::GROUPED], 'maptogroups' => [self::ITEM, self::GROUPED],
            'reduce' => [self::ITEM, self::KEPT], 'reducewithkeys' => [self::ITEM, self::KEPT],
            'pipe' => [self::KEPT, self::KEPT],
            'unlessempty' => [self::KEPT, self::KEPT], 'unlessnotempty' => [self::KEPT, self::KEPT],
            'whenempty' => [self::KEPT, self::KEPT], 'whennotempty' => [self::KEPT, self::KEPT],
        ],
        'countBy' => ['countby' => [self::ITEM, 'arraykey-assignment']],
        'value' => ['implode' => [self::ITEM, self::KEPT]],
        'default' => [
            'unlessempty' => [self::KEPT, self::KEPT], 'unlessnotempty' => [self::KEPT, self::KEPT],
            'whenempty' => [self::KEPT, self::KEPT], 'whennotempty' => [self::KEPT, self::KEPT],
        ],
    ];

    /** Parameter name => the methods that give an item to that callback, and return nothing of what it returns. */
    private const ITEM_CALLBACKS = [
        'callback' => [
            'average', 'avg', 'chunkwhile', 'containsmanyitems', 'containsoneitem', 'diffusing', 'each', 'filter', 'first',
            'intersectusing', 'last', 'percentage', 'reject', 'sort', 'sortby', 'sortbydesc', 'sum', 'takeuntiltimeout',
            'tapeach',
        ],
        'groupBy' => ['groupby'],
        'key' => [
            'chunkby', 'containsstrict', 'doesntcontain', 'doesntcontainstrict', 'every', 'firstorfail',
            'firstwhere', 'hasmany', 'hassole', 'partition', 'sole', 'some', 'unique', 'uniquestrict', 'where',
        ],
        'keyBy' => ['keyby'],
        'value' => ['after', 'before', 'search', 'skipuntil', 'skipwhile', 'takeuntil', 'takewhile'],
    ];

    /** The methods that give their callback what it returned for the item before, and `$initial` for the first one. */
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
        $codebase = $event->getCodebase();
        $call = $event->getExpr();

        if ($codebase->taint_flow_graph === null || !$call instanceof MethodCall) {
            return;
        }

        $declaringClass = \strtolower(\explode('::', $event->getDeclaringMethodId(), 2)[0]);
        $source = $event->getStatementsSource();

        // without taint analysis the parent nodes are those of the search for unused variables
        if (!isset(self::CLASSES[$declaringClass]) || !$codebase->tracksTaintFlow($source)) {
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
                    $initialOffset = $method->getParamOffset('initial');

                    if ($initialOffset !== null) {
                        $method->callable_param_argument_sources[$offset][$initialOffset] = self::KEPT;
                    }
                }
            }
        }

        foreach (self::ITEM_CALLBACKS as $param => $names) {
            foreach ($names as $name) {
                $offset = ($methods[$name] ?? null)?->getParamOffset($param);

                if ($offset !== null) {
                    $methods[$name]->specialize_call = true;
                    $methods[$name]->callable_param_argument_this_sources[$offset] = self::ITEM;
                }
            }
        }
    }
}
