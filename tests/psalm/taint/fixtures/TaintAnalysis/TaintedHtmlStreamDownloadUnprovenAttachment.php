<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UnprovenStreamDownloadController
{
    public function inline(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('inline'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
        }, 'report.html', [], 'inline');
    }

    /** Laravel sends no `Content-Disposition` header without a name. */
    public function withoutName(Request $request): void
    {
        response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('no-name'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
        });

        response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('null-name'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
        }, null);
    }

    public function stream(Request $request): StreamedResponse
    {
        return response()->stream(function () use ($request): void {
            echo (string) $request->input('stream'); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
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
        echo $row; // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
    }
}
?>
