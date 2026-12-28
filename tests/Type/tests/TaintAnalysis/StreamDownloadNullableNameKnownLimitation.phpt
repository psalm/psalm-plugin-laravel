--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Known limitation: a null `$name` sends no `Content-Disposition` header, so the input is rendered as HTML and
 * should be reported. See the docblock of StreamDownloadCallbackHandler.
 */
function downloadWithNullableName(Request $request, ?string $name): StreamedResponse
{
    return response()->streamDownload(function () use ($request): void {
        echo (string) $request->input('nullable-name');
    }, $name);
}
?>
--EXPECTF--
