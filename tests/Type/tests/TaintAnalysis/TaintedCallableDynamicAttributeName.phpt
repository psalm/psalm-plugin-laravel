--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * A request value that names an attribute read lets the client call any model method of that name, as a
 * relation name does: `getAttribute()` falls back to the method when the name is not an attribute.
 */
function readDynamicAttribute(Request $request, Customer $customer): mixed {
    $name = $request->string('name')->toString();

    return $customer->{$name};
}

function readLiteralAttribute(Customer $customer): mixed {
    $name = 'email_verified_at';

    return $customer->{$name};
}
?>
--EXPECTF--
TaintedCallable on line %d: Detected tainted text
