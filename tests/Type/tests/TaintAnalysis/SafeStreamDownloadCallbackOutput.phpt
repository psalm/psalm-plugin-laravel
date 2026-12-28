--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The browser saves an attachment instead of rendering it, so the printed input is no HTML output. */
final class StreamDownloadController
{
    public function closure(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('echo');
        }, 'report.csv', ['Content-Type' => 'text/csv']);
    }

    public function arrowFunction(Request $request, string $filename): StreamedResponse
    {
        return response()->streamDownload(fn(): int => print (string) $request->input('arrow'), $filename);
    }

    public function facade(Request $request, int $id): StreamedResponse
    {
        return Response::streamDownload(function () use ($request): void {
            echo (string) $request->input('facade');
        }, "report-{$id}.csv");
    }

    public function injected(Request $request, ResponseFactory $factory): StreamedResponse
    {
        return $factory->streamDownload(function () use ($request): void {
            echo (string) $request->input('injected');
        }, 'report.csv');
    }
}
?>
--EXPECTF--
