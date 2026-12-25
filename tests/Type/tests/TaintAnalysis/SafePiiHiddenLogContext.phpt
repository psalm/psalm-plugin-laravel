--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

/** @psalm-taint-source pii */
function hiddenEmail(): string
{
    return 'jane@example.com';
}

/** Laravel never writes hidden context to a log. */
function hiddenContext(Repository $context): void {
    Context::addHidden('email', hiddenEmail());
    Context::addHiddenIf('email', hiddenEmail());
    Context::pushHidden('emails', hiddenEmail());
    Context::rememberHidden('email', hiddenEmail());
    Context::scope(static fn(): int => 1, [], ['email' => hiddenEmail()]);
    $context->addHidden('email', hiddenEmail());
}

function keyedHash(string $key): void {
    Log::withContext(['email' => hash_hmac('sha256', hiddenEmail(), $key)]);
    Context::add('email', hash_hmac('sha256', hiddenEmail(), $key));
}
?>
--EXPECTF--
