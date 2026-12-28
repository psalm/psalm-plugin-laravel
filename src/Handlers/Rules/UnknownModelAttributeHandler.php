<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Rules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\GuardsAttributes;
use Illuminate\Database\Eloquent\Concerns\HasAttributes;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOneOrMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOneOrMany;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Exception\UnpopulatedClasslikeException;
use Psalm\Internal\MethodIdentifier;
use Psalm\IssueBuffer;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadata;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\ModelMetadataRegistry;
use Psalm\LaravelPlugin\Handlers\Eloquent\Metadata\PropertyOrigin;
use Psalm\LaravelPlugin\Handlers\Eloquent\ModelAggregatePropertyHandler;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\EloquentModelMethods;
use Psalm\LaravelPlugin\Handlers\Eloquent\Support\ModelPropertyResolver;
use Psalm\LaravelPlugin\Internal\ClassLineage;
use Psalm\LaravelPlugin\Issues\UnknownModelAttribute;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Storage\PropertyStorage;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

/**
 * Always-on rule (#699): flags a literal array key passed to an Eloquent mass-assignment method that
 * matches no known attribute of the model — the typo `User::create(['nmae' => ...])`. Recognized =
 * {@see ModelMetadata::knownProperties()} ∪ `$fillable` ∪ `@property` pseudo-properties, matched
 * case/separator-insensitively (a JSON-path key by its base column). Self-silences when the model has
 * no column schema, on non-literal arrays/keys, and on ambiguous (non-single-model) receivers, so an
 * always-on rule never floods. Per-expression hook like {@see ModelMakeHandler}; cheap AST rejects first.
 *
 * #1679 extends the check to creation calls on Builder and relation receivers (`Post::query()->create()`,
 * `$user->posts()->createMany()`), resolving the model the call fills from the receiver's projected
 * `TModel` / `TRelatedModel`. Those receivers use their own per-class method allowlists
 * ({@see self::CREATION_RECEIVERS}) rather than {@see self::MASS_ASSIGNMENT_METHODS}: only calls that go
 * through `fill()` qualify, and `Builder::update()` / `HasMany::update()` are query-builder writes that
 * bypass it (the keys are raw column names), so they stay out.
 *
 * Model factories ({@see self::FACTORY_METHODS}) are a creation receiver too, projecting `TModel`. A factory
 * builds the model with `new $model($attributes)` under `Model::unguarded()`, so `$fillable` never bounds
 * the keys: a typo is persisted or fails at SQL time. `Model::factory([...])` and `XFactory::new([...])`
 * are their static entry points.
 *
 * The attribute-name methods {@see self::ATTRIBUTE_KEY_METHODS} (`getOriginal()`, `isDirty()`, `isClean()`,
 * `wasChanged()`) check their literal names against the same set, and additionally admit an aggregate name
 * (`posts_count`) the property-read path accepts. `getAttribute()` / `setAttribute()` are not checked: they
 * are how code reaches raw select aliases and virtual attributes.
 *
 * The literal `$columns` list of an Eloquent read ({@see self::COLUMN_METHODS}) is checked only on a chain that
 * visibly starts at a static call on the model: a builder in a variable may already carry a join or a select.
 */
final class UnknownModelAttributeHandler implements AfterExpressionAnalysisInterface
{
    /** One map. */
    private const SHAPE_MAP = 0;

    /** A list of maps. */
    private const SHAPE_LIST = 1;

    /** Every argument is a map. */
    private const SHAPE_MAPS = 2;

    /** Every argument is a list of maps. */
    private const SHAPE_LISTS = 3;

    /** One literal attribute name. */
    private const SHAPE_KEY = 4;

    /** A literal name, a list of literal names, or several literal names as arguments (`isDirty('a', 'b')`). */
    private const SHAPE_NAMES = 5;

    /**
     * Factory methods => [parameter carrying the attribute data, its shape]. `raw()` builds no model (its
     * array is often a request payload); `has*()` / `for()` carry related-model and pivot data.
     *
     * @var array<lowercase-string, array{string, int}>
     */
    private const FACTORY_METHODS = [
        'make' => ['attributes', self::SHAPE_MAP],
        'makeone' => ['attributes', self::SHAPE_MAP],
        'create' => ['attributes', self::SHAPE_MAP],
        'createone' => ['attributes', self::SHAPE_MAP],
        'createquietly' => ['attributes', self::SHAPE_MAP],
        'createonequietly' => ['attributes', self::SHAPE_MAP],
        'lazy' => ['attributes', self::SHAPE_MAP],
        'insert' => ['attributes', self::SHAPE_MAP],
        'new' => ['attributes', self::SHAPE_MAP],
        'state' => ['state', self::SHAPE_MAP],
        'prependstate' => ['state', self::SHAPE_MAP],
        'createmany' => ['records', self::SHAPE_LIST],
        'createmanyquietly' => ['records', self::SHAPE_LIST],
        'makemany' => ['records', self::SHAPE_LIST],
        'sequence' => ['sequence', self::SHAPE_MAPS],
        'foreachsequence' => ['sequence', self::SHAPE_MAPS],
        'crossjoinsequence' => ['sequence', self::SHAPE_LISTS],
        'set' => ['key', self::SHAPE_KEY],
    ];

    /**
     * Factory methods whose data Laravel never calls as a closure: `lazy()` / `insert()` take a native
     * `array`, and `crossJoinSequence()` combines its inner items with `array_merge()`.
     *
     * @var array<lowercase-string, true>
     */
    private const ARRAY_ONLY_FACTORY_METHODS = ['lazy' => true, 'insert' => true, 'crossjoinsequence' => true];

    /** Laravel 13 only, so named by string: `::class` on an absent class fails self-analysis on 12.x. */
    private const USE_MODEL_ATTRIBUTE = 'Illuminate\Database\Eloquent\Factories\Attributes\UseModel';

    /**
     * Mass-assignment methods taking the attribute map as the first arg (`$attributes`). The
     * `Quietly` twins (events off) and `updateOrFail` (throws) share the shape; `make()` is
     * {@see ModelMakeHandler}'s; the lookup family is {@see self::LOOKUP_METHODS}.
     *
     * @var array<lowercase-string, true>
     */
    private const MASS_ASSIGNMENT_METHODS = [
        'create' => true,
        'forcecreate' => true,
        'createquietly' => true,
        'forcecreatequietly' => true,
        'fill' => true,
        'forcefill' => true,
        'update' => true,
        'updatequietly' => true,
        'updateorfail' => true,
    ];

