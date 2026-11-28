--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/** @psalm-taint-source input */
function userInput(): string
{
    return '';
}

// Psalm 6 has no `@psalm-cli-only`, so the console `echo` still reports html (4.x exempts it, #2068).
final class PurgeCommand extends \Illuminate\Console\Command
{
    public function handle(): void
    {
        $name = userInput();

        echo $name;
        \Illuminate\Support\Facades\DB::statement('DELETE FROM users WHERE name = ' . $name);
    }
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedSql on line %d: Detected tainted SQL
