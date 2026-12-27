---
title: SharedViewWriteDuringRequest
parent: Custom Issues
nav_order: 15
---

# SharedViewWriteDuringRequest

Emitted when `share()` is called on Laravel's view factory directly inside a middleware `handle()` or `terminate()` method, or a controller action. The `View` facade, `view()->share()`, and an injected `Illuminate\View\Factory` or its contract are all recognised.

Controlled by the `findSharedViewWriteDuringRequest` flag (see [Configuration](../config.md#findsharedviewwriteduringrequest)).

## Why this is a problem

Under [Laravel Octane](https://laravel.com/docs/octane) the view factory lives across requests. Octane refreshes only its container and the shared `app` variable, so any other value shared by one request is still there for the next one handled by the same worker.

The issue reports the write, not a proven leak. A value written unconditionally by middleware that runs on every request is overwritten each time, and it is safe to suppress the issue there.

## Examples

```php
final class ShowCompactLayout
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->boolean('compact')) {
            View::share('compactLayout', true); // SharedViewWriteDuringRequest, later requests stay compact
        }

        return $next($request);
    }
}
```

## How to fix

1. Pass the value to the view that needs it: `view('dashboard', ['compactLayout' => true])`, or `$view->with(...)` in a view composer
2. If many views need it, keep it on the current request and read it from there
3. If it has to be shared, write it on every request, including the default, so no earlier value survives

## Configuration

This check is disabled by default, and neither `<experimental value="true" />` nor an installed `laravel/octane` enables it:

```xml
<plugins>
    <pluginClass class="Psalm\LaravelPlugin\Plugin">
        <findSharedViewWriteDuringRequest value="true" />
    </pluginClass>
</plugins>
```

Apps that isolate the view factory for each request can leave it off.

## What is not reported

- Writes in a service provider, console command, job, listener, or job middleware: they are not request handlers. Middleware is recognised by a first parameter typed as an HTTP request, and `handle()` also needs a native `Closure` second parameter
- Public methods of an abstract controller, since they are often helpers rather than actions, and private, protected, or static methods
- Controllers whose class name does not end in `Controller` and that do not extend `Illuminate\Routing\Controller`
- Writes inside a closure or arrow function, or reached through a helper method: the plugin cannot tell when or whether they run
- First-class callables (`View::share(...)`) and `share()` methods of unrelated classes
- Data given to a single view (`view('x', [...])`, `$view->with(...)`)
