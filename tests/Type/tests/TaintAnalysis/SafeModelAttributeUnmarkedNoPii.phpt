--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * @property string $email
 * @property string $phone
 * @property string $name
 * @property string|null $nickname
 *
 * @psalm-taint-source pii $email
 * @psalm-taint-source pii $phone
 * @psalm-taint-source pii $nickname
 */
class MarkedUser extends Model {}

/**
 * @psalm-taint-source none $phone
 */
class SupportAgent extends MarkedUser {}

/** The opt-out is inherited too: the nearest declaration wins. */
final class SeniorSupportAgent extends SupportAgent {}

/**
 * Prose naming the tag is not a tag: mark it with @psalm-taint-source pii $email once it holds one.
 * `@psalm-taint-source pii $email`
 *
 * @property string $email
 * @property string $phone
 * @psalm-taint-source pii $phone-number
 */
final class Newsletter extends Model {}

/**
 * Not a model: the class-level tag is not read.
 *
 * @property string $email
 * @psalm-taint-source pii $email
 */
final class NotAModel
{
    public function __get(string $name): string
    {
        return $name;
    }
}

function unmarkedAttribute(MarkedUser $user): void {
    Log::info('Login of ' . $user->name);
    error_log($user->name);
}

function unmarkedPluginProvidedAttribute(Customer $customer): void {
    error_log($customer->display_name);
}

function childOptsOut(SupportAgent $agent, SeniorSupportAgent $senior): void {
    error_log($agent->phone);
    error_log($senior->phone);
}

/**
 * An intersection is as specific as its most specific member: the parent does not re-add the mark.
 *
 * @template T of MarkedUser
 * @param MarkedUser&SupportAgent $parentFirst
 * @param SupportAgent&MarkedUser $childFirst
 * @param T&SupportAgent $templated
 */
function intersectedChildOptsOut(MarkedUser $parentFirst, MarkedUser $childFirst, MarkedUser $templated): void {
    error_log($parentFirst->phone);
    error_log($childFirst->phone);
    error_log($templated->phone);
}

/** Without a message `logger()` only returns the logger. */
function loggerWithoutMessage(MarkedUser $user): void {
    if ($user->nickname === null) {
        logger($user->nickname);
    }

    logger(null, ['email' => $user->email]);
}

/**
 * `none` opts out only as the attribute's sole mark: a kind next to it wins, in either order.
 *
 * @property string $email
 * @property string $phone
 *
 * @psalm-taint-source none $email
 * @psalm-taint-source none $phone
 */
final class OptedOut extends Model {}

function soleNoneOptsOut(OptedOut $user): void {
    error_log($user->email);
    error_log($user->phone);
}

function prose(Newsletter $newsletter): void {
    error_log($newsletter->email);
    error_log($newsletter->phone);
}

function notAModel(NotAModel $object): void {
    error_log($object->email);
}

/** Writing an attribute does not make the written value personal data. */
function write(MarkedUser $user, string $address): void {
    $user->email = $address;
    error_log($address);
    error_log($user->email = 'jane@example.com');
}

/** Showing personal data to its owner is not a leak: only `pii` / `log` sinks report it. */
function echoed(MarkedUser $user): void {
    echo $user->email;
}
?>
--EXPECTF--
