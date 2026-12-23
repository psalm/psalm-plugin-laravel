<?php declare(strict_types=1);

$_payload = precognitive(function () {
    return ['foo' => 'bar'];
});
                                                               \Psalm\Testing\assertType('array{\'foo\': \'bar\'}', $_payload);
?>
