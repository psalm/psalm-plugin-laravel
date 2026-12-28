<?php declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

/**
 * A `@psalm-flow` callee without `@psalm-taint-specialize`, mirroring `decrypt()`. The body
 * returns a constant so the only taint route is the flow edge Psalm adds per call site — the
 * edge a leaked html removal would poison. It is kept apart from the taint suite,
 * where many flows crowd the sink's path budget and mask the regression. No other fixture here may call `frameValue()`.
 *
 * @psalm-flow ($value) -> return
 */
function frameValue(string $value): string
{
    return $value === '' ? '' : '';
}

/**
 * The exempted `make()` call below shares this callee's single project-wide argument-to-return
 * edge (`framevalue#1 -> framevalue`). Suppressing at issue-emission time writes nothing to that
 * edge, so this unrelated `echo` flow must keep reporting both of its findings. A regression back
 * to a graph removal keyed on the content node silences them (#1348, vimeo/psalm#11924).
 *
 * Order decides WHICH failure this test pins: the edge would be last-write-wins, so only with the
 * exempted call analysed AFTER the unrelated flow does such a regression silence the `echo`
 * finding — the cross-flow leak rather than a merely local strip.
 */
function echoUnrelatedFramedBanner(Request $request): void
{
    echo frameValue((string) $request->input('banner')); // error: TaintedHtml "Detected tainted HTML", TaintedTextWithQuotes "Detected tainted text with possible quotes"
}

/**
 * Content produced directly by a function call, exempt by its literal attachment headers. This is
 * the false positive the previous FuncCall/StaticCall record gate had to keep.
 */
function makeAttachmentFromCallContent(Request $request): void
{
    Response::make(frameValue((string) $request->input('blob')), 200, ['Content-Disposition' => 'attachment; filename="export.csv"']);
}
?>
