--FILE--
<?php declare(strict_types=1);

namespace App\Support;

use Illuminate\Console\Concerns\InteractsWithIO;

/**
 * Known limitation: SuppressHandler marks $components, $input and $output initialised on the
 * InteractsWithIO trait that declares them, so that Psalm skips re-analysing the Command constructor
 * chain for every console command (psalm/psalm-plugin-laravel#2389). The mark applies to every class
 * composing the trait. A class that is not a Command and never assigns them is therefore not reported,
 * although nothing but setInput() / setOutput() sets them. See the caveat on the
 * `Illuminate\Console\Command` entry of SuppressHandler::FRAMEWORK_INITIALIZED_PROPERTIES_BY_FQCN.
 */
final class ConsoleWriter
{
    use InteractsWithIO;

    public function __construct()
    {
    }
}
?>
--EXPECTF--
