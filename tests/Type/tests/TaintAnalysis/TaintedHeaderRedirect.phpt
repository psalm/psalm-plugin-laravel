--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

function loginRedirect(\Illuminate\Http\Request $request): void {
    $returnUrl = $request->input('return_url');
    redirect($returnUrl);
}
?>
--EXPECTF--
TaintedHeader on line %d: Detected tainted header
