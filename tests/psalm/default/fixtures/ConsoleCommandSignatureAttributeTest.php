<?php
// psalm-tester: requires laravel/framework >=13.0.0
declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use function Psalm\Testing\assertType;

// Laravel 13 reads #[Signature] in Command::configureFromAttributes(), and it overrides $signature.
#[Signature('test:attribute
    {email : The user email}
    {role? : Optional role}
    {tags?* : Tags array}
    {--F|force : Force flag}
    {--limit= : Value-accepting option}')]
final class AttributeSignatureCommand extends Command
{
    /** @var string */
    protected $signature = 'test:legacy {legacy}';

    public function handle(): int
    {
        $_email = $this->argument('email');

        $_role = $this->argument('role');
        assertType('string', $_email);

        $_tags = $this->argument('tags');
        assertType('null|string', $_role);

        $_force = $this->option('force');
        assertType('array<int, string>', $_tags);

        $_limit = $this->option('limit');
        assertType('bool', $_force);

        // the attribute wins, so the property's argument does not exist
        $this->argument('legacy'); // error: InvalidConsoleArgumentName "Argument 'legacy' is not defined in AttributeSignatureCommand's signature"
        assertType('null|string', $_limit);

        return 0;
    }
}

#[\Illuminate\Console\Attributes\Signature(signature: 'test:named {--dry-run}', aliases: ['test:alias'])]
final class NamedArgumentSignatureCommand extends Command
{
    public function handle(): int
    {
        $_dryRun = $this->option('dry-run');
        assertType('bool', $_dryRun);

        return 0;
    }
}

#[Signature('test:parent {email}')]
class ParentSignatureCommand extends Command
{
}

// Laravel reflects only the concrete class, so a parent's #[Signature] does not apply here.
final class ChildOfAttributeCommand extends ParentSignatureCommand
{
    public function handle(): int
    {
        $this->argument('not-in-parent-signature');

        return 0;
    }
}
?>
