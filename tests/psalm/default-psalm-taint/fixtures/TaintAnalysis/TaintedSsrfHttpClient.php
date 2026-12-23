<?php declare(strict_types=1);

function fetchEmbed(\Illuminate\Http\Request $request): void {
    $embedUrl = $request->input('embed_url'); // error: MixedAssignment "Unable to determine the type that $embedUrl is being assigned to"
    $http = new \Illuminate\Http\Client\PendingRequest();
    $http->get($embedUrl); // error: MixedArgument "Argument 1 of Illuminate\Http\Client\PendingRequest::get cannot be mixed, expecting string", TaintedSSRF "Detected tainted network request"
}
?>
