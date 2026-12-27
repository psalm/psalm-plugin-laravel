<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Foundation\Testing\Attributes\SetUp;
use Illuminate\Foundation\Testing\Attributes\TearDown;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Orchestra\Testbench\Attributes\Define;
use Orchestra\Testbench\Attributes\DefineDatabase;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use Orchestra\Testbench\Attributes\DefineRoute;
use Orchestra\Testbench\TestCase as TestbenchTestCase;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

final class OnlyFromTestHook {}

final class OnlyFromDeadTestHook {}

trait UsesRows
{
    protected function setUpUsesRows(): void
    {
        \assert(\class_exists(OnlyFromTestHook::class));
    }

    public function tearDownUsesRows(): void {}

    #[SetUp]
    public function prepareRows(): void {}

    #[TearDown]
    protected function cleanUpRows(): void {}

    #[\illuminate\foundation\testing\attributes\setup]
    public function prepareInLowerCase(): void {}

    /** Laravel discards the result. */
    #[SetUp]
    public function prepareWithResult(): int
    {
        return 1;
    }

    #[SetUp]
    public function overriddenRows(): void {}

    #[SetUp]
    private function promotedRows(): void {}

    #[SetUp]
    private function privateRows(): void {}

    public function neverCalledRows(): void {}
}

trait UsesNestedRows
{
    protected function setUpUsesNestedRows(): void {}

    #[TearDown]
    public function cleanUpNestedRows(): void {}
}

trait ComposesRows
{
    use UsesNestedRows;
}

/** Declares no hook: the classes that use it do. */
trait UsesParentRows {}

trait UsesPrivateRows {}

abstract class BaseLaravelTest extends LaravelTestCase
{
    use UsesParentRows;
}

final class HookedLaravelTest extends BaseLaravelTest
{
    use ComposesRows;
    use UsesPrivateRows;
    use UsesRows {
        promotedRows as protected;
    }

    protected function setUpUsesParentRows(): void {}

    public function overriddenRows(): void {}

    private function setUpUsesPrivateRows(): void {}

    /** There is no such trait. */
    protected function setUpGhostRows(): void {}

    protected function tearDownGhostRows(): void {}

    /** Laravel reads the attribute from the methods of traits only. */
    #[SetUp]
    public function prepareOutsideTrait(): void {}

    #[DefineEnvironment('environmentOfLaravelTest')]
    public function testWithTestbenchAttribute(): void {}

    protected function environmentOfLaravelTest(): void {}
}

trait UsesDeadRows {}

final class UnreferencedLaravelTest extends LaravelTestCase
{
    use UsesDeadRows;

    protected function setUpUsesDeadRows(): void
    {
        \assert(\class_exists(OnlyFromDeadTestHook::class));
    }
}

trait UsesUnitRows
{
    protected function setUpUsesUnitRows(): void {}

    protected function tearDownUsesUnitRows(): void {}

    #[SetUp]
    public function prepareUnitRows(): void {}
}

/** Neither Laravel nor Testbench runs it. */
#[DefineEnvironment('classEnvironmentOfUnitTest')]
final class PlainUnitTest extends PHPUnitTestCase
{
    use UsesUnitRows;

    #[DefineEnvironment('environmentOfUnitTest')]
    #[DefineDatabase('databaseOfUnitTest')]
    #[DefineRoute('routesOfUnitTest')]
    #[Define('env', 'definedOfUnitTest')]
    public function testWithTestbenchAttributes(): void {}

    protected function classEnvironmentOfUnitTest(): void {}

    protected function environmentOfUnitTest(): void {}

    protected function databaseOfUnitTest(): void {}

    protected function routesOfUnitTest(): void {}

    protected function definedOfUnitTest(): void {}
}

trait UsesPackageRows
{
    protected function setUpUsesPackageRows(): void {}

    protected function tearDownUsesPackageRows(): void {}

    /** Testbench does not read the attribute. */
    #[SetUp]
    public function preparePackageRows(): void {}
}

#[DefineEnvironment('environmentOfParent')]
abstract class BasePackageTest extends TestbenchTestCase {}

#[Define('db', 'databaseOfClass')]
#[DefineDatabase('invalidClassTarget')]
final class HookedPackageTest extends BasePackageTest
{
    use UsesPackageRows;

    #[DefineEnvironment('usesMySql')]
    #[DefineDatabase(defer: false, method: 'createTables')]
    #[DefineRoute('ADMINROUTES')]
    #[Define('ENV', 'definedEnvironment')]
    #[Define(method: 'definedRoutes', group: 'route')]
    #[Define('unknown', 'definedUnknownGroup')]
    #[DefineEnvironment('privateEnvironment')]
    public function testWithAttributes(): void {}

    protected function environmentOfParent(): void {}

    protected function databaseOfClass(): void {}

    /** `DefineDatabase` is an attribute for methods: Testbench skips it here. */
    protected function invalidClassTarget(): void {}

    protected function usesMySql(): void {}

    public function createTables(): void {}

    protected function adminRoutes(): void {}

    protected function definedEnvironment(): void {}

    protected function definedRoutes(): void {}

    protected function definedUnknownGroup(): void {}

    private function privateEnvironment(): void {}

    protected function neverDefined(): void {}
}

/** @return list<string> */
function consumeTestCases(): array
{
    return [HookedLaravelTest::class, PlainUnitTest::class, HookedPackageTest::class];
}
