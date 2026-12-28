<?php

declare(strict_types=1);

namespace Psalm\LaravelPlugin\Handlers\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Psalm\Codebase;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Bootstrap\ConfigRepositoryProvider;

final class AuthConfigAnalyzer
{
    private static ?AuthConfigAnalyzer $instance = null;

    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Memoizes `getGuardFQCN()` so the per-call-site Psalm hook avoids
     * re-walking `auth.guards.<name>.driver` through `Repository::get()`.
     * The negative result (`null`) is cached too — `array_key_exists` is
     * used at the call site to distinguish "not yet computed" from "known
     * unresolvable" (custom driver / unknown guard).
     *
     * @var array<string, class-string<\Illuminate\Contracts\Auth\Guard>|null>
     */
    private array $guardFqcnCache = [];

    private ?string $defaultGuardCache = null;

    private bool $defaultGuardResolved = false;

    /** @psalm-mutation-free */
    private function __construct(private readonly ConfigRepository $config) {}

    public static function instance(): self
    {
        if (!self::$instance instanceof AuthConfigAnalyzer) {
            self::$instance = new AuthConfigAnalyzer(ConfigRepositoryProvider::get());
        }

        return self::$instance;
    }

    /**
     * @return class-string<\Illuminate\Contracts\Auth\Authenticatable>|null
     */
    public function getAuthenticatableFQCN(?string $guard = null): ?string
    {
        // The app that uses the package chooses the user model, so only the contract is known.
        if (ApplicationProvider::getBootMode() === 'testbench_fallback') {
            return \Illuminate\Contracts\Auth\Authenticatable::class;
        }

        if ($guard === null) {
            $guard = $this->getDefaultGuard();

            if (!\is_string($guard)) {
                return null;
            }
        }

        $provider = $this->config->get("auth.guards.{$guard}.provider");

        if (!\is_string($provider)) {
            return null;
        }

        if ($this->config->get("auth.providers.{$provider}.driver") === 'database') {
            return \Illuminate\Auth\GenericUser::class;
        }

        $model = $this->config->get("auth.providers.{$provider}.model");
        if (!\is_string($model)) {
            return null;
        }

        /** @var class-string<\Illuminate\Contracts\Auth\Authenticatable> $fqcn */
        $fqcn = \ltrim($model, '\\'); // a hand-written '\App\User' is the same class

        return $fqcn;
    }

    public function getDefaultGuard(): ?string
    {
        if ($this->defaultGuardResolved) {
            return $this->defaultGuardCache;
        }

        /** @var string|null $guard */
        $guard = $this->config->get('auth.defaults.guard');
        $this->defaultGuardCache = \is_string($guard) ? $guard : null;
        $this->defaultGuardResolved = true;

        return $this->defaultGuardCache;
    }

    /**
     * Maps a guard name to its concrete guard class based on the configured driver.
     * Returns null for unknown guards or non-standard (custom) drivers.
     *
     * Standard driver → class mappings (built into Laravel's AuthManager):
     * - 'session' → SessionGuard
     * - 'token'   → TokenGuard
     *
     * @return class-string<\Illuminate\Contracts\Auth\Guard>|null
     */
    public function getGuardFQCN(string $guard): ?string
    {
        if (\array_key_exists($guard, $this->guardFqcnCache)) {
            return $this->guardFqcnCache[$guard];
        }

        $driver = $this->config->get("auth.guards.{$guard}.driver");

        if (!\is_string($driver)) {
            return $this->guardFqcnCache[$guard] = null;
        }

        return $this->guardFqcnCache[$guard] = match ($driver) {
            'session' => \Illuminate\Auth\SessionGuard::class,
            'token' => \Illuminate\Auth\TokenGuard::class,
            default => null, // custom drivers cannot be statically resolved
        };
    }

    /** @return list<class-string<\Illuminate\Contracts\Auth\Authenticatable>> */
    public function getAllAuthenticatables(): array
    {
        $all_authenticatables = [];

        /** @var array<string, mixed>|null $authGuards */
        $authGuards = $this->config->get('auth.guards');
        $guards = \is_array($authGuards) ? \array_keys($authGuards) : [];

        foreach ($guards as $guard) {
            $authenticatable_fqcn = $this->getAuthenticatableFQCN($guard);
            if (\is_string($authenticatable_fqcn)) {
                $all_authenticatables[] = $authenticatable_fqcn;
            }
        }

        return $all_authenticatables;
    }

    /**
     * The models the default guard can return during a request: the `auth:<guard>` middleware makes
     * its guard the default one, so with different models any of them is possible.
     *
     * Null when the models differ and a guard has no known one: it may return any class. Apps with a
     * single model keep it, because Sanctum adds such a guard to every app that installs it.
     *
     * A model that is missing or not `Authenticatable` does not count, a guard cannot return it: Laravel
     * merges its own `web` guard (`App\Models\User`) into the config of an app that has no guard of that name.
     *
     * @return list<class-string<\Illuminate\Contracts\Auth\Authenticatable>>|null
     */
    public function getRequestAuthenticatables(Codebase $codebase): ?array
    {
        $authenticatables = $this->getAllAuthenticatables();
        $distinct = \array_values(\array_filter(
            \array_unique($authenticatables),
            static fn(string $fqcn): bool => $codebase->classImplements($fqcn, Authenticatable::class),
        ));

        /** @var array<string, mixed> $guards */
        $guards = $this->config->get('auth.guards');

        if ($distinct === [] || \count($distinct) > 1 && \count($authenticatables) !== \count($guards)) {
            return null;
        }

        return $distinct;
    }
}
