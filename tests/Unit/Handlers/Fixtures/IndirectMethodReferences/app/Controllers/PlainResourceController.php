<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Controllers;

/** The skeleton's base controller extends nothing, so only the class name tells that this is a controller. */
final class PlainResourceController
{
    private string $readByShow = 'plain';

    public function __construct(InjectedIntoPlainController $dependency)
    {
        \assert(\is_object($dependency));
    }

    public function show(): string
    {
        return $this->readByShow;
    }

    /** No resource action. */
    public function export(): void {}
}

final class InjectedIntoPlainController
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class UnroutedController
{
    public function index(): void {}
}

final class ResourceWithoutSuffix
{
    public function index(): void {}
}
