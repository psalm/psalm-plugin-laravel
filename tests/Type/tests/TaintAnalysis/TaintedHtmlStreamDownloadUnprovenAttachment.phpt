--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UnprovenStreamDownloadController
{
    public function inline(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('inline');
        }, 'report.html', [], 'inline');
    }

    /** Laravel sends no `Content-Disposition` header without a name. */
    public function withoutName(Request $request): void
    {
        response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('no-name');
        });

        response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('null-name');
        }, null);
    }

    public function stream(Request $request): StreamedResponse
    {
        return response()->stream(function () use ($request): void {
            echo (string) $request->input('stream');
        });
    }

    /** The method may also run outside of the download. */
    public function methodCalledByTheCallback(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            $this->printRow((string) $request->input('method'));
        }, 'report.csv');
    }

    public function printRow(string $row): void
    {
        echo $row;
    }
}
?>
--EXPECTF--
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
