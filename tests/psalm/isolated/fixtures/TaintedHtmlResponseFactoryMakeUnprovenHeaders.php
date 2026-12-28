<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\ResponseFactory;

final class CustomResponseFactory
{
    public function make(string $content, int $status, array $headers): void
    {
        echo $content; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    }
}

/**
 * Only a direct, literal attachment disposition or a literal, non-HTML content type on a call
 * Psalm resolved to the factory's own sink is exempt. Default, dynamic, list-valued, malformed,
 * non-attachment, duplicate, underscore, CRLF-smuggling, and computed-key disposition headers, a
 * mutated headers variable, a dynamic content type, named-argument calls, and custom receivers
 * retain the default HTML sink.
 *
 * It is kept apart from the taint suite. So many flows converging on the shared
 * `make#1` node cross Psalm's visited-node pruning in a shared run, which silently drops the
 * last findings; here all of them report.
 *
 * The headers argument must be an array literal AT the call, or a variable proven to hold exactly
 * one such literal (#1416): assigned once, never reassigned, mutated, or read elsewhere. A variable
 * that fails any of those conditions keeps the sink, which is what `variable-headers` below pins
 * now that the single-assignment case is covered by `SafeResponseFactoryMakeConstFoldedHeaders.php`.
 */
function makeResponsesWithUnprovenHeaders(Request $request, ResponseFactory $response, CustomResponseFactory $custom): void
{
    $disposition = 'attachment';
    $contentType = 'text/csv';
    $attachmentHeaders = ['Content-Disposition' => 'attachment; filename="members.csv"'];
    $attachmentHeaders['X-Extra'] = 'reporting-id';

    $response->make($request->input('default')); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('variable-headers'), 200, $attachmentHeaders); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('dynamic-content-type'), 200, ['Content-Type' => $contentType]); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('dynamic-disposition'), 200, ['Content-Disposition' => $disposition]); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('list-disposition'), 200, ['Content-Disposition' => ['attachment']]); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('attachment-suffix'), 200, ['Content-Disposition' => 'attachmentx']); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('malformed-disposition'), 200, ['Content-Disposition' => 'attachment filename=members.csv']); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('empty-parameter'), 200, ['Content-Disposition' => 'attachment;']); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('whitespace-parameter'), 200, ['Content-Disposition' => "attachment; \t"]); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('inline-disposition'), 200, ['Content-Disposition' => 'inline; filename="members.csv"']); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('underscore-disposition'), 200, ['Content_Disposition' => 'attachment']); // error: TaintedHtml "Detected tainted HTML"
    // Symfony folds `_` onto `-` before keying, so these two entries are one header and the last
    // write wins: the response is served inline while a name-blind proof would read an attachment.
    $response->make($request->input('underscore-shadowed-disposition'), 200, [ // error: TaintedHtml "Detected tainted HTML"
        'Content-Disposition' => 'attachment',
        'Content_Disposition' => 'inline',
    ]);
    $response->make($request->input('duplicate-disposition'), 200, [ // error: TaintedHtml "Detected tainted HTML"
        'Content-Disposition' => 'attachment',
        'content-disposition' => 'attachment',
    ]);
    $response->make($request->input('dynamic-key'), 200, ['Content-' . 'Disposition' => 'attachment']); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('crlf-disposition'), 200, ['Content-Disposition' => "attachment;\nX-Injected: x"]); // error: TaintedHtml "Detected tainted HTML"
    $response->make($request->input('trailing-newline-disposition'), 200, ['Content-Disposition' => "attachment\n"]); // error: TaintedHtml "Detected tainted HTML"
    $response->make(content: $request->input('named-arguments'), status: 200, headers: ['Content-Disposition' => 'attachment']); // error: TaintedHtml "Detected tainted HTML"
    $custom->make((string) $request->input('custom'), 200, ['Content-Disposition' => 'attachment']);
}

/**
 * The exempt journey labels name the concrete factory, its contract, and the fully qualified
 * facade. The root `\Response` alias is a `class_alias()` of that facade, so the call resolves to
 * `Illuminate\Support\Facades\Response::make` and reaches the exempt facade label. Kept as a
 * regression guard: it reported TaintedHtml while the alias was an `extends` stub whose own
 * unqualified `Response::make` label was outside the exempt list.
 */
function makeThroughRootAliasFacade(Request $request): void
{
    \Response::make($request->input('root-alias-download'), 200, ['Content-Disposition' => 'attachment; filename="members.csv"']);
}
?>
