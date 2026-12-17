--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\BaseCollectionCustomer;
use App\Models\Customer;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/**
 * @property string $email
 * @property string $phone
 * @property string $name
 *
 * @psalm-taint-source pii $email
 * @psalm-taint-source pii $phone
 */
class PiiUser extends Model
{
    public function ownRead(): void
    {
        error_log($this->email);
    }
}

final class PiiAdmin extends PiiUser {}

interface HasDisplayName {}

/**
 * @property string $token
 *
 * @psalm-taint-source user-data $token
 */
final class ApiClient extends Model {}

/**
 * A kind next to `none` wins, whichever comes first.
 *
 * @property string $email
 * @property string $phone
 *
 * @psalm-taint-source pii $email
 * @psalm-taint-source none $email
 * @psalm-taint-source none $phone
 * @psalm-taint-source pii $phone
 */
final class MixedMarks extends Model {}

/**
 * A declared property keeps Psalm's own source next to the class-level mark.
 *
 * @psalm-taint-source pii $email
 */
final class DeclaredEmail extends Model
{
    /** @psalm-taint-source html */
    public string $email = '';
}

/** @psalm-taint-sink user-data $value */
function storeUserData(string $value): void {
    echo \strlen($value);
}

function errorLog(PiiUser $user): void {
    error_log($user->email);
}

function logFacade(PiiUser $user): void {
    Log::info('Login of ' . $user->email);
}

function logFacadeContext(PiiUser $user): void {
    Log::warning('Login', ['phone' => $user->phone]);
}

function psrLoggerContext(PiiUser $user, LoggerInterface $logger): void {
    $logger->info('Login', ['email' => $user->email]);
}

function loggerHelper(PiiUser $user): void {
    logger($user->email);
}

function infoHelper(PiiUser $user): void {
    info($user->email);
}

function childInherits(PiiAdmin $admin): void {
    error_log($admin->email);
}

/** Psalm answers the second read from the scope: the source must be added to that read too. */
function scopedSecondRead(PiiUser $user): void {
    if ($user->email !== '') {
        $message = 'Login of ' . $user->email;
        error_log($message);
    }
}

/**
 * @template T of PiiUser
 * @param T $user
 */
function templateReceiver(PiiUser $user): void {
    error_log($user->email);
}

function intersectionReceiver(HasDisplayName&PiiUser $user): void {
    error_log($user->email);
}

/** A hyphenated custom kind, as Psalm's own tag accepts. */
function hyphenatedKind(ApiClient $client): void {
    storeUserData($client->token);
}

function kindBeforeNone(MixedMarks $user): void {
    error_log($user->email);
}

function noneBeforeKind(MixedMarks $user): void {
    error_log($user->phone);
}

function declaredPropertyKeepsBothSources(DeclaredEmail $user): void {
    error_log($user->email);
    echo $user->email;
}

/** The aggregate handler proves the type of this read: the source must survive it. */
function provenAggregateRead(): void {
    error_log((string) Shop::withCount('workOrders')->firstOrFail()->work_orders_count);
}

/** @psalm-taint-source pii $email */
class MarkedDeclaredEmail extends Model
{
    public string $email = '';
}

/** Control for `SafeModelAttributeWriteKeepsChildOptOut.phpt`: a read on the marked parent reports. */
function ordinaryDeclaredRead(MarkedDeclaredEmail $user): void {
    error_log($user->email);
}

function literalPropertyNames(PiiUser $user): void {
    error_log($user->{'email'});
    $key = 'phone';
    error_log($user->$key);
}

function nullsafe(?PiiUser $user): void {
    error_log((string) $user?->email);
}

/** An attribute the plugin resolves: the fixture model marks its `Attribute` accessor. */
function pluginProvidedAttribute(Customer $customer): void {
    error_log($customer->first_name);
}

function pluginProvidedAttributeOnChild(BaseCollectionCustomer $customer): void {
    error_log($customer->first_name);
}
?>
--EXPECTF--
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedCustom on line %d: Detected tainted user-data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedHtml on line %d: Detected tainted HTML
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
