<?php declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Foundation\Console\Kernel;

// $this is the bound ClosureCommand inside routes/console.php callbacks. This file is not the app's
// routes/console.php, so its calls to ClosureCommand methods, all CLI-only, are reported (tests/Application
// covers that file).
Artisan::command('inspire', function (): void {
                                                                                        
    $this->comment('Display an inspiring quote'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::comment() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
    $this->info('done'); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::info() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
    // unknown signature (non-global names) → no false InvalidConsole*Name
    $this->argument('target'); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::argument() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
    $this->option('frequency'); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::option() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
})->purpose('Display an inspiring quote'); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::purpose() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"

// arrow fn: declared return proves $this is the bound ClosureCommand (a wrong
// or mixed $this would trip InvalidReturnStatement here).
Artisan::command('inspire-arrow', fn (): \Illuminate\Foundation\Console\ClosureCommand => $this);

// \Artisan global alias
\Artisan::command('inspire-alias', function (): void {
                                                                                        
    $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::comment() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
});

// named-argument form: callback identified by name, not position
Artisan::command(signature: 'inspire-named', callback: function (): void {
                                                                                        
    $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::comment() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
});

// first-class callable: no callback argument to bind, the signature stays intact
$factory = Artisan::command(...);
                                                                                                                  
$factory('first-class', static function (): void {}); \Psalm\Testing\assertType('\\Closure(string, \\Closure):\\Illuminate\\Foundation\\Console\\ClosureCommand', $factory);

// Instance form on the concrete Kernel: the callback is bound to a ClosureCommand too.
function kernel_command(Kernel $kernel): void
{
    $command = $kernel->command('inspire', function (): void {
                                                                                            
        $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::comment() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
    });

                                                                                           
    $command->purpose('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $command); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::purpose() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"

    $kernel->command('inspire-arrow', fn (): \Illuminate\Foundation\Console\ClosureCommand => $this);
    $kernel->command(callback: function (): void {
        $this->info('x'); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::info() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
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
                                                                                        
    $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this); // error: CliOnlyCall "The method Illuminate\Foundation\Console\ClosureCommand::comment() only runs from the command line (@psalm-cli-only), but this code may run outside of it: mark it @psalm-cli-only too, or check that PHP_SAPI === 'cli' first"
}, signature: 'inspire-swapped');

// static closures (function + fn) can't be rebound → $this still errors
// (@param-closure-this does not apply to static closures, matching runtime).
Artisan::command('inspire', static function (): void {
    $this->comment('x'); // error: InvalidScope "Invalid reference to $this in a static context"
});

Artisan::command('inspire-fn', static fn (): mixed => $this->comment('x')); // error: InvalidScope "Invalid reference to $this in a static context"
?>
