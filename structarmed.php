<?php

declare(strict_types=1);

use Boundwize\StructArmed\Architecture;
use Boundwize\StructArmed\Preset\Preset;
use Boundwize\StructArmed\Preset\Presets\CodeQualityPreset;
use Boundwize\StructArmed\Preset\Presets\Psr4Preset;
use Boundwize\StructArmed\Rule\Rules\Class_\MustBeFinalRule;

return Architecture::define()
    ->withPresets(Preset::PSR4(), Preset::CODEQUALITY(), Preset::YAGNI())
    ->layer('Plugin', 'src/Plugin.php')
    ->layer('Blade', 'src/Blade/')
    ->layer('Bootstrap', 'src/Bootstrap/')
    ->layer('Cli', 'src/Cli/')
    ->layer('Config', 'src/Config/')
    ->layer('ErrorReporting', 'src/ErrorReporting/')
    ->layer('Handlers', 'src/Handlers/')
    ->layer('Internal', 'src/Internal/')
    ->layer('Issues', 'src/Issues/')
    ->layer('Stubs', 'src/Stubs/')
    ->ruleset([
        // leaves
        'Config' => [],
        'Issues' => [],

        'Bootstrap' => ['Internal'],
        'Stubs' => ['Internal'],
        'Internal' => ['Issues'],
        'Blade' => ['Handlers', 'Internal', 'Issues'],
        'Handlers' => ['Blade', 'Bootstrap', 'Internal', 'Issues', 'Stubs'],
        'ErrorReporting' => ['Blade', 'Bootstrap', 'Config', 'Internal'],

        // entry points
        'Plugin' => ['+Handlers', 'Config', 'ErrorReporting'],
        'Cli' => ['Plugin', 'Blade', 'Bootstrap', 'Config'],
    ])
    // Blade uses the view-call and view-data helpers of Handlers/Views, whose handlers in turn use Blade's contracts and registries (one feature in two directories)
    ->forbidCircularDependencies(except: ['Blade' => 'Handlers'])
    ->rule('classes.must_be_final', new MustBeFinalRule(Psr4Preset::SOURCE_LAYER))
    ->skip([
        '*/tests/Application',
        '*/tests/psalm/*',
        '*/tests/Unit/*/Fixtures/*',
        '*/tests/Unit/Handlers/Eloquent/Schema/migrations/*',

        // multiple classes in single file
        Psr4Preset::CLASSES_MUST_MATCH_COMPOSER => [
            '*/tests/Unit/Handlers/Rules/NoEnvOutsideConfigHandlerTest.php',
            '*/tests/Unit/Handlers/Views/MissingViewHandlerTest.php',
            '*/tests/Unit/PluginInvocationStateTest.php',
            '*/tests/Unit/Providers/MacroRegistryTest.php',
        ],

        // closures that must stay bindable: `bindDirective()` rebinds its handler to the compiler,
        // and the provider fixture exists to register closures bound to the provider instance
        CodeQualityPreset::ANONYMOUS_FUNCTIONS_MUST_BE_STATIC => [
            '*/tests/Unit/Blade/CompilerEnvironmentTest.php',
            '*/tests/Unit/Blade/ProviderBoundDirectives.php',
        ],
    ]);