    /**
     * Builder/relation creation methods taking one attribute map (`$attributes`) that fill the model.
     * `make*` build an unsaved instance; the value `false` marks a map method, `true` a list method.
     *
     * @var array<lowercase-string, false>
     */
    private const MAP_CREATION_METHODS = [
        'make' => false,
        'create' => false,
        'createquietly' => false,
        'forcecreate' => false,
        'forcecreatequietly' => false,
    ];

    /**
     * Builder/relation methods that find a model or create it from the lookup map merged with the values =>
     * [parameter position => name] of each map, and of the literal `$column` of `incrementOrCreate()`.
     * BelongsToMany is not covered: its lookup query joins the pivot table, so a pivot column is a valid key.
     *
     * @var array<lowercase-string, array<int, string>>
     */
    private const LOOKUP_METHODS = [
        'firstornew' => ['attributes', 'values'],
        'firstorcreate' => ['attributes', 'values'],
        'createorfirst' => ['attributes', 'values'],
        'updateorcreate' => ['attributes', 'values'],
        'incrementorcreate' => [0 => 'attributes', 1 => 'column', 4 => 'extra'],
    ];

    /**
     * Relation methods taking a list of attribute maps (`$records`).
     *
     * @var array<lowercase-string, true>
     */
    private const LIST_CREATION_METHODS = [
        'makemany' => true,
        'createmany' => true,
        'createmanyquietly' => true,
        'forcecreatemany' => true,
        'forcecreatemanyquietly' => true,
    ];

    /**
     * Receiver class => [template carrying the filled model, methods that receiver fills it through,
     * delegated hooks those methods run on the way to the model]. A userland override of a hook can
     * rename keys like an override of a listed method, so hooks join the override scan only.
     * Laravel 12 declares only `create()`/`createMany()` on BelongsToMany; 13.33 adds the `Quietly` twins and
     * 13.39 `forceCreate*`. A method it does not declare (`make()` on every release) goes through
     * `Relation::__call()`, to a relation macro or else the related model's builder, and is declined.
     * Its pivot argument (`$joining`/`$joinings`) is never inspected.
     * Factory `configure()` and after-callbacks are not hooks: they are routinely overridden. A factory
     * `__construct` that does not forward `$states` drops them, `forEachSequence()` runs through `count()`,
     * and `store()` runs between make and save.
     *
     * @var array<class-string, array{string, array<lowercase-string, mixed>, list<lowercase-string>}>
     */
    private const CREATION_RECEIVERS = [
        Builder::class => ['TModel', [...self::MAP_CREATION_METHODS, ...self::LOOKUP_METHODS], ['newmodelinstance']],
        HasOneOrMany::class => [
            'TRelatedModel',
            [...self::MAP_CREATION_METHODS, ...self::LIST_CREATION_METHODS, ...self::LOOKUP_METHODS],
            ['setforeignattributesforcreate'],
        ],
        BelongsToMany::class => [
            'TRelatedModel',
            [
                'create' => false, 'createquietly' => false, 'createmany' => true, 'createmanyquietly' => true,
                'forcecreate' => false, 'forcecreatequietly' => false,
            ],
            [],
        ],
        Factory::class => [
            'TModel',
            self::FACTORY_METHODS,
            [
                '__construct', 'count', 'newinstance', 'makeinstance', 'getrawattributes', 'getexpandedattributes',
                'expandattributes', 'newmodel', 'modelname', 'store',
            ],
        ],
    ];

    /**
     * The only framework classes that declare a scanned builder/relation/factory method (verified against
     * laravel/framework). The check is by exact declaring class, not an `Illuminate\` namespace prefix: a
     * userland class can live in that namespace. A future framework redeclaration outside this list only
     * costs a false negative.
     *
     * @var list<class-string>
     */
    private const TRUSTED_RECEIVER_DECLARERS = [
        Builder::class,
        HasOneOrMany::class,
        MorphOneOrMany::class,
        MorphMany::class,
        BelongsToMany::class,
        Factory::class,
    ];

    /**
     * Model methods that decide which keys mass assignment accepts and how the model is built. A model
     * lineage (including a trait) redeclaring one outside {@see self::TRUSTED_MODEL_DECLARERS} can admit
     * a virtual key that is no column (a custom-fields trait widening `isFillable()`), so the model's
     * attribute set no longer bounds what is assignable. `setAttribute()`-only overrides are not scanned.
     * Caveat: Psalm's declaring-method map is wrong under trait `insteadof` (vimeo/psalm#12113), so such models may be misjudged.
     *
     * @var list<lowercase-string>
     */
    private const MODEL_FILL_METHODS = ['fill', 'forcefill', 'newinstance', 'isfillable', 'fillablefromarray'];

    /**
     * Eloquent reads taking a `$columns` select list => that parameter's position.
     *
     * @var array<lowercase-string, int<0, 1>>
     */
    private const COLUMN_METHODS = [
        'find' => 1, 'findorfail' => 1, 'findornew' => 1, 'findmany' => 1, 'findsole' => 1, 'findor' => 1,
        'first' => 0, 'firstorfail' => 0, 'firstor' => 0, 'sole' => 0, 'get' => 0, 'all' => 0,
        'paginate' => 1, 'simplepaginate' => 1, 'cursorpaginate' => 1,
    ];

    /**
     * Links between `Post::` and the read that keep the select list, FROM and joins; anything else ends the check.
     *
     * @var list<lowercase-string>
     */
    private const QUERY_LINK_METHODS = [
        'query', 'where', 'orwhere', 'wherekey', 'wherein', 'wherenotin', 'wherenull', 'wherenotnull', 'wherebetween',
        'wheredate', 'wherehas', 'wheredoesnthave', 'whererelation', 'wherebelongsto', 'has', 'orderby', 'orderbydesc',
        'latest', 'oldest', 'limit', 'take', 'skip', 'offset', 'with', 'withtrashed', 'onlytrashed',
        'withoutglobalscope', 'withoutglobalscopes', 'lockforupdate',
    ];

    /** @var list<class-string> */
    private const TRUSTED_MODEL_DECLARERS = [Model::class, GuardsAttributes::class];

