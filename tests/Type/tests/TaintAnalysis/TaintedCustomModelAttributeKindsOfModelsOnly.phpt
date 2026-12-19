--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Database\Eloquent\Model;

class KindsOnlyPlainBase {}

/**
 * Not a model: its kinds take none of the 24 custom taint slots.
 *
 * @psalm-taint-source not-a-model-1 $value
 * @psalm-taint-source not-a-model-2 $value
 * @psalm-taint-source not-a-model-3 $value
 * @psalm-taint-source not-a-model-4 $value
 * @psalm-taint-source not-a-model-5 $value
 * @psalm-taint-source not-a-model-6 $value
 * @psalm-taint-source not-a-model-7 $value
 * @psalm-taint-source not-a-model-8 $value
 * @psalm-taint-source not-a-model-9 $value
 * @psalm-taint-source not-a-model-10 $value
 * @psalm-taint-source not-a-model-11 $value
 * @psalm-taint-source not-a-model-12 $value
 * @psalm-taint-source not-a-model-13 $value
 * @psalm-taint-source not-a-model-14 $value
 * @psalm-taint-source not-a-model-15 $value
 * @psalm-taint-source not-a-model-16 $value
 * @psalm-taint-source not-a-model-17 $value
 * @psalm-taint-source not-a-model-18 $value
 * @psalm-taint-source not-a-model-19 $value
 * @psalm-taint-source not-a-model-20 $value
 * @psalm-taint-source not-a-model-21 $value
 * @psalm-taint-source not-a-model-22 $value
 * @psalm-taint-source not-a-model-23 $value
 * @psalm-taint-source not-a-model-24 $value
 */
final class KindsOnlyPlainClass extends KindsOnlyPlainBase {}

/**
 * @property string $token
 *
 * @psalm-taint-source api-token $token
 */
final class TokenClient extends Model {}

/** @psalm-taint-sink api-token $value */
function sendToThirdParty(string $value): void {
    echo \strlen($value);
}

function token(TokenClient $client): void {
    sendToThirdParty($client->token);
}
?>
--EXPECTF--
TaintedCustom on line %d: Detected tainted api-token
