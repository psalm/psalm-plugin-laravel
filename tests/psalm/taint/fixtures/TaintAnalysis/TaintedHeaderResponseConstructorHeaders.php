<?php declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * #1418. `Illuminate\Http\Response::__construct`'s $headers argument shares the same sink family as
 * `ResponseFactory::make()`. $csv stays a clean parameter so only the header sink fires.
 */
function makeResponseWithTaintedHeaderFilename(Request $request, string $csv): void
{
    $team = (string) $request->input('team');

    $response = new \Illuminate\Http\Response($csv, 200, ['Content-Disposition' => "attachment; filename=\"{$team}.csv\""]); // error: TaintedHeader "Detected tainted header"

    echo $response;
}
?>
