--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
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
    DB::statement('DELETE FROM users WHERE id = ' . $request->string('id')->toString());
}

function sqlThroughStringable(Request $request): void
{
    DB::statement('SELECT ' . $request->string('col')->upper()->slug()->toString());
}

function sqlColumn(Request $request): void
{
    Customer::query()->orderBy($request->string('col')->toString())->get();
}

function shellArrayElement(Request $request): void
{
    Process::run(['grep', '--', $request->string('pattern')->toString(), '/var/log/app.log']);
}

function ssrfThroughFacade(Request $request): void
{
    Http::get($request->string('url')->toString());
}

function file(Request $request): void
{
    Storage::get($request->string('path')->toString());
}

function openRedirect(Request $request): RedirectResponse
{
    return redirect($request->string('next')->toString());
}

function escapeOfAnotherKind(Request $request): RedirectResponse
{
    /** @psalm-taint-escape header */
    $next = $request->string('next')->toString();

    return redirect($next);
}

function escapeInsideAnArgument(Request $request): void
{
    Http::get(/** @psalm-taint-escape ssrf */ $request->string('url')->toString());
}

function escapeOfTwoKindsOnOneLine(Request $request): void
{
    /** @psalm-taint-escape has_quotes html */
    $name = $request->string('name')->toString();
    echo $name;
}

function escapeIsLostOnReassignment(Request $request): void
{
    /** @psalm-taint-escape ssrf */
    $url = $request->string('url')->toString();
    Http::get($url);
    $url = $request->string('other')->toString();
    Http::get($url);
}
?>
--EXPECTF--
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedSql on line %d: Detected tainted SQL
TaintedShell on line %d: Detected tainted shell code
TaintedSSRF on line %d: Detected tainted network request
TaintedFile on line %d: Detected tainted file handling
TaintedRedirect on line %d: Detected tainted redirect target
TaintedRedirect on line %d: Detected tainted redirect target
TaintedSSRF on line %d: Detected tainted network request
TaintedHtml on line %d: Detected tainted HTML
TaintedSSRF on line %d: Detected tainted network request
