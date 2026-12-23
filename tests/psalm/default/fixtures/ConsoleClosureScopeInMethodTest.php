<?php declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;

// Called inside a method: $this is ClosureCommand in the callback, restored after.
class ConsoleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Artisan::command('inspire', function (): void {
                                                                                                
            $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
        });

        // restored
                                                                                           
        $this->commands([]); \Psalm\Testing\assertType('\\App\\Providers\\ConsoleServiceProvider&static', $this);
    }
}

// Regression: the $self override is scoped to the callback closure, NOT the whole
// Artisan::command() call — so self::/static:: in the *signature* argument resolve
// against the enclosing class, not ClosureCommand (would be UndefinedMethod).
class ConsoleSelfArgProvider extends ServiceProvider
{
    public function boot(): void
    {
        Artisan::command(self::sig(), function (): void {
                                                                                                
            $this->comment('x'); \Psalm\Testing\assertType('\\Illuminate\\Foundation\\Console\\ClosureCommand', $this);
        });

        Artisan::command(static::sig(), function (): void {
            $this->comment('y');
        });
    }

    private static function sig(): string
    {
        return 'do:thing';
    }
}
?>
