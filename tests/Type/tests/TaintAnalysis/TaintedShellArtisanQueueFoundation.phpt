--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function queueArtisanCommandViaFoundationKernel(\Illuminate\Http\Request $request): void {
    $command = $request->input('task');
    /** @var \Illuminate\Foundation\Console\Kernel $kernel */
    $kernel = app(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->queue($command);
}
?>
--EXPECTF--
TaintedShell on line %d: Detected tainted shell code
