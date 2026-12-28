<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Controllers;

use Illuminate\Routing\Controller;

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

/** Named only by `Class@method` route strings. */
final class StringRoutedAction
{
    private string $readByExport = 'plain';

    public function __construct(InjectedIntoStringRouted $dependency)
    {
        \assert(\is_object($dependency));
    }

    public function export(StringActionParameter $parameter): string
    {
        \assert(\is_object($parameter));

        return $this->readByExport . $this->calledByExport();
    }

    public function getImage(): string
    {
        return 'image';
    }

    private function calledByExport(): string
    {
        return 'export';
    }

    private function privateOnly(): void {}
}

final class InjectedIntoStringRouted
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class StringActionParameter
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class IlluminateRoutedAction extends Controller
{
    public function show(): void {}
}

/** Its actions are named by `Route::controller()` group routes. */
final class GroupRouted
{
    private string $readByCategory = 'plain';

    public function category(): string
    {
        return $this->readByCategory;
    }

    public function untouched(): void {}

    private function hidden(): void {}
}
