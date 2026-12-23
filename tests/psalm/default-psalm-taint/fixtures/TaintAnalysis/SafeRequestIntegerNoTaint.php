<?php declare(strict_types=1);

/** integer() returns (int) cast of input — cannot carry injection payload. */
function useIntegerInput(\Illuminate\Http\Request $request): void {
    echo $request->integer('page');
}
?>
