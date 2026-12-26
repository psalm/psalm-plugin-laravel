--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\PiiCollectionMap;

use Illuminate\Database\Eloquent\Model;

/**
 * Personal data read in a `map()` callback stays in the result (#2107).
 *
 * @property string $email
 *
 * @psalm-taint-source pii $email
 */
final class MappedContact extends Model {}

function mappedAllJsonEncode(): void {
    $rows = MappedContact::query()->get()->map(fn (MappedContact $contact): array => ['email' => $contact->email])->all();
    \error_log((string) \json_encode($rows));
}

function mappedAllImplode(): void {
    \error_log(\implode(',', MappedContact::query()->get()->map(fn (MappedContact $contact): string => $contact->email)->all()));
}

function mappedToJson(): void {
    \error_log(MappedContact::query()->get()->map(fn (MappedContact $contact): array => ['email' => $contact->email])->toJson());
}
?>
--EXPECTF--
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
TaintedPii on line %d: Detected personal data written to a log, a debug output or another sink of personal data
