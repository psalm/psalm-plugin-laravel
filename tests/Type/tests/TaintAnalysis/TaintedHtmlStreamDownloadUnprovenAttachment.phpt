--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UnprovenStreamDownloadController
{
    public function inline(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('inline');
        }, 'report.html', [], 'inline');
    }

    public function unknownDisposition(Request $request, string $disposition): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('disposition');
        }, 'report.html', [], $disposition);
    }

    /** Laravel sends no `Content-Disposition` header without a name. */
    public function withoutName(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('no-name');
        });
    }

    public function nullableName(Request $request, ?string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('nullable-name');
        }, $name);
    }

    public function stream(Request $request): StreamedResponse
    {
        return response()->stream(function () use ($request): void {
            echo (string) $request->input('stream');
        });
    }

    public function outsideTheCallback(Request $request): StreamedResponse
    {
        echo (string) $request->input('outside');

        return response()->streamDownload(function (): void {
            echo 'id,name';
        }, 'report.csv');
    }

    public function facadeInline(Request $request): StreamedResponse
    {
        return Response::streamDownload(function () use ($request): void {
            echo (string) $request->input('facade-inline');
        }, 'report.html', [], 'inline');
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

    /** Only the HTML output is exempt. */
    public function otherSink(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            DB::statement((string) $request->input('sql'));
        }, 'report.csv');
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
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedHtml on line %d: Detected tainted HTML
TaintedTextWithQuotes on line %d: Detected tainted text with possible quotes
TaintedSql on line %d: Detected tainted SQL
