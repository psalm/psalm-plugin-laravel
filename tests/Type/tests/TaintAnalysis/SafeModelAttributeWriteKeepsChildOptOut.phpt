--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;

/**
 * A write through the marked parent is not a source: a child that opts out stays silent after it.
 *
 * @psalm-taint-source pii $email
 */
class MarkedDeclared extends Model
{
    public string $email = '';
}

/** @psalm-taint-source none $email */
final class OptedOutDeclared extends MarkedDeclared {}

function writeThroughParent(MarkedDeclared $user): void {
    $user->email = 'placeholder';
}

function optedOutAfterWrite(OptedOutDeclared $user): void {
    writeThroughParent($user);
    error_log($user->email);
}
?>
--EXPECTF--
