<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class HasInputCommand extends Command
{
    /** @var string */
    protected $signature = 'example:has
        {email : The user email}
        {--F|force : Force flag}
    ';

    public function handle(): int
    {
        // Defined argument → literal true
        $_hasEmail = $this->hasArgument('email');
                                                        

        // Undefined argument → literal false (no InvalidConsoleArgumentName: existence-testing is valid)
        $_hasMissingArg = $this->hasArgument('missing'); \Psalm\Testing\assertType('true', $_hasEmail);
                                                              

        // Defined option (long name) → literal true
        $_hasForce = $this->hasOption('force'); \Psalm\Testing\assertType('false', $_hasMissingArg);
                                                        

        // A shortcut ('F') is NOT a valid hasOption() name — Symfony's Input::hasOption()
        // matches long names and negations only, never shortcuts → literal false
        $_hasForceShortcut = $this->hasOption('F'); \Psalm\Testing\assertType('true', $_hasForce);
                                                                 

        // Inherited global option (--verbose) → literal true
        $_hasVerbose = $this->hasOption('verbose'); \Psalm\Testing\assertType('false', $_hasForceShortcut);
                                                          

        // Negation of the inherited negatable --ansi (--no-ansi is a valid name) → literal true
        $_hasNoAnsi = $this->hasOption('no-ansi'); \Psalm\Testing\assertType('true', $_hasVerbose);
                                                         

        // Undefined option → literal false (no InvalidConsoleOptionName emitted)
        $_hasMissingOpt = $this->hasOption('missing'); \Psalm\Testing\assertType('true', $_hasNoAnsi);
                                                              

        // Dynamic (non-literal) name → cannot narrow → declared bool
        $dynamic = $this->argument('email'); \Psalm\Testing\assertType('false', $_hasMissingOpt);
        $_hasDynamic = $this->hasArgument($dynamic);
                                                           \Psalm\Testing\assertType('bool', $_hasDynamic);

        return 0;
    }
}

/**
 * Legacy-style command with no parseable $signature → the definition is unavailable, so
 * hasArgument()/hasOption() gracefully degrade to the declared bool (no narrowing, no issue).
 */
class NoSignatureCommand extends Command
{
    /** @var string */
    protected $name = 'example:nosig';

    public function handle(): int
    {
        $_hasArg = $this->hasArgument('whatever');
                                                      

        $_hasOpt = $this->hasOption('whatever'); \Psalm\Testing\assertType('bool', $_hasArg);
                                                       \Psalm\Testing\assertType('bool', $_hasOpt);

        return 0;
    }
}
?>
