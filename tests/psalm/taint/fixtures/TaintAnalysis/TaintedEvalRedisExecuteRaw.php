<?php declare(strict_types=1);

function runRawCommand(\Illuminate\Http\Request $request): void {
    /** @var \Illuminate\Redis\Connections\PhpRedisConnection $redis */ // error: UnnecessaryVarAnnotation "The @var Illuminate\Redis\Connections\PhpRedisConnection annotation for $redis is unnecessary"
    $redis = app(\Illuminate\Redis\Connections\PhpRedisConnection::class);
    $command = $request->input('command'); // error: MixedAssignment "Unable to determine the type that $command is being assigned to"
    $redis->executeRaw([$command]); // error: TaintedEval "Detected tainted code passed to eval or similar"
}
?>
