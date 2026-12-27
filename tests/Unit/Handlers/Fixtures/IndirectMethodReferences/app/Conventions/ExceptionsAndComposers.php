<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

final class HookedException extends \RuntimeException
{
    public function render(Request $request): string
    {
        return $request->path();
    }

    public function report(InjectedIntoReport $dependency): bool
    {
        return $dependency->reported();
    }

    /** @return array<string, string> */
    public function context(): array
    {
        return [];
    }

    public function unusedExceptionHelper(): void {}
}

final class InjectedIntoReport
{
    public function __construct() {}

    public function reported(): bool
    {
        return false;
    }
}

final class NotAnException
{
    public function render(Request $request): string
    {
        return $request->path();
    }
}

final class HookedComposer
{
    public function __construct(private readonly InjectedIntoComposer $readByCompose) {}

    public function compose(View $view): void
    {
        $view->with('value', $this->readByCompose);
    }
}

final class InjectedIntoComposer
{
    public function __construct() {}
}

final class NotAComposer
{
    public function compose(string $payload): void
    {
        \assert($payload !== '');
    }
}

final class BindingProvider extends ServiceProvider
{
    /** @var array<string, string> */
    public array $bindings = [];

    /** @var array<string, string> */
    public array $singletons = [];

    /** @var array<string, string> */
    public array $unusedProviderProperty = [];
}

/** @return list<string> */
function consumeExceptionsAndComposers(): array
{
    return [
        HookedException::class,
        NotAnException::class,
        HookedComposer::class,
        NotAComposer::class,
        BindingProvider::class,
    ];
}
