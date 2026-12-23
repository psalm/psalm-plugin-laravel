--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm.xml --taint-analysis --threads=1
--FILE--
<?php declare(strict_types=1);

namespace SafeBoostSkillFixExamples;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

// The GOOD examples and the silencing rules of
// resources/boost/skills/psalm-security-analysis/references/fixing.md: agents copy them, so none may report.

function sqlParameterized(Request $request): void
{
    DB::statement('DELETE FROM users WHERE id = ?', [$request->input('id')]);
}

function sqlColumnAllowlist(Request $request): void
{
    $col = $request->query('col');
    if (!\in_array($col, ['id', 'username', 'created_at'], true)) {
        $col = 'id';
    }
    Customer::query()->orderBy($col)->get();
}

function shellEscapedArgument(Request $request): void
{
    Process::run('grep -- ' . \escapeshellarg($request->string('pattern')->toString()) . ' /var/log/app.log');
}

function htmlEscaped(Request $request): MailMessage
{
    echo e($request->string('name')->toString());

    return (new MailMessage())->line('Hello ' . e($request->string('name')->toString()));
}

function ssrfEndpointChoice(Request $request): void
{
    $endpoint = match ($request->input('service')) {
        'users' => 'https://api.example.com/users',
        'orders' => 'https://api.example.com/orders',
        default => abort(422, 'Invalid service'),
    };
    Http::get($endpoint);
}

function fileMap(Request $request): void
{
    $allowedFiles = ['report' => 'reports/q1.pdf', 'invoice' => 'invoices/latest.pdf'];
    Storage::get($allowedFiles[$request->string('file')->toString()] ?? abort(404));
}

function redirectEncodedQuery(Request $request): RedirectResponse
{
    return redirect('/search?q=' . \urlencode($request->string('q')->toString()));
}

function callableAllowlist(Request $request): never
{
    $class = match ($request->input('errorType')) {
        'runtime' => \RuntimeException::class,
        'logic' => \LogicException::class,
        default => abort(400, 'Unknown exception'),
    };
    throw new $class();
}

function escapeRedirect(Request $request): RedirectResponse
{
    /**
     * @psalm-taint-escape redirect
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    $redirectUrl = $request->string('redirect_url')->toString();

    return redirect()->to($redirectUrl);
}

function escapeShellArrayElement(Request $request): void
{
    /** @psalm-taint-escape shell */
    $pattern = $request->string('pattern')->toString();
    Process::run(['grep', '--', $pattern, '/var/log/app.log']);
}

function suppressOneIssueOnTheSink(Request $request): void
{
    $url = $request->string('url')->toString();
    /** @psalm-suppress TaintedSSRF -- the host is checked above */
    Http::get($url);
}
?>
--EXPECTF--
