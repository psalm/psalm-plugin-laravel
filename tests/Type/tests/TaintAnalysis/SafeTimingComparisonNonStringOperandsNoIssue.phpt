--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

/**
 * Only a comparison of two runtime strings leaks a secret byte by byte. A decrypt() result compared
 * with an array, an int or a class name leaks nothing
 * (https://github.com/psalm/psalm-plugin-laravel/issues/2396).
 */
function payloadIsEmpty(string $payload): bool {
    return decrypt($payload) === [];
}

function payloadBelongsToUser(string $payload, int $userId): bool {
    /** @var array{user_id: mixed} $data */
    $data = decrypt($payload);
    return (int) $data['user_id'] === $userId;
}

function payloadHasType(string $payload): bool {
    /** @var array{type: mixed} $data */
    $data = decrypt($payload);
    return $data['type'] === \stdClass::class;
}

function payloadIsExpired(string $payload): bool {
    /** @var array{expires_at: mixed} $data */
    $data = decrypt($payload);
    return (int) $data['expires_at'] < time();
}
?>
--EXPECTF--
