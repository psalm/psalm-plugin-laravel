--FILE--
<?php declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Command declares $laravel, $name, $signature and $aliases, and InteractsWithIO declares $components,
 * $input and $output, all without a default and with a non-nullable docblock type. The framework sets
 * them outside the subclass constructor (setLaravel(), run(), the subclass default), so SuppressHandler
 * marks them initialised: none of them may be reported, with or without a subclass constructor.
 * See psalm/psalm-plugin-laravel#2389.
 */
final class PlainCommand extends Command
{
    /** @var string */
    protected $signature = 'plain:run';

    public function handle(): int
    {
        $this->info('done');

        return self::SUCCESS;
    }
}

final class InjectedCommand extends Command
{
    /** @var string */
    protected $name = 'injected:run';

    public function __construct(private readonly \Countable $items)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->line((string) $this->items->count());

        return self::SUCCESS;
    }
}
?>
--EXPECTF--
