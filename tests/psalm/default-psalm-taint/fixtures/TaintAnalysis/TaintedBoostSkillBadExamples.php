<?php declare(strict_types=1);

namespace TaintedBoostSkillBadExamples;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

// What resources/boost/skills/psalm-security-analysis tells agents Psalm reports, the limits of
// each silencing annotation included.

function sqlInterpolation(Request $request): void
{
    DB::statement('DELETE FROM users WHERE id = ' . $request->string('id')->toString()); // error: TaintedSql "Detected tainted SQL"
}

function sqlThroughStringable(Request $request): void
{
    DB::statement('SELECT ' . $request->string('col')->upper()->slug()->toString()); // error: TaintedSql "Detected tainted SQL"
}

function sqlColumn(Request $request): void
{
    Customer::query()->orderBy($request->string('col')->toString())->get(); // error: TaintedSql "Detected tainted SQL"
}

function shellArrayElement(Request $request): void
{
    Process::run(['grep', '--', $request->string('pattern')->toString(), '/var/log/app.log']); // error: TaintedShell "Detected tainted shell code"
}

function ssrfThroughFacade(Request $request): void
{
    Http::get($request->string('url')->toString()); // error: TaintedSSRF "Detected tainted network request"
}

function file(Request $request): void
{
    Storage::get($request->string('path')->toString()); // error: TaintedFile "Detected tainted file handling"
}

function openRedirect(Request $request): RedirectResponse
{
    return redirect($request->string('next')->toString()); // error: TaintedRedirect "Detected tainted redirect target"
}

function escapeOfAnotherKind(Request $request): RedirectResponse
{
    /** @psalm-taint-escape header */
    $next = $request->string('next')->toString();

    return redirect($next); // error: TaintedRedirect "Detected tainted redirect target"
}

function escapeInsideAnArgument(Request $request): void
{
    Http::get(/** @psalm-taint-escape ssrf */ $request->string('url')->toString()); // error: TaintedSSRF "Detected tainted network request"
}

function escapeOfTwoKindsOnOneLine(Request $request): void
{
    /** @psalm-taint-escape has_quotes html */
    $name = $request->string('name')->toString();
    echo $name; // error: TaintedHtml "Detected tainted HTML"
}

function escapeIsLostOnReassignment(Request $request): void
{
    /** @psalm-taint-escape ssrf */
    $url = $request->string('url')->toString();
    Http::get($url);
    $url = $request->string('other')->toString();
    Http::get($url); // error: TaintedSSRF "Detected tainted network request"
}
?>
