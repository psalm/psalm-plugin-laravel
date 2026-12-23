<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class UndefinedArgCommand extends Command
{
    /** @var string */
    protected $signature = 'test:undefined {email}';

    public function handle(): int
    {
        // This argument is not defined in the signature — should emit InvalidConsoleArgumentName
        $this->argument('nonexistent'); // error: InvalidConsoleArgumentName "Argument 'nonexistent' is not defined in UndefinedArgCommand's signature"

        // This option is not defined in the signature — should emit InvalidConsoleOptionName
        $this->option('nonexistent'); // error: InvalidConsoleOptionName "Option 'nonexistent' is not defined in UndefinedArgCommand's signature"

        return 0;
    }
}
?>
