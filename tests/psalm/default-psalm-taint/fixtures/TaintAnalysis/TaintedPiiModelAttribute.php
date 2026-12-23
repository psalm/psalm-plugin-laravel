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
        error_log($this->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    }
}

final class PiiAdmin extends PiiUser {}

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
function storeUserData(string $value): void { // error: TaintedCustom "Detected tainted user-data"
    echo \strlen($value);
}

function errorLog(PiiUser $user): void {
    error_log($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function logFacade(PiiUser $user): void {
    Log::info('Login of ' . $user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function logFacadeContext(PiiUser $user): void {
    Log::warning('Login', ['phone' => $user->phone]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function psrLoggerContext(PiiUser $user, LoggerInterface $logger): void {
    $logger->info('Login', ['email' => $user->email]); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function loggerHelper(PiiUser $user): void {
    logger($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function infoHelper(PiiUser $user): void {
    info($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function childInherits(PiiAdmin $admin): void {
    error_log($admin->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

/** Psalm answers the second read from the scope: the source must be added to that read too. */
function scopedSecondRead(PiiUser $user): void {
    if ($user->email !== '') {
        $message = 'Login of ' . $user->email;
        error_log($message); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    }
}

/** A hyphenated custom kind, as Psalm's own tag accepts. */
function hyphenatedKind(ApiClient $client): void {
    storeUserData($client->token);
}

function kindBeforeNone(MixedMarks $user): void {
    error_log($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function noneBeforeKind(MixedMarks $user): void {
    error_log($user->phone); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function declaredPropertyKeepsBothSources(DeclaredEmail $user): void {
    error_log($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    echo $user->email; // error: TaintedHtml "Detected tainted HTML"
}

/** The aggregate handler proves the type of this read: the source must survive it. */
function provenAggregateRead(): void {
    error_log((string) Shop::withCount('workOrders')->firstOrFail()->work_orders_count); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

/** @psalm-taint-source pii $email */
class MarkedDeclaredEmail extends Model
{
    public string $email = '';
}

/** Control for `SafeModelAttributeWriteKeepsChildOptOut.phpt`: a read on the marked parent reports. */
function ordinaryDeclaredRead(MarkedDeclaredEmail $user): void {
    error_log($user->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function literalPropertyNames(PiiUser $user): void {
    error_log($user->{'email'}); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
    $key = 'phone';
    error_log($user->$key); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function nullsafe(?PiiUser $user): void {
    error_log((string) $user?->email); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

/** An attribute the plugin resolves: the fixture model marks its `Attribute` accessor. */
function pluginProvidedAttribute(Customer $customer): void {
    error_log($customer->first_name); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}

function pluginProvidedAttributeOnChild(BaseCollectionCustomer $customer): void {
    error_log($customer->first_name); // error: TaintedPii "Detected personal data written to a log, a debug output or another sink of personal data"
}
?>