    /**
     * `HasAttributes` methods taking attribute names => [parameter carrying them, shape, delegated hooks a
     * userland override of which can serve or rename a name]. `Model` is trusted for `getDirty()` /
     * `getChanges()`, which the plugin's Model stub redeclares.
     *
     * @var array<lowercase-string, array{string, int, list<lowercase-string>}>
     */
    private const ATTRIBUTE_KEY_METHODS = [
        'getoriginal' => ['key', self::SHAPE_KEY, ['getoriginalwithoutrewindingmodel', 'transformmodelvalue', 'setrawattributes']],
        'isdirty' => ['attributes', self::SHAPE_NAMES, ['getdirty', 'getattributes', 'mergeattributesfromcachedcasts', 'haschanges']],
        'isclean' => [
            'attributes',
            self::SHAPE_NAMES,
            ['isdirty', 'getdirty', 'getattributes', 'mergeattributesfromcachedcasts', 'haschanges'],
        ],
        'waschanged' => ['attributes', self::SHAPE_NAMES, ['getchanges', 'haschanges']],
    ];

    /**
     * Class a factory's `$model` default names in source, per lowercase declaring class (null: unreadable).
     *
     * @var array<lowercase-string, ?string>
     */
    private static array $sourceModelDefaults = [];

    public static function reset(): void
    {
        self::$sourceModelDefaults = [];
    }

    /** @inheritDoc */
    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();

        // Only static (`Model::create([...])`) and instance (`$model->fill([...])`) calls are in scope.
        if (!$expr instanceof StaticCall && !$expr instanceof MethodCall) {
            return null;
        }

        // Named methods only — `Model::$method()` / `$model->$method()` are not statically known.
        // PHP method names are case-insensitive; the allowlist keys are lowercase.
        if (!$expr->name instanceof Identifier) {
            return null;
        }

        $lowerMethod = \strtolower($expr->name->name);

        $columnPosition = self::COLUMN_METHODS[$lowerMethod] ?? null;
        $isLookup = isset(self::LOOKUP_METHODS[$lowerMethod]);

        if ($columnPosition !== null) {
            $maps = self::columnNames(self::dataArgument($expr->args, 'columns', $columnPosition)?->value);
        } elseif ($isLookup) {
            $maps = self::lookupMaps($expr->args, self::LOOKUP_METHODS[$lowerMethod]);
        } elseif ($lowerMethod === 'factory' && $expr instanceof StaticCall) {
            $maps = self::modelFactoryState($expr, $event->getStatementsSource());
        } else {
            // A builder/relation method shares its name's shape with the factory method of that name.
            $shape = self::FACTORY_METHODS[$lowerMethod] ?? match (true) {
                isset(self::ATTRIBUTE_KEY_METHODS[$lowerMethod]) => self::ATTRIBUTE_KEY_METHODS[$lowerMethod],
                isset(self::LIST_CREATION_METHODS[$lowerMethod]) => ['records', self::SHAPE_LIST],
                isset(self::MASS_ASSIGNMENT_METHODS[$lowerMethod]),
                isset(self::MAP_CREATION_METHODS[$lowerMethod]) => ['attributes', self::SHAPE_MAP],
                default => null,
            };

            $maps = $shape === null ? [] : self::attributeMaps($expr->args, $shape[0], $shape[1]);
        }

        if ($maps === []) {
            return null;
        }

        // A migration is point-in-time code: it can mass-assign a column a LATER migration drops, which
        // the final replayed schema no longer knows about, so the rule would false-positive on code that
        // was correct when it ran (#1251). Skip a file we recognise as a migration, before the costlier
        // receiver/registry work.
        $source = $event->getStatementsSource();

        if (self::isMigrationFile($source->getFilePath())) {
            return null;
        }

        $codebase = $event->getCodebase();

        $root = $columnPosition === null ? $expr : self::queryRoot($expr);

        if ($root === null) {
            return null;
        }

        $resolved = $root instanceof StaticCall
            ? self::staticReceiver($root, $lowerMethod, $source, $codebase)
            : self::typeReceiver($source->getNodeTypeProvider()->getType($root->var), $lowerMethod, $codebase);

        if ($resolved === null) {
            return null;
        }

        [$modelClass, $receiverClass, $isFactory] = $resolved;

        // A lookup call on the model itself, which `Model::__call()` forwards to its builder.
        $isModelLookup = $isLookup && $receiverClass === $modelClass;

        // Only a factory hands the keys to the constructor (`new $model($attributes)`); the other paths
        // construct the model empty and fill() it.
        $fillMethods = match (true) {
            $isFactory => [...self::MODEL_FILL_METHODS, '__construct'],
            // `Setting::get($key)` declared by the model itself is not the query read.
            $columnPosition !== null => [$lowerMethod],
            $isModelLookup => [...self::MODEL_FILL_METHODS, $lowerMethod],
            default => self::MODEL_FILL_METHODS,
        };
        $keyMethod = self::ATTRIBUTE_KEY_METHODS[$lowerMethod] ?? null;

        if (
            $keyMethod === null
                ? self::declaresUserlandMethod($modelClass, null, $fillMethods, self::TRUSTED_MODEL_DECLARERS, $codebase)
                : self::overridesAttributeKeyMethod($modelClass, $lowerMethod, $fillMethods, $codebase)
        ) {
            return null;
        }

        $metadata = ModelMetadataRegistry::for($modelClass);

        if (!$metadata instanceof ModelMetadata) {
            return null;
        }

        if ($isModelLookup) {
            $builderClass = $metadata->customBuilder ?? Builder::class;

            // The builder may be a userland one that overrides the lookup, or one that a `newEloquentBuilder()`
            // without a concrete return type hides.
            if (
                self::declaresUserlandMethod(
                    $builderClass,
                    $lowerMethod,
                    self::scannedMethods(Builder::class, $lowerMethod),
                    self::TRUSTED_RECEIVER_DECLARERS,
                    $codebase,
                )
                || ($builderClass === Builder::class
                    && self::declaresUserlandMethod($modelClass, null, ['neweloquentbuilder'], self::TRUSTED_MODEL_DECLARERS, $codebase))
            ) {
                return null;
            }
        }

