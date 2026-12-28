--FILE--
<?php declare(strict_types=1);

use App\Models\Customer;
use Symfony\Component\Process\Process;

/** The proxied call returns the tapped value, not the `bool` of `update()`. */
function tap_helper_returns_the_target(Customer $customer): Customer
{
    return tap($customer)->update(['name' => 'Taylor']);
}

function tap_helper_results(Process $process): void
{
    $_void = tap($process)->start();
    /** @psalm-check-type-exact $_void = Process */

    // Only the first call goes through the proxy.
    $_chain = tap($process)->run()->getOutput();
    /** @psalm-check-type-exact $_chain = string */

    // With a callback there is no proxy.
    $_callback = tap($process, static function (Process $_process): void {})->getOutput();
    /** @psalm-check-type-exact $_callback = string */
}

/**
 * @template T of Customer
 * @param T $customer
 * @return T
 */
function tap_helper_keeps_template(Customer $customer): Customer
{
    return tap($customer)->update(['name' => 'Taylor']);
}

/** The call is still checked on the tapped value. */
function tap_helper_keeps_checks(Process $process, ?Customer $customer): void
{
    tap($process)->undefinedMethod();

    $_customer = tap($customer)->save();
    /** @psalm-check-type-exact $_customer = Customer */
}
?>
--EXPECTF--
UndefinedMethod on line %d: Method Symfony\Component\Process\Process::undefinedMethod does not exist
PossiblyNullReference on line %d: Cannot call method save on possibly null value
