<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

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
    ';

    public function handle(): int
    {
        // Required scalar argument → string
        $_email = $this->argument('email');
                                                       

        // Optional scalar argument without default → string|null
        $_role = $this->argument('role'); \Psalm\Testing\assertType('string', $_email);
                                                           

        // Optional scalar argument with default → string (never null)
        $_name = $this->argument('name'); \Psalm\Testing\assertType('null|string', $_role);
                                                      

        // Array argument → array<int, string>
        $_tags = $this->argument('tags'); \Psalm\Testing\assertType('string', $_name);
                                                                  

        // No-value flag → bool
        $_force = $this->option('force'); \Psalm\Testing\assertType('array<int, string>', $_tags);
                                                     

        // Value-accepting option → string|null
        $_limit = $this->option('limit'); \Psalm\Testing\assertType('bool', $_force);
                                                            

        // Value-accepting option with default → string|null
        $_format = $this->option('format'); \Psalm\Testing\assertType('null|string', $_limit);
                                                             

        // Array option → array<int, string>
        $_ids = $this->option('ids'); \Psalm\Testing\assertType('null|string', $_format);
                                                                 

        // Inherited global option (--verbose) → bool
        $_verbose = $this->option('verbose'); \Psalm\Testing\assertType('array<int, string>', $_ids);
                                                       

        // Inherited global option (--env) → string|null
        $_env = $this->option('env'); \Psalm\Testing\assertType('bool', $_verbose);
                                                          

        // Inherited negatable global option (--ansi/--no-ansi) → bool|null
        $_ansi = $this->option('ansi'); \Psalm\Testing\assertType('null|string', $_env);
                                                          \Psalm\Testing\assertType('bool|null', $_ansi);

        return 0;
    }
}
?>