        if (
            !$metadata->isComplete(
                ModelMetadata::SECTION_METHODS
                | ModelMetadata::SECTION_RELATIONS
                | ModelMetadata::SECTION_RUNTIME_CONFIGURATION
                | ModelMetadata::SECTION_SCHEMA
                | ModelMetadata::SECTION_CASTS,
            )
            // A registered table can still have no statically parsed columns (for example when a
            // migration uses dynamic names or Blueprint macros). In that case an unknown-key verdict
            // would treat every real column as a typo, so preserve the rule's conservative bail-out.
            || $metadata->schema()->all() === []
        ) {
            return null;
        }

        $allowedKeys = self::allowedKeys($metadata, $modelClass, $codebase, $keyMethod !== null);
        $receiverName = self::shortClassName($receiverClass);
        $modelName = self::shortClassName($modelClass);

        // Positional (list-style) and dynamic keys carry no property name and are dropped. A duplicated
        // unknown key is reported at each of its occurrences, at the key node.
        $keys = [];

        foreach ($maps as $map) {
            if ($map instanceof ArrowFunction) {
                // Only a factory calls a state closure for its map, and not for every method.
                if (!$isFactory || isset(self::ARRAY_ONLY_FACTORY_METHODS[$lowerMethod]) || !$map->expr instanceof Array_) {
                    continue;
                }

                $map = $map->expr;
            }

            if ($map instanceof String_) {
                $keys[] = $map;
            } elseif ($map instanceof Array_) {
                foreach ($map->items as $item) {
                    // Psalm 6's php-parser types an item as nullable (`[, $x]` destructuring), never null in a value array.
                    $key = $item?->key;

                    if ($key instanceof String_) {
                        $keys[] = $key;
                    }
                }
            }
        }

        $verb = match (true) {
            $columnPosition !== null => 'selects',
            $keyMethod !== null => 'references',
            default => 'is assigned',
        };

        foreach ($keys as $key) {
            if (
                self::unknownKeys($allowedKeys, [$key->value]) === []
                // A qualified `posts.title` is valid in the lookup and increment queries.
                || ($isLookup && \str_contains($key->value, '.'))
                // Laravel reads a dotted key with `Arr::get()` and returns the whole array for '' / '0'.
                || ($lowerMethod === 'getoriginal' && !self::isPlainOriginalKey($key->value))
                // `withCount()` loads `posts_count` into the original attributes.
                || ($keyMethod !== null && ModelAggregatePropertyHandler::isAggregateAttribute($codebase, $modelClass, $key->value))
            ) {
                continue;
            }

            IssueBuffer::accepts(
                new UnknownModelAttribute(
                    "{$receiverName}::{$expr->name->name}() {$verb} an unknown attribute '{$key->value}'. "
                    . "It matches no column, cast, accessor, relation, \$appends entry, or @property "
                    . "of {$modelName} — check for a typo.",
                    new CodeLocation($source, $key),
                ),
                $source->getSuppressedIssues(),
            );
        }

