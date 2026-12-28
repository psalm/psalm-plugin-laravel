--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

use Illuminate\Contracts\Routing\ResponseFactory as ResponseFactoryContract;
use Illuminate\Http\Request;
use Illuminate\Routing\ResponseFactory;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The browser saves an attachment instead of rendering it, so the printed input is no HTML output. */
final class StreamDownloadController
{
    public function closure(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('echo');
            print (string) $request->input('print');
            printf('%s', (string) $request->input('printf'));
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

    public function rootAlias(Request $request, int $id): StreamedResponse
    {
        return \Response::streamDownload(function () use ($request): void {
            echo (string) $request->input('alias');
        }, 'report-' . $id . '.csv');
    }

    public function injected(Request $request, ResponseFactory $factory, ResponseFactoryContract $contract): void
    {
        $factory->streamDownload(function () use ($request): void {
            echo (string) $request->input('factory');
        }, 'report.csv');

        $contract->streamDownload(function () use ($request): void {
            echo (string) $request->input('contract');
        }, 'report.csv', [], ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    public function namedArguments(Request $request): StreamedResponse
    {
        return response()->streamDownload(name: 'report.csv', disposition: 'attachment', callback: function () use ($request): void {
            echo (string) $request->input('named');
        });
    }

    /** @param array{filename: string} $file */
    public function nameFromShape(Request $request, array $file): StreamedResponse
    {
        return response()->streamDownload(function () use ($request): void {
            echo (string) $request->input('shape');
        }, $file['filename']);
    }
}
?>
--EXPECTF--
