--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

/**
 * Reads that do not go through `$model->attribute` are not sources (see the "Not sources" caveats on
 * ModelAttributeTaintSourceHandler), so none of these logs is reported.
 *
 * @property string $email
 *
 * @psalm-taint-source pii $email
 */
final class LimitedUser extends Model {}

interface Named {}

/**
 * Only plain class receivers are resolved: a template param or an intersection is not.
 *
 * @template T of LimitedUser
 * @param T $user
 */
function templateReceiver(LimitedUser $user): void {
    error_log($user->email);
}

function intersectionReceiver(Named&LimitedUser $user, LimitedUser&Named $modelFirst): void {
    error_log($user->email);
    error_log($modelFirst->email);
}

function getAttribute(LimitedUser $user): void {
    error_log((string) $user->getAttribute('email'));
}

function arrayAccess(LimitedUser $user): void {
    error_log((string) $user['email']);
}

function wholeModel(LimitedUser $user): void {
    error_log(\json_encode($user->toArray(), \JSON_THROW_ON_ERROR));
    error_log($user->toJson());
    error_log((string) $user);
}

function pluck(): void {
    Log::info('Emails', ['emails' => LimitedUser::query()->pluck('email')]);
}
?>
--EXPECTF--
