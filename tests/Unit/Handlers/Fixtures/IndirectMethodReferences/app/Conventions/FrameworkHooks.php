<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Conventions;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Seeder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Notifications\Notification;
use Illuminate\Support\ServiceProvider;

/** Properties are the markers: Psalm never reports a private method of a class with __call(). */
final class HookedMail extends Mailable
{
    private string $readByEnvelope = 'subject';

    private string $unusedMailProperty = 'unused';

    public function __construct(private readonly PassedToMail $readByBuild) {}

    public function build(): static
    {
        return $this->subject($this->readByBuild->subject());
    }

    protected function envelope(): Envelope
    {
        return new Envelope(subject: $this->readByEnvelope);
    }
}

/** User code passes it to `new HookedMail()`, the container never builds it. */
final class PassedToMail
{
    public function __construct() {}

    public function subject(): string
    {
        return 'subject';
    }
}

/** Both are called from outside the class, so a protected one never runs. */
final class ProtectedBuildMail extends Mailable
{
    protected function __construct() {}

    protected function build(): static
    {
        return $this;
    }
}

final class UnreferencedMail extends Mailable
{
    public function build(): static
    {
        return $this;
    }
}

final class HookedNotification extends Notification
{
    public function __construct(private readonly string $readByToMail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return [$this->calledByVia($notifiable)];
    }

    public function toMail(object $notifiable): string
    {
        return $this->readByToMail . $notifiable::class;
    }

    /**
     * Read for ShouldQueue only.
     *
     * @return array<string, string>
     */
    public function viaQueues(): array
    {
        return [];
    }

    private function calledByVia(object $notifiable): string
    {
        return $notifiable::class;
    }

    private function unusedNotificationHelper(): void {}
}

final class HookedQueuedNotification extends Notification implements ShouldQueue
{
    /** @return array<string, string> */
    public function viaQueues(): array
    {
        return [];
    }
}

final class HookedProvider extends ServiceProvider
{
    public function __construct(Application $app)
    {
        parent::__construct($app);
    }

    public function boot(): void
    {
        $this->calledByBoot();
        HookedModel::observe(HookedObserver::class);
    }

    public function bootConsole(InjectedIntoBootConsole $dependency): void
    {
        $this->calledByBootConsole();
        $dependency->allows();
    }

    private function calledByBoot(): void {}

    private function calledByBootConsole(): void {}

    private function unusedProviderHelper(): void {}
}

/** RouteServiceProvider::loadRoutes() calls map() through the container. */
final class HookedRouteProvider extends RouteServiceProvider
{
    public function map(InjectedIntoMap $routes): void
    {
        $routes->load();
        $this->mapWebRoutes();
    }

    protected function mapWebRoutes(): void {}

    public function unusedRouteHelper(): void {}
}

final class InjectedIntoMap
{
    public function __construct() {}

    public function load(): void {}
}

abstract class HookedRequestBase extends FormRequest
{
    /** @return array<string, string> */
    abstract public function rules(): array;
}

final class HookedRequest extends HookedRequestBase
{
    /** PHP calls a static method through an instance, so a static hook works. */
    public static function authorize(InjectedIntoAuthorize $dependency): bool
    {
        return $dependency->allows();
    }

    #[\Override]
    public function rules(): array
    {
        return ['name' => OnlyFromRules::value()];
    }

    /** Called on $this. */
    protected function withValidator(Validator $validator): void
    {
        $validator->sometimes('name', 'string', static fn(): bool => true);
    }

    public function unusedRequestHelper(): void {}
}

trait HasHookedNumber
{
    protected static function bootHasHookedNumber(): void
    {
        OnlyFromTraitBoot::value();
    }
}

final class HookedModel extends Model
{
    use HasHookedNumber;

    /** @param Builder<self> $query */
    public function scopePaid(Builder $query): void
    {
        $query->where('status', OnlyFromScope::value());
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->where('status', OnlyFromScopeAttribute::value());
    }

    protected function getLabelAttribute(): string
    {
        return OnlyFromAccessor::value();
    }

    public function unusedModelHelper(): void {}
}

/** Referenced only from boot(), which Laravel calls. */
final class HookedObserver
{
    public bool $afterCommit = true;

    public bool $unusedObserverProperty = true;

    public function __construct(InjectedIntoObserver $dependency)
    {
        \assert(\is_object($dependency));
    }

    public function created(HookedModel $model): void
    {
        $this->calledByCreated($model);
    }

    public function unusedObserverMethod(): void {}

    private function calledByCreated(HookedModel $model): void
    {
        $model->save();
    }
}

final class InjectedIntoObserver
{
    public function __construct()
    {
        \assert(\class_exists(self::class));
    }
}

final class UnregisteredObserver
{
    public function created(HookedModel $model): void
    {
        $model->save();
    }
}

abstract class HookedJobBase implements ShouldQueue
{
    abstract public function handle(): void;
}

/** viaQueues() is a notification hook and broadcastOn() an event hook, so both are unused here. */
final class HookedJob extends HookedJobBase
{
    use Dispatchable;

    #[\Override]
    public function handle(): void {}

    public function viaQueues(): void {}

    public function broadcastOn(): void {}
}

abstract class HookedCommandBase extends Command
{
    abstract public function handle(): int;
}

abstract class HookedMigrationBase extends Migration
{
    public function __construct() {}

    public function up(): void
    {
        $this->calledByUp();
    }

    private function calledByUp(): void {}
}

final class HookedSeeder extends Seeder
{
    public function run(): void
    {
        $this->calledByRun();
    }

    private function calledByRun(): void {}
}

/** Migrator::resolvePath() finds the class by its file name, so no code names it. */
final class NamedMigration extends Migration
{
    public function __construct() {}

    public function up(): void
    {
        OnlyFromMigration::value();
    }

    private function unusedMigrationHelper(): void {}
}

final class OnlyFromMigration
{
    public static function value(): void {}
}

final class UnreferencedSeeder extends Seeder
{
    public function run(): void {}
}

final class InjectedIntoAuthorize
{
    public function __construct() {}

    public function allows(): bool
    {
        return true;
    }
}

final class InjectedIntoBootConsole
{
    public function __construct() {}

    public function allows(): bool
    {
        return true;
    }
}

final class OnlyFromRules
{
    public static function value(): string
    {
        return 'required';
    }
}

final class OnlyFromTraitBoot
{
    public static function value(): void {}
}

final class OnlyFromScope
{
    public static function value(): string
    {
        return 'paid';
    }
}

final class OnlyFromScopeAttribute
{
    public static function value(): string
    {
        return 'overdue';
    }
}

final class OnlyFromAccessor
{
    public static function value(): string
    {
        return 'label';
    }
}
