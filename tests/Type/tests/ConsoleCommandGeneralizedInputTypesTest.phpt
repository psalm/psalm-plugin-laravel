--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * With `generalizeConsoleInputTypes`, value slots widen to what Symfony's ArrayInput keeps
 * (`Artisan::call('x', ['--limit' => 5])`), which Psalm prints as `scalar`.
 * Flags, negatable flags, array-ness and nullability stay.
 */
class GeneralizedInputCommand extends Command
{
    /** @var string */
    protected $signature = 'generalized:run
        {user : Required argument}
        {name? : Optional argument}
        {greeting=hello : Optional argument with default}
        {ids?* : Array argument}
        {--F|force : Force flag}
        {--limit= : Value option}
        {--format=pdf : Value option with default}
        {--tag=* : Array option}
    ';

    public function handle(): int
    {
        $_user = $this->argument('user');
        /** @psalm-check-type-exact $_user = scalar */

        $_name = $this->argument('name');
        /** @psalm-check-type-exact $_name = null|scalar */

        $_greeting = $this->argument('greeting');
        /** @psalm-check-type-exact $_greeting = scalar */

        $_ids = $this->argument('ids');
        /** @psalm-check-type-exact $_ids = array<int, scalar> */

        $_tag = $this->option('tag');
        /** @psalm-check-type-exact $_tag = array<int, scalar> */

        $_limit = $this->option('limit');
        /** @psalm-check-type-exact $_limit = null|scalar */

        $_format = $this->option('format');
        /** @psalm-check-type-exact $_format = null|scalar */

        // VALUE_NONE flag stays bool
        $_force = $this->option('force');
        /** @psalm-check-type-exact $_force = bool */

        // Negatable flag stays bool|null
        $_ansi = $this->option('ansi');
        /** @psalm-check-type-exact $_ansi = bool|null */

        // Inherited value option generalizes too
        $_env = $this->option('env');
        /** @psalm-check-type-exact $_env = null|scalar */

        return 0;
    }

    /** The motivating guard: a caller may pass a non-string, so this is not redundant. */
    public function guard(): int
    {
        $user = $this->argument('user');

        if (!\is_string($user)) {
            return 1;
        }

        $limit = $this->option('limit');

        if ($limit !== null && !\is_int($limit)) {
            return 2;
        }

        return \strlen($user);
    }
}
?>
--EXPECTF--
