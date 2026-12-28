<?php declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Console\Kernel;
use function Psalm\Testing\assertType;

// $this is the bound ClosureCommand inside routes/console.php callbacks.
Artisan::command('inspire', function (): void {
    $this->comment('Display an inspiring quote');
    assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
    $this->info('done');
    // unknown signature (non-global names) → no false InvalidConsole*Name
    $this->argument('target');
    $this->option('frequency');
})->purpose('Display an inspiring quote');

// arrow fn: declared return proves $this is the bound ClosureCommand (a wrong
// or mixed $this would trip InvalidReturnStatement here).
Artisan::command('inspire-arrow', fn (): \Illuminate\Foundation\Console\ClosureCommand => $this);

// \Artisan global alias
\Artisan::command('inspire-alias', function (): void {
    $this->comment('x');
    assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
});

// named-argument form: callback identified by name, not position
Artisan::command(signature: 'inspire-named', callback: function (): void {
    $this->comment('x');
    assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
});

// first-class callable: no callback argument to bind, the signature stays intact
$factory = Artisan::command(...);
$factory('first-class', static function (): void {});
assertType('\\Closure(string, \\Closure):\\Illuminate\\Foundation\\Console\\ClosureCommand', $factory);

// Instance form on the concrete Kernel: the callback is bound to a ClosureCommand too.
function kernel_command(Kernel $kernel): void
{
    $command = $kernel->command('inspire', function (): void {
        $this->comment('x');
        assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
    });

    $command->purpose('x');
    assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $command);

    $kernel->command('inspire-arrow', fn (): \Illuminate\Foundation\Console\ClosureCommand => $this);
    $kernel->command(callback: function (): void {
        $this->info('x');
    }, signature: 'inspire-named');
}

// A static closure cannot be rebound at runtime, so $this stays an error.
function kernel_command_static(Kernel $kernel): void
{
    $kernel->command('inspire-static', static function (): void {
        $this->comment('x'); // error: InvalidScope "Invalid reference to $this in a static context"
    });
}

// Named arguments in swapped order on the facade.
Artisan::command(callback: function (): void {
    $this->comment('x');
    assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
}, signature: 'inspire-swapped');

// static closures (function + fn) can't be rebound → $this still errors
// (@param-closure-this does not apply to static closures, matching runtime).
Artisan::command('inspire', static function (): void {
    $this->comment('x'); // error: InvalidScope "Invalid reference to $this in a static context"
});

Artisan::command('inspire-fn', static fn (): mixed => $this->comment('x')); // error: InvalidScope "Invalid reference to $this in a static context"
?>
