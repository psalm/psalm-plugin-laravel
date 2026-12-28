<?php declare(strict_types=1);

function runUserScript(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Redis\Connections\PhpRedisConnection $redis */ // error: UnnecessaryVarAnnotation "The @var Illuminate\Redis\Connections\PhpRedisConnection annotation for $redis is unnecessary"
    $redis = app(\Illuminate\Redis\Connections\PhpRedisConnection::class);
    $scriptSha = $request->input('script'); // error: MixedAssignment "Unable to determine the type that $scriptSha is being assigned to"
    $redis->evalsha($scriptSha, 0); // error: MixedArgument "Argument 1 of Illuminate\Redis\Connections\PhpRedisConnection::evalsha cannot be mixed, expecting string", TaintedEval "Detected tainted code passed to eval or similar"
}
?>
