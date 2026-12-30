<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use function Psalm\Testing\assertType;

class ExampleCommand extends Command
{
    /** @var string */
    protected $signature = 'example:run
        {email : The user email}
        {role? : Optional role}
        {name=World : Optional arg with default}
        {tags?* : Tags array}
        {--F|force : Force flag}
        {--limit= : Value-accepting option}
        {--format=json : Value-accepting option with default}
        {--ids=* : Array option}
        {--only=*a,b : Array option with default}
    ';

    public function handle(): int
    {
        // Required scalar argument → string
        $_email = $this->argument('email');

        // Optional scalar argument without default → string|null
        $_role = $this->argument('role');
        assertType('string', $_email);

        // Optional scalar argument with default → string (never null)
        $_name = $this->argument('name');
        assertType('null|string', $_role);

        // Array argument → array<int, string>
        $_tags = $this->argument('tags');
        assertType('string', $_name);

        // No-value flag → bool
        $_force = $this->option('force');
        assertType('array<int, string>', $_tags);

        // Value-accepting option → string|null
        $_limit = $this->option('limit');
        assertType('bool', $_force);

        // Value-accepting option with default → string|null
        $_format = $this->option('format');
        assertType('null|string', $_limit);

        // Array option → array<int, string|null>
        $_ids = $this->option('ids');
        assertType('null|string', $_format);

        // Array option with default → array<int, string|null>: a bare `--only` replaces the default
        $_only = $this->option('only');
        assertType('array<int, null|string>', $_ids);

        // Inherited global option (--verbose) → bool
        $_verbose = $this->option('verbose');
        assertType('array<int, null|string>', $_only);

        // Inherited global option (--env) → string|null
        $_env = $this->option('env');
        assertType('bool', $_verbose);

        // Inherited negatable global option (--ansi/--no-ansi) → bool|null
        $_ansi = $this->option('ansi');
        assertType('null|string', $_env);
        assertType('bool|null', $_ansi);

        return 0;
    }

    public function reportsBareArrayOption(): void
    {
        $ids = $this->option('ids');

        // `--ids` without a value puts null into the array
        if (end($ids) === null) {
            $this->info('--ids was given without a value');
        }
    }
}
?>
