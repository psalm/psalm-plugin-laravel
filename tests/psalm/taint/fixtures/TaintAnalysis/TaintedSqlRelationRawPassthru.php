<?php declare(strict_types=1);

// #1734: raw() is an Eloquent\Builder passthru; its sql sink must hold on this receiver.
function unsafeRaw(\Illuminate\Http\Request $request, \App\Models\Mechanic $mechanic): void {
    $input = (string) $request->input('expr');

    $mechanic->workOrders()->raw($input); // error: TaintedSql "Detected tainted SQL"
}
?>