        return null;
    }

    /**
     * Does a class outside Laravel's `Model` / `HasAttributes` declare an attribute-name method, or a
     * hook it runs through, so the model may serve or rename names? `$alsoScanned` joins the scan.
     *
     * @param class-string<Model>    $modelClass
     * @param lowercase-string       $lowerMethod a key of {@see self::ATTRIBUTE_KEY_METHODS}
     * @param list<lowercase-string> $alsoScanned
     *
     * @psalm-mutation-free
     */
    public static function overridesAttributeKeyMethod(string $modelClass, string $lowerMethod, array $alsoScanned, Codebase $codebase): bool
    {
        return self::declaresUserlandMethod(
            $modelClass,
            $lowerMethod,
            [...$alsoScanned, $lowerMethod, ...self::ATTRIBUTE_KEY_METHODS[$lowerMethod][2]],
            [...self::TRUSTED_MODEL_DECLARERS, HasAttributes::class],
            $codebase,
        );
    }

    /**
     * The attribute data a call passes, per its shape: literal maps, an arrow function returning one
     * (a factory state closure), or the literal `set()` key. Non-literal data carries no keys and is
     * skipped. Empty when nothing is provable: no such argument, a first-class callable, unpacking, a
     * named variadic argument, or a list with a spread or an explicit outer key (records may be merged
     * or overwritten, so which maps are used is not statically known).
     *
     * @param array<array-key, \PhpParser\Node> $args
     * @param self::SHAPE_*                     $shape
     *
     * @return list<Expr>
     *
     * Not pure on Psalm 6: the callee is not annotated mutation-free there, unlike Psalm 7.
     */
    private static function attributeMaps(array $args, string $paramName, int $shape): array
    {
        if ($shape === self::SHAPE_MAPS || $shape === self::SHAPE_LISTS) {
            $values = [];

            foreach ($args as $arg) {
                if (!$arg instanceof Arg || $arg->unpack || $arg->name instanceof Identifier) {
                    return [];
                }

                $values[] = $arg->value;
            }
        } elseif ($shape === self::SHAPE_NAMES) {
            return self::attributeNames($args, $paramName);
        } else {
            $value = self::dataArgument($args, $paramName)?->value;

            if ($shape === self::SHAPE_KEY || !$value instanceof Expr) {
                return $value instanceof String_ ? [$value] : [];
            }

            $values = [$value];
        }

        if ($shape !== self::SHAPE_LIST && $shape !== self::SHAPE_LISTS) {
            return \array_values(\array_filter($values, self::isMap(...)));
        }

        $maps = [];

        foreach ($values as $list) {
            foreach ($list instanceof Array_ ? $list->items : [] as $item) {
                if ($item === null || $item->unpack || $item->key !== null) {
                    return [];
                }

                if (self::isMap($item->value)) {
                    $maps[] = $item->value;
                }
            }
        }

        return $maps;
    }

    /**
     * The literal maps and the literal `$column` a lookup call passes.
     *
     * @param array<array-key, \PhpParser\Node> $args
     * @param array<int, string>                $params
     *
     * @return list<Array_|String_>
     *
     * @psalm-mutation-free
     */
    private static function lookupMaps(array $args, array $params): array
    {
        $maps = [];

        foreach ($params as $position => $name) {
            $value = self::dataArgument($args, $name, $position)?->value;

            if ($value instanceof Array_ || $value instanceof String_) {
                $maps[] = $value;
            }
        }

        return $maps;
    }

    /**
     * The static call on the model class a read is chained from, or null when any link may reshape the query.
     *
     * @psalm-mutation-free
     */
    private static function queryRoot(StaticCall|MethodCall $call): ?StaticCall
    {
        while ($call instanceof MethodCall) {
            $call = $call->var;

            if (
                (!$call instanceof MethodCall && !$call instanceof StaticCall)
                || !$call->name instanceof Identifier
                || !\in_array(\strtolower($call->name->name), self::QUERY_LINK_METHODS, true)
            ) {
                return null;
            }
        }

        return $call;
    }

    /**
     * Plain column names in a literal `$columns`; `*`, `t.col`, `a as b` and expressions are skipped.
     *
     * @return list<String_>
     *
     * @psalm-mutation-free
     */
    private static function columnNames(?Expr $columns): array
    {
        $names = [];

        foreach ($columns instanceof Array_ ? $columns->items : [] as $item) {
            if ($item !== null && $item->key === null && $item->value instanceof String_ && \preg_match('/^\w+$/D', $item->value->value) === 1) {
                $names[] = $item->value;
            }
        }

        return $names;
    }

    /**
     * Is `$key` a name `getOriginal()` resolves as one attribute? An empty or `'0'` key returns the whole
     * array, and a dotted one is walked with `Arr::get()`.
     *
     * @psalm-pure
     */
    public static function isPlainOriginalKey(string $key): bool
    {
        return $key !== '' && $key !== '0' && !\str_contains($key, '.');
    }

    /**
     * The literal names `isDirty()` and its siblings check: Laravel takes the first argument when it is an
     * array, else `func_get_args()`. A non-literal item carries no provable name and is skipped; a list
     * with a spread or an explicit key is skipped whole, since a keyed spread may overwrite a literal.
     *
     * @param array<array-key, \PhpParser\Node> $args
     *
     * @return list<String_>
     *
     * @psalm-mutation-free
     */
    private static function attributeNames(array $args, string $paramName): array
    {
        $first = self::dataArgument($args, $paramName);
        $value = $first?->value;

        if ($value instanceof Array_) {
            $names = [];

            foreach ($value->items as $item) {
                if ($item === null || $item->unpack || $item->key !== null) {
                    return [];
                }

                if ($item->value instanceof String_) {
                    $names[] = $item->value;
                }
            }

            return $names;
        }

        if (!$value instanceof String_) {
            return [];
        }

        $names = [$value];

        foreach ($args as $arg) {
            if ($arg !== $first && $arg instanceof Arg && !$arg->unpack && !$arg->name instanceof Identifier && $arg->value instanceof String_) {
                $names[] = $arg->value;
            }
        }

        return $names;
    }

    /**
     * The state map `Model::factory($count, $state)` applies. Laravel uses `$count` as the state when it
     * is callable or an array, else `$state`; a string `$count` may be callable, so `$state` counts only
     * beside an absent or int/float/null `$count`.
     *
     * @return list<Expr>
     */
    private static function modelFactoryState(StaticCall $expr, StatementsSource $source): array
    {
        $count = self::dataArgument($expr->args, 'count');

        if ($count instanceof Arg && self::isMap($count->value)) {
            return [$count->value];
        }

        $state = self::dataArgument($expr->args, 'state', 1);

        if (!$state instanceof Arg || !self::isMap($state->value)) {
            return [];
        }

        if ($count instanceof Arg) {
            // An unknown type (no atomics) declines like a string or callable one.
            foreach ($source->getNodeTypeProvider()->getType($count->value)?->getAtomicTypes() ?? [null] as $atomic) {
                if (!$atomic instanceof TInt && !$atomic instanceof TFloat && !$atomic instanceof TNull) {
                    return [];
                }
            }
        }

        return [$state->value];
    }

    /** @psalm-mutation-free */
    private static function isMap(Expr $value): bool
    {
        return $value instanceof Array_ || ($value instanceof ArrowFunction && $value->expr instanceof Array_);
    }

    /**
     * Best-effort guess: is this file a Laravel migration? Recognised by either universal signal,
     * without resolving the app's exact migration paths: the migrator's `YYYY_MM_DD_HHMMSS_` filename
     * prefix (every `php artisan make:migration`), or a `migrations` directory in the path. Either is a
     * near-certain migration; a stray match only over-suppresses this always-on rule — the safe
     * direction for a false-positive guard. See {@see UnknownModelAttribute} docs.
     *
     * @psalm-pure
     */
    public static function isMigrationFile(string $filePath): bool
    {
        return \preg_match('#^\d{4}_\d{2}_\d{2}_\d{6}_#', \basename($filePath)) === 1
            || \str_contains(\str_replace('\\', '/', $filePath), '/migrations/');
    }

    /**
     * The raw (original-case) keys naming no allowed attribute, in input order. Pure verdict; the
     * gate, receiver resolution, and allowed-set build happen in the caller. Each key matches through
     * {@see EloquentModelMethods::accessorPropertyKey()} (`fullName` clears `full_name`); a JSON-path
     * key matches by its base column. A key normalizing to null is treated as known, never flagged.
     *
     * @param array<non-empty-lowercase-string, true> $allowedKeys
     * @param list<string>                            $rawKeys
     *
     * @return list<string>
     *
     * @psalm-pure
     */
    public static function unknownKeys(array $allowedKeys, array $rawKeys): array
    {
        $unknown = [];

        foreach ($rawKeys as $rawKey) {
            // Validate the base column of a JSON path, not the whole `column->a->b` string. strstr()
            // returns the segment before the first `->`, or false when the key has none.
            $base = \strstr($rawKey, '->', true);
            $normalized = EloquentModelMethods::accessorPropertyKey($base === false ? $rawKey : $base);

            if ($normalized !== null && !isset($allowedKeys[$normalized])) {
                $unknown[] = $rawKey;
            }
        }

        return $unknown;
    }

    /**
     * The recognized attribute keys for the model, normalized for case- and separator-insensitive
     * matching. Unions three sources so an always-on rule does not flag legitimately-assignable keys:
     * the registry's {@see ModelMetadata::knownProperties()}, the model's `$fillable`, and the model's
     * Psalm pseudo-properties (`@property*` docblocks plus the plugin's synthesized write types).
     * `$withoutRelations` drops a name that is only a relation: it is never a stored attribute, so the
     * dirty/original checks report it, even when a `@property-read` documents it. The plugin's synthesized
     * write types cover relations, so that mode reads user `@property` getters only.
     *
     * @param ModelMetadata<Model> $metadata
     * @param class-string<Model>  $modelClass
     *
     * @return array<non-empty-lowercase-string, true>
     *
     * @psalm-mutation-free
     */
    private static function allowedKeys(ModelMetadata $metadata, string $modelClass, Codebase $codebase, bool $withoutRelations): array
    {
        // knownProperties() keys are already normalized through accessorPropertyKey(), so they are
        // admitted as-is; the $fillable and pseudo-property names below still need normalizing.
        $known = \array_fill_keys(\array_keys($metadata->knownProperties()), true);

        $relationOnly = [];

        if ($withoutRelations) {
            foreach ($metadata->knownProperties() as $name => $origins) {
                if ($origins->toList() === [PropertyOrigin::Relation]) {
                    unset($known[$name]);
                    $relationOnly[$name] = true;
                }
            }
        }

        // `$fillable` is an explicit "this name is mass-assignable" declaration, so a fillable entry
        // must never be flagged — even one the schema/cast/accessor parse did not surface (a JSON
        // column, a dynamic attribute). knownProperties() omits `$fillable` by design (there it is a
        // guard-list over columns); this consumer re-admits it. Pseudo-property names then cover user
        // `@property*` docblocks the registry does not fold.
        $pseudoNames = self::pseudoPropertyNames($modelClass, $codebase, !$withoutRelations);

        if ($relationOnly !== []) {
            // An IDE-helper `@property-read Collection<int, Post> $posts` documents the relation, not a stored attribute.
            $pseudoNames = \array_filter(
                $pseudoNames,
                static fn(string $name): bool => !isset($relationOnly[EloquentModelMethods::accessorPropertyKey($name) ?? '']),
            );
        }

        $rawNames = [...$metadata->fillable, ...$pseudoNames];

        foreach ($rawNames as $rawName) {
            $normalized = EloquentModelMethods::accessorPropertyKey($rawName);

            if ($normalized !== null) {
                $known[$normalized] = true;
            }
        }

        return $known;
    }

    /**
     * Property names from the model's pseudo-property storage (get and set), with the leading `$`
     * stripped. Covers user `@property` / `@property-read` / `@property-write` docblocks that the
     * registry does not fold, plus the plugin's own synthesized column/accessor/relation write
     * types (unless `$withSetTypes` is false). Returns raw names; the caller normalizes them.
     *
     * @param class-string<Model> $modelClass
     *
     * @return list<string>
     *
     * @psalm-mutation-free
     */
    private static function pseudoPropertyNames(string $modelClass, Codebase $codebase, bool $withSetTypes): array
    {
        try {
            $storage = $codebase->classlike_storage_provider->get(\strtolower($modelClass));
        } catch (\InvalidArgumentException) {
            return [];
        }

        $names = [];

        foreach (\array_keys($storage->pseudo_property_get_types) as $key) {
            $names[] = \ltrim($key, '$');
        }

        foreach ($withSetTypes ? \array_keys($storage->pseudo_property_set_types) : [] as $key) {
            $names[] = \ltrim($key, '$');
        }

        return $names;
    }

    /**
     * Resolve a static call to [model, receiver class named in the message, factory path], or null when
     * the class is not a (resolvable) Eloquent model or factory. `self` and `static` are resolved against
     * the enclosing class ({@see self::resolveClassName()}), or the idiomatic `static::create([...])` inside
     * a model method silently bypasses this rule.
     *
     * @return array{class-string<Model>, string, bool}|null
     */
    private static function staticReceiver(StaticCall $expr, string $lowerMethod, StatementsSource $source, Codebase $codebase): ?array
    {
        $className = $expr->class instanceof Name ? self::resolveClassName($expr->class, $source->getFQCLN()) : null;

        if ($className === null) {
            return null;
        }

        if ($lowerMethod === 'new') {
            $modelClass = ClassLineage::isA($codebase, $className, Factory::class)
                ? self::creationReceiverModel(new TNamedObject($className), $lowerMethod, $codebase)
                : null;

            return $modelClass === null ? null : [$modelClass, $className, true];
        }

        if (!self::isModelSubclass($className, $codebase)) {
            return null;
        }

        // Other static calls only ever target a Model; `Model::make()` is ModelMakeHandler's.
        if ($lowerMethod !== 'factory') {
            return isset(self::MASS_ASSIGNMENT_METHODS[$lowerMethod])
                || isset(self::LOOKUP_METHODS[$lowerMethod])
                || isset(self::COLUMN_METHODS[$lowerMethod])
                ? [$className, $className, false]
                : null;
        }

        // `Model::factory()` applies its map through `state()` on the factory it returns, which must be
        // a factory of this very model, reached through HasFactory's own `factory()`.
        if (self::declaresUserlandMethod($className, 'factory', ['factory'], [HasFactory::class], $codebase)) {
            return null;
        }

        $resolved = self::typeReceiver($source->getNodeTypeProvider()->getType($expr), 'state', $codebase);

        return $resolved !== null && $resolved[0] === $className ? [$className, $className, true] : null;
    }

    /**
     * Resolve a `Name` class reference to an FQCN. `self` / `static` resolve to the enclosing class;
     * `parent` is not resolved. Mirrors {@see UndefinedModelRelationHandler::resolveClassName()}.
     */
    private static function resolveClassName(Name $class, ?string $enclosingClass): ?string
    {
        if ($class->isSpecialClassName()) {
            return match ($class->toLowerString()) {
                'self', 'static' => $enclosingClass,
                default => null,
            };
        }

        // Psalm's name resolver stores the FQCN as a string on this attribute.
        /** @psalm-var ?string $resolved */
        $resolved = $class->getAttribute('resolvedName');

        return \is_string($resolved) ? $resolved : $class->toString();
    }

    /**
     * The argument for parameter `$paramName` at `$position`: positional at that index, or named wherever
     * it sits (`create(joining: [...], attributes: [...])`). Null when there is none, or on unpacking or a
     * first-class callable before it.
     *
     * @param array<array-key, \PhpParser\Node> $args
     *
     * @psalm-mutation-free
     */
    private static function dataArgument(array $args, string $paramName, int $position = 0): ?Arg
    {
        foreach ($args as $index => $arg) {
            if (!$arg instanceof Arg || $arg->unpack) {
                return null;
            }

            if ($arg->name instanceof Identifier ? $arg->name->name === $paramName : $index === $position) {
                return $arg;
            }
        }

        return null;
    }

    /**
     * Resolve the model a call on a receiver of this type fills, the receiver class to name in the
     * message, and whether it is a factory; null when the receiver is not unambiguously one Eloquent
     * model. Every atomic of the type must be that same model (the original Model path) or a receiver of
     * one kind (Builder/relation, or factory) projecting to that same model; a union mixing in `null`,
     * another type, a different model, or receivers of different kinds is skipped to avoid a false
     * positive. Mirrors {@see ImplicitQueryBuilderCallHandler}.
     *
     * @return array{class-string<Model>, string, bool}|null
     */
    private static function typeReceiver(?Union $receiverType, string $lowerMethod, Codebase $codebase): ?array
    {
        if (!$receiverType instanceof Union) {
            return null;
        }

        $modelClass = null;
        $receiverClass = '';
        $receiverKind = null;

        foreach ($receiverType->getAtomicTypes() as $atomicType) {
            if (!$atomicType instanceof TNamedObject) {
                return null;
            }

            if (self::isModelSubclass($atomicType->value, $codebase)) {
                $kind = 'model';
                // A many-to-many result is `Tag&object{pivot: ...}`: `pivot` / `as()` names are loaded relations.
                $candidate = isset(self::MASS_ASSIGNMENT_METHODS[$lowerMethod])
                    || isset(self::LOOKUP_METHODS[$lowerMethod])
                    || (isset(self::ATTRIBUTE_KEY_METHODS[$lowerMethod]) && $atomicType->extra_types === [])
                    ? $atomicType->value
                    : null;
            } else {
                $kind = ClassLineage::isA($codebase, $atomicType->value, Factory::class) ? 'factory' : 'creation';
                $candidate = self::creationReceiverModel($atomicType, $lowerMethod, $codebase);
            }

            if (
                $candidate === null
                || ($receiverKind !== null && $receiverKind !== $kind)
                || ($modelClass !== null && $modelClass !== $candidate)
            ) {
                return null;
            }

            $modelClass = $candidate;
            $receiverKind = $kind;
            $receiverClass = $receiverClass === '' ? $atomicType->value : $receiverClass;
        }

        return [$modelClass, $receiverClass, $receiverKind === 'factory'];
    }

    /**
     * The model a Builder/relation/factory receiver fills through `$lowerMethod`, projected from the
     * receiver's `TModel` / `TRelatedModel` ({@see CREATION_RECEIVERS}). Null (decline) when the method is
     * not on that receiver's allowlist, the receiver is an intersection, or the template does not project
     * to exactly one concrete Model subclass (unresolved template, `Model` itself, union, no `@extends`).
     *
     * @return class-string<Model>|null
     */
    private static function creationReceiverModel(TNamedObject $atomic, string $lowerMethod, Codebase $codebase): ?string
    {
        if ($atomic->extra_types !== []) {
            return null;
        }

        foreach (self::CREATION_RECEIVERS as $ancestor => [$template, $methods]) {
            if (!isset($methods[$lowerMethod]) || !ClassLineage::isA($codebase, $atomic->value, $ancestor)) {
                continue;
            }

            // A method only a stub declares (the plugin's `Factory::makeMany()` on Laravel 12, or a user stub
            // of a `BelongsToMany` macro) runs through `__call()` at runtime.
            if (!\method_exists($ancestor, $lowerMethod)) {
                return null;
            }

            $scanned = self::scannedMethods($ancestor, $lowerMethod);

            if (self::declaresUserlandMethod($atomic->value, $lowerMethod, $scanned, self::TRUSTED_RECEIVER_DECLARERS, $codebase)) {
                return null;
            }

            $projected = ClassLineage::projectedTemplate($codebase, $atomic, $ancestor, $template);

            // `Builder<Post&ChildPost>`: the strict-one-model check reads only the head class, which
            // would validate against Post's columns while the call fills the narrower type.
            foreach ($projected?->getAtomicTypes() ?? [] as $projectedAtomic) {
                if ($projectedAtomic instanceof TNamedObject && $projectedAtomic->extra_types !== []) {
                    return null;
                }
            }

            $modelClass = ModelPropertyResolver::extractExactlyOneModelFromUnion($projected, $codebase);

            // The unbound `Model` is what a generic bound degrades to, never a model whose columns exist.
            if ($modelClass === null || $modelClass === Model::class) {
                return null;
            }

            return $ancestor === Factory::class && self::factoryNamesOtherModel($atomic->value, $modelClass, $codebase)
                ? null
                : $modelClass;
        }

        return null;
    }

    /**
     * The methods whose userland override makes the keys of `$lowerMethod` unprovable. The lookup methods run
     * through `create()`, never the other way round, so an override of one matters to that family only.
     *
     * @param key-of<self::CREATION_RECEIVERS> $receiver
     *
     * @return list<lowercase-string>
     *
     * @psalm-pure
     */
    private static function scannedMethods(string $receiver, string $lowerMethod): array
    {
        [, $methods, $hooks] = self::CREATION_RECEIVERS[$receiver];

        if (!isset(self::LOOKUP_METHODS[$lowerMethod])) {
            $methods = \array_diff_key($methods, self::LOOKUP_METHODS);
        }

        /** @var list<lowercase-string> $names the allowlist keys are lowercase literals */
        $names = \array_keys($methods);

        return [...$names, ...$hooks];
    }

    /**
     * Does the first source Laravel's `modelName()` reads fail to prove `$modelClass`? That source is the
     * factory's own `#[UseModel]`, else a `$model` default declared below Laravel's `Factory`; with neither,
     * the `TModel` binding is trusted. Only a literal class name proves it: a constant argument is not
     * resolved in storage, and a declared `class-string<X>` type bounds the default without naming it.
     */
    private static function factoryNamesOtherModel(string $factoryClass, string $modelClass, Codebase $codebase): bool
    {
        $storage = ClassLineage::storage($codebase, $factoryClass);

        foreach ($storage->attributes ?? [] as $attribute) {
            if (\strcasecmp($attribute->fq_class_name, self::USE_MODEL_ATTRIBUTE) === 0) {
                $argType = $attribute->args[0]->type ?? null;

                return !$argType instanceof Union || !self::namesModel($argType, $modelClass, $codebase);
            }
        }

        // Laravel's own `$model` is null; a subclass's default lives on the class that declares it.
        $declaring = $storage->declaring_property_ids['model'] ?? Factory::class;
        $property = \strcasecmp($declaring, Factory::class) === 0
            ? null
            : ClassLineage::storage($codebase, $declaring)->properties['model'] ?? null;

        if ($property === null || !$property->has_default) {
            return false;
        }

        // Psalm records the default in `suggested_type` only for a property with no declared type, so a
        // docblocked one (Laravel 8's `/** @var string */ protected $model = User::class;`) is read from source.
        if ($property->suggested_type instanceof Union) {
            return !self::namesModel($property->suggested_type, $modelClass, $codebase);
        }

        $named = self::sourceModelDefault($declaring, $property, $codebase);

        return $named === null || \strcasecmp(ClassLineage::canonicalName($codebase, $named), $modelClass) !== 0;
    }

    /**
     * The class a `$model` default names in source: `X::class` (`self::class` is the declaring class) or a
     * non-empty quoted name; null for anything else or an unreadable file. Memoized: each factory call site
     * would otherwise re-read the file.
     */
    private static function sourceModelDefault(string $declaring, PropertyStorage $property, Codebase $codebase): ?string
    {
        $key = \strtolower($declaring);
        // The language server reloads edited files without a plugin reset, so a memo could go stale there.
        $memoize = !$codebase->server_mode;

        if ($memoize && \array_key_exists($key, self::$sourceModelDefaults)) {
            return self::$sourceModelDefaults[$key];
        }

        $location = $property->location;

        try {
            $stmts = $location instanceof CodeLocation ? $codebase->getStatementsForFile($location->file_path) : [];
        } catch (\InvalidArgumentException|\UnexpectedValueException) {
            $stmts = [];
        }

        // Psalm locates a property at its name, so the start offset picks the declaring class's item.
        $item = (new NodeFinder())->findFirst(
            $stmts,
            static fn(Node $node): bool => $node instanceof PropertyItem
                && $node->name->getStartFilePos() === $location?->raw_file_start,
        );
        $default = $item instanceof PropertyItem ? $item->default : null;

        $named = match (true) {
            $default instanceof String_ && $default->value !== '' => $default->value,
            $default instanceof ClassConstFetch && $default->class instanceof Name
                && $default->name instanceof Identifier && $default->name->toLowerString() === 'class'
                => self::resolveClassName($default->class, $declaring),
            default => null,
        };

        if ($memoize) {
            self::$sourceModelDefaults[$key] = $named;
        }

        return $named;
    }

    /**
     * Is every atomic a literal class name (`Post::class` or a quoted `'App\Models\Post'`) of `$modelClass`?
     *
     * @psalm-mutation-free
     */
    private static function namesModel(Union $type, string $modelClass, Codebase $codebase): bool
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            if (
                !$atomic instanceof TLiteralString
                || \strcasecmp(ClassLineage::canonicalName($codebase, $atomic->value), $modelClass) !== 0
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Does a class outside `$trusted` declare something the call runs through? A userland override may map
     * or admit keys (`headline` → `title`, a virtual `custom_fields`), and Laravel's `createQuietly()` /
     * `createManyQuietly()` go through `create()` / `createMany()`, so one override makes every scanned
     * name's keys unprovable. Unreadable storage declines too.
     *
     * @param class-string           $class
     * @param list<lowercase-string> $scanned  methods (and delegated hooks) to scan
     * @param list<class-string>     $trusted
     * @psalm-mutation-free
     */
    private static function declaresUserlandMethod(string $class, ?string $calledMethod, array $scanned, array $trusted, Codebase $codebase): bool
    {
        try {
            $storage = $codebase->classlike_storage_provider->get($class);
        } catch (\InvalidArgumentException|UnpopulatedClasslikeException) {
            return true;
        }

        $declaringClasses = [];

        foreach ($scanned as $method) {
            $declaring = $storage->declaring_method_ids[$method] ?? null;

            if ($declaring instanceof MethodIdentifier) {
                $declaringClasses[$method] = $declaring->fq_class_name;
            }
        }

        return self::hasUserlandOverride($calledMethod, $declaringClasses, $scanned, $trusted);
    }

    /**
     * Pure verdict over the declaring class of each scanned method. A given called method must be declared
     * by a trusted class (else its behaviour is unknown: decline). Every other scanned name declines only
     * when it IS declared by an untrusted class; an absent name is ignored — BelongsToMany's `*Quietly`
     * methods do not exist at the Laravel 12.x floor (nor `forceCreate*` before 13.39), and their absence
     * is not an override.
     *
     * @param array<lowercase-string, string> $declaringClasses declaring class per scanned name; absent names omitted
     * @param list<lowercase-string>          $scanned
     * @param list<class-string>              $trusted
     *
     * @psalm-pure
     */
    public static function hasUserlandOverride(?string $calledMethod, array $declaringClasses, array $scanned, array $trusted): bool
    {
        if ($calledMethod !== null && !self::isTrustedDeclarer($declaringClasses[$calledMethod] ?? null, $trusted)) {
            return true;
        }

        foreach ($scanned as $method) {
            if (isset($declaringClasses[$method]) && !self::isTrustedDeclarer($declaringClasses[$method], $trusted)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<class-string> $trusted
     *
     * @psalm-pure
     */
    private static function isTrustedDeclarer(?string $declaringClass, array $trusted): bool
    {
        if ($declaringClass === null) {
            return false;
        }

        foreach ($trusted as $class) {
            if (\strcasecmp($class, $declaringClass) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @psalm-assert-if-true class-string<Model> $className
     *
     * Not marked mutation-free: Psalm 6's Codebase::classExists()/classExtends()
     * are not annotated mutation-free, unlike Psalm 7.
     */
    private static function isModelSubclass(string $className, Codebase $codebase): bool
    {
        if ($className === Model::class) {
            return true;
        }

        if (!$codebase->classExists($className)) {
            return false;
        }

        // classExtends throws InvalidArgumentException on missing/aliased storage and
        // UnpopulatedClasslikeException when storage exists but is not populated yet. Either way the
        // subclass link can't be proven → treat as not a model. Mirrors ImplicitQueryBuilderCallHandler.
        try {
            return $codebase->classExtends($className, Model::class);
        } catch (\InvalidArgumentException|UnpopulatedClasslikeException) {
            return false;
        }
    }

    /** @psalm-pure */
    private static function shortClassName(string $fqcn): string
    {
        $pos = \strrpos($fqcn, '\\');

        return $pos !== false ? \substr($fqcn, $pos + 1) : $fqcn;
    }
}
