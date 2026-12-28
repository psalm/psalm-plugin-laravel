<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Container;

final class ResolvedByApp
{
    public function __construct(AutowiredIntoResolved $dependency)
    {
        \assert(\is_object($dependency));
    }
}

final class AutowiredIntoResolved
{
    public function __construct(NestedIntoResolved $dependency)
    {
        \assert(\is_object($dependency));
    }
}

final class NestedIntoResolved
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByResolve
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByMake
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByMakeWith
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByGet
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByFacadeMake
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByFacadeMakeWith
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByFacadeGet
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedInClosure
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedInArrowFunction
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedInFunction
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedAtTopLevel
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedInTopLevelClosure
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedByDeadMethod
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ResolvedInDeadClosure
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class OnlyMentioned
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class OnlyPassedToBound
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class NeverResolved
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class PrivateConstructorService
{
    private function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class ProtectedConstructorService
{
    protected function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

abstract class ResolvedAsStatic
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }

    public static function make(): static
    {
        return app(static::class);
    }
}

final class ResolvedAsStaticChild extends ResolvedAsStatic {}
