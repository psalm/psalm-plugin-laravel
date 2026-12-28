<?php declare(strict_types=1);

use function Psalm\Testing\assertType;

$_payload = precognitive(function () {
    return ['foo' => 'bar'];
});
assertType('array{\'foo\': \'bar\'}', $_payload);
?>
