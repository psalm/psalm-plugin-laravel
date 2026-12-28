<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Eloquent;

use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use Psalm\Codebase;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\LaravelPlugin\Handlers\Magic\ReturnTypeResolver;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Intercepts Model's @mixin Builder<static> fluent calls after Builder stubs use $this/static.
 *
 * Psalm binds $this/static in mixin-reached methods to the mixin host, so without this
 * Customer::where() and (new Customer())->where() would be typed as Customer&static.
 * A receiver typed as the base Model, or as a `T of Model`, is answered by the Model::class registration, for the
 * methods of the query builder too.
 *
 * If another non-Eloquent forwarding domain is added later, this logic could move behind a
 * ForwardingRule callback instead. Keeping it here is the smaller step while Eloquent is the
 * only model-builder host with this behavior.
 */
final class ModelBuilderMixinHandler implements MethodReturnTypeProviderInterface
{
    private const MODEL_FQN_LOWER = 'illuminate\\database\\eloquent\\model';

    /**
     * Cache: class name → whether it is an Eloquent model.
     *
     * @var array<lowercase-string, bool>
     */
    private static array $modelClassCache = [];

    public static function init(): void
    {
        self::$modelClassCache = [];
    }

    /**
     * @return list<string>
     * @psalm-pure
     */
    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [Builder::class, Model::class];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $source = $event->getSource();

        if (!$source instanceof StatementsAnalyzer) {
            return null;
        }

        $codebase = $source->getCodebase();
        $methodName = $event->getMethodNameLowercase();

        if ($event->getFqClasslikeName() === Model::class) {
            return self::baseModelReturnType($event, $source, $codebase);
        }

        if (!ReturnTypeResolver::targetClassMethodReturnsSelf($codebase, Builder::class, $methodName)) {
            return null;
        }

        $stmt = $event->getStmt();
        $callerType = $stmt instanceof MethodCall ? $source->getNodeTypeProvider()->getType($stmt->var) : null;

        if (self::callerIsEloquentBuilderContract($callerType)) {
            return new Union([
                new TGenericObject(Builder::class, [
                    new Union([new TNamedObject(Model::class)]),
                ]),
            ]);
        }

        $modelClass = self::extractModelClassFromMixinCaller($event, $codebase, $callerType);

        if ($modelClass === null) {
            return null;
        }

        return new Union([ModelMethodHandler::resolvedBuilderTypeFor($modelClass, $codebase)]);
    }

    /**
     * A fluent builder call on a bare Model, or on a `T of Model`, which keeps its `T`.
     *
     * Psalm asks the provider of the receiver class before those of its mixins, once per member of a union receiver,
     * so this never replaces the type of another member (`Model|Builder<User>`), as a Query\Builder registration would.
     */
    private static function baseModelReturnType(
        MethodReturnTypeProviderEvent $event,
        StatementsAnalyzer $source,
        Codebase $codebase,
    ): ?Union {
        $methodName = $event->getMethodNameLowercase();

        // `with()` and `newQuery()` are the model's own methods.
        if (
            (!ReturnTypeResolver::targetClassMethodReturnsSelf($codebase, Builder::class, $methodName)
                && !ReturnTypeResolver::targetClassMethodReturnsSelf($codebase, QueryBuilder::class, $methodName))
            || $codebase->methodExists(new MethodIdentifier(Model::class, $methodName))
        ) {
            return null;
        }

        $stmt = $event->getStmt();
        $receiver = $stmt instanceof MethodCall ? $source->getNodeTypeProvider()->getType($stmt->var) : null;
        $models = [];

        foreach ($receiver?->getAtomicTypes() ?? [] as $type) {
            if (($type instanceof TTemplateParam ? $type->as : $type)->getId() === Model::class) {
                $models[] = $type;
            }
        }

        return new Union([
            new TGenericObject(Builder::class, [new Union($models ?: [new TNamedObject(Model::class)])]),
        ]);
    }

    /**
     * Laravel's Builder contract is an empty @mixin host. When fluent methods are
     * resolved through that mixin, returning static would bind the chain back to the
     * empty interface and hide concrete Builder methods such as whereNull().
     *
     * @psalm-pure
     */
    private static function callerIsEloquentBuilderContract(?Union $callerType): bool
    {
        if (!$callerType instanceof Union) {
            return false;
        }

        foreach ($callerType->getAtomicTypes() as $atomicType) {
            if (
                $atomicType instanceof TNamedObject
                && \strtolower($atomicType->value) === \strtolower(BuilderContract::class)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return class-string<Model>|null
     */
    private static function extractModelClassFromMixinCaller(
        MethodReturnTypeProviderEvent $event,
        Codebase $codebase,
        ?Union $callerType,
    ): ?string {
        $stmt = $event->getStmt();

        if ($stmt instanceof StaticCall) {
            $calledClass = $event->getCalledFqClasslikeName();

            if (\is_string($calledClass) && self::isModelClass($codebase, $calledClass)) {
                return $calledClass;
            }

            return null;
        }

        if (!$callerType instanceof Union) {
            return null;
        }

        foreach ($callerType->getAtomicTypes() as $atomicType) {
            if ($atomicType instanceof TNamedObject && self::isModelClass($codebase, $atomicType->value)) {
                return $atomicType->value;
            }
        }

        return null;
    }

    /**
     * @psalm-assert-if-true class-string<Model> $className
     */
    private static function isModelClass(Codebase $codebase, string $className): bool
    {
        $classNameLower = \strtolower($className);

        if (\array_key_exists($classNameLower, self::$modelClassCache)) {
            return self::$modelClassCache[$classNameLower];
        }

        if ($classNameLower === self::MODEL_FQN_LOWER) {
            return self::$modelClassCache[$classNameLower] = true;
        }

        try {
            return self::$modelClassCache[$classNameLower] = ($codebase->classOrInterfaceExists($className)
                && $codebase->classExtends($className, Model::class));
        } catch (\Psalm\Exception\UnpopulatedClasslikeException|\InvalidArgumentException) {
            return self::$modelClassCache[$classNameLower] = false;
        }
    }
}
