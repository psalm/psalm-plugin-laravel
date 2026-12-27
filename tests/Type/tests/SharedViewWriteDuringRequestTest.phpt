--ARGS--
--no-progress --no-diff --config=./tests/Type/psalm-with-optin-custom-issues.xml
--FILE--
<?php declare(strict_types=1);

namespace App\SharedViewWrite;

use Illuminate\Contracts\View\Factory as FactoryContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Factory;

/** The opt-in SharedViewWriteDuringRequest rule reports share() on the view factory during a request. */

final class FacadeMiddleware
{
    public function handle(Request $request, \Closure $next): mixed
    {
        if ($request->boolean('compact')) {
            View::share('compactLayout', true);
        }

        return $next($request);
    }
}

final class DocblockMiddleware
{
    /**
     * @param Request $request
     */
    public function handle($request, \Closure $next): mixed
    {
        view()->share('path', $request->path());

        return $next($request);
    }
}

final class TerminatingMiddleware
{
    public function __construct(private readonly Factory $factory, private readonly FactoryContract $contract) {}

    public function terminate(Request $request): void
    {
        $this->factory->share('path', $request->path());
        $this->contract->share('method', $request->method());
    }
}

final class LayoutController
{
    public function show(): void
    {
        View::share('compactLayout', true);
    }
}

final class InvokableController
{
    public function __invoke(): void
    {
        View::share('compactLayout', true);
    }
}

// Nothing below is reported.

final class BootProvider extends ServiceProvider
{
    public function boot(): void
    {
        View::share('siteName', 'Acme');
    }
}

final class CallableController
{
    public function show(): \Closure
    {
        return View::share(...);
    }
}

final class ClosureController
{
    public function show(): void
    {
        $closure = static function (): void {
            View::share('compactLayout', true);
        };
        $arrow = static fn(): mixed => View::share('compactLayout', true);

        $closure();
        $arrow();
    }
}

final class Sharer
{
    public function share(string $key): string
    {
        return $key;
    }
}

final class UnrelatedShareController
{
    public function show(Sharer $sharer): string
    {
        return $sharer->share('compactLayout');
    }
}

final class ConsoleCommand
{
    public function handle(): void
    {
        View::share('compactLayout', true);
    }
}

final class JobMiddleware
{
    public function handle(object $job, \Closure $next): mixed
    {
        View::share('compactLayout', true);

        return $next($job);
    }
}

final class HelperController
{
    public function show(): void
    {
        $this->share();
        self::shareStatically();
    }

    private function share(): void
    {
        View::share('compactLayout', true);
    }

    protected static function shareStatically(): void
    {
        View::share('compactLayout', true);
    }
}

abstract class BaseController
{
    public function setPageTitle(string $title): void
    {
        View::share('pageTitle', $title);
    }
}

final class ViewDataController
{
    public function show(): mixed
    {
        return view('welcome', ['compactLayout' => true]);
    }
}
?>
--EXPECTF--
SharedViewWriteDuringRequest on line %d: View::share() in FacadeMiddleware::handle() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
SharedViewWriteDuringRequest on line %d: View::share() in DocblockMiddleware::handle() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
SharedViewWriteDuringRequest on line %d: View::share() in TerminatingMiddleware::terminate() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
SharedViewWriteDuringRequest on line %d: View::share() in TerminatingMiddleware::terminate() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
SharedViewWriteDuringRequest on line %d: View::share() in LayoutController::show() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
SharedViewWriteDuringRequest on line %d: View::share() in InvokableController::__invoke() writes to the view factory that Octane keeps between requests. Pass the value to the view, or reset it on every request.
