<?php

declare(strict_types=1);

use Rector\CodingStyle\Rector\String_\UseClassKeywordForClassNameResolutionRector;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths(['bin', 'src', 'tests', 'tools'])
    ->withRootFiles()
    ->withSkip([
        'tests/Unit/Handlers/Eloquent/Schema/migrations',
        '*/Fixtures/*', // Analysis inputs, not plugin source: their exact shape is what the tests assert (e.g. reordered named arguments, untyped closures), and some hold gitignored files Laravel writes when a fixture app boots.
        'tests/Type/app/bootstrap/cache', // Laravel writes packages.php/services.php here when the type tests boot the app.
        'bin/ci', // Standalone procedural scripts, not part of the analysed plugin surface. Rector rewrote every `report(...)` call here down to a single argument while leaving the 5-parameter declaration untouched, so the auto-fix workflow committed a file that fatals on load.
        'tests/Type/macro-fixtures-vendor-style.php', // The vendor-style macro fixture (PR #991 + PR #994) deliberately exercises closures without native return types or docblock `@return` so the AST-scan + body-inference paths are the only sources of narrowing.
        \Rector\PHPUnit\CodeQuality\Rector\FuncCall\AssertFuncCallToPHPUnitAssertRector::class => ['tests/*'], //  Rewrites `assert($x instanceof Foo)` inside test classes to `Assert::assertInstanceOf(...)`,  the two are not equivalent
        \Rector\PHPUnit\CodeQuality\Rector\MethodCall\AssertEmptyNullableObjectToAssertInstanceofRector::class => ['tests/*'],
        // `use A, B { A::m insteadof B; }` must stay one block: splitting it fatals and drops the precedence under test.
        \Rector\CodingStyle\Rector\Use_\SeparateMultiUseImportsRector::class => ['tests/Application/app/Services/ReversedForwardingService.php'],
        \Rector\DeadCode\Rector\ClassMethod\RemoveParentDelegatingClassMethodRector::class => ['tests/*'], // GetKeyOverrideModel
        // The class of `Codebase::$taint_flow_graph` is internal to Psalm, so the check stays a comparison with null.
        \Rector\CodeQuality\Rector\If_\ExplicitNullableObjectInstanceRector::class => ['src/Handlers/Collections/CollectionTaintFlowHandler.php'],
        // Drops the empty `bootstrap()` of the anonymous no-op HandleExceptions bootstrapper; Laravel calls it at boot.
        \Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector::class => ['src/Bootstrap/ApplicationProvider.php'],
    ])
    ->withPhpVersion(PhpVersion::PHP_82)
    ->withDowngradeSets(php82: true)
    ->withPreparedSets(deadCode: true, codeQuality: true, codingStyle: true, typeDeclarations: true, phpunitCodeQuality: true)
    ->withSkip([
        StringClassNameToClassConstantRector::class, // analyzed classes are not always auto-loaded
        UseClassKeywordForClassNameResolutionRector::class, // analyzed classes are not always auto-loaded
    ]);
