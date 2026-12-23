<?php declare(strict_types=1);

function pageRedirect(\Illuminate\Http\Request $request): void {
    redirect('https://example.com/' . (string) $request->input('page')); // error: TaintedUrlComponent "Detected tainted URL component"
}
?>
