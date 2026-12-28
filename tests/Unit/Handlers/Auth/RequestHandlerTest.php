<?php

declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Unit\Handlers\Auth;

use Illuminate\Auth\GenericUser;
use Illuminate\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\Request;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Context;
use Psalm\Internal\Codebase\ClassLikes;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\LaravelPlugin\Bootstrap\ApplicationProvider;
use Psalm\LaravelPlugin\Handlers\Auth\AuthConfigAnalyzer;
use Psalm\LaravelPlugin\Handlers\Auth\RequestHandler;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\StatementsSource;

#[CoversClass(RequestHandler::class)]
#[CoversClass(AuthConfigAnalyzer::class)]
final class RequestHandlerTest extends TestCase
{
    private const WEB = ['driver' => 'session', 'provider' => 'users'];

    private const API = ['driver' => 'token', 'provider' => 'users'];

    private const ADMIN = ['driver' => 'session', 'provider' => 'admins'];

    /** Laravel's own `web` guard, merged into an app that has neither the guard nor its model. */
    private const FRAMEWORK_WEB = ['driver' => 'session', 'provider' => 'missing'];

    private const NOT_AUTHENTICATABLE = ['driver' => 'session', 'provider' => 'not_authenticatable'];

    /** The guard Sanctum registers at boot. */
    private const SANCTUM = ['driver' => 'sanctum', 'provider' => null];

    private ?string $bootMode = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->bootMode = ApplicationProvider::getBootMode();
        (new \ReflectionProperty(ApplicationProvider::class, 'bootMode'))->setValue(null, 'bootstrap');
    }

    #[\Override]
    protected function tearDown(): void
    {
        (new \ReflectionProperty(ApplicationProvider::class, 'bootMode'))->setValue(null, $this->bootMode);
        AuthConfigAnalyzer::reset();
        ClassLikeStorageProvider::deleteAll();
    }

    /** @return \Iterator<string, array{array<string, array{driver: string, provider: string|null}>, Expr|null, string|null}> */
    public static function guardsProvider(): \Iterator
    {
        $user = User::class . '|null';
        $any = GenericUser::class . '|' . $user;
        $null = new ConstFetch(new Name('null'));

        yield 'one guard' => [['web' => self::WEB], null, $user];
        yield 'guards sharing a model' => [['web' => self::WEB, 'api' => self::API], null, $user];
        yield 'a model name with a leading backslash' => [['web' => ['driver' => 'session', 'provider' => 'backslash']], null, $user];
        yield 'guards with different models' => [['web' => self::WEB, 'admin' => self::ADMIN], null, $any];
        yield 'guards with different models, null argument' => [['web' => self::WEB, 'admin' => self::ADMIN], $null, $any];
        yield 'guards with different models, explicit guard' => [['web' => self::WEB, 'admin' => self::ADMIN], new String_('web'), $user];
        yield 'one model beside a guard without a provider' => [['web' => self::WEB, 'sanctum' => self::SANCTUM], null, $user];
        yield 'one model beside a guard with a missing model' => [['web' => self::WEB, 'framework' => self::FRAMEWORK_WEB], null, $user];
        yield 'one model beside a guard with a missing model and a guard without a provider' => [
            ['web' => self::WEB, 'framework' => self::FRAMEWORK_WEB, 'sanctum' => self::SANCTUM],
            null,
            $user,
        ];
        yield 'one model beside a guard with a model that is not Authenticatable' => [
            ['web' => self::WEB, 'legacy' => self::NOT_AUTHENTICATABLE],
            null,
            $user,
        ];
        yield 'only a missing model' => [['web' => self::FRAMEWORK_WEB], null, null];
        yield 'only a model that is not Authenticatable' => [['web' => self::NOT_AUTHENTICATABLE], null, null];
        yield 'different models beside a guard without a provider' => [['web' => self::WEB, 'admin' => self::ADMIN, 'sanctum' => self::SANCTUM], null, null];
        yield 'different models beside a guard without a provider, explicit guard' => [
            ['web' => self::WEB, 'admin' => self::ADMIN, 'sanctum' => self::SANCTUM],
            new String_('web'),
            $user,
        ];
    }

    /** @param array<string, array{driver: string, provider: string|null}> $guards */
    #[DataProvider('guardsProvider')]
    public function test_user_type_follows_the_configured_guards(array $guards, ?Expr $argument, ?string $expected): void
    {
        $analyzer = (new \ReflectionClass(AuthConfigAnalyzer::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(AuthConfigAnalyzer::class, 'config'))->setValue($analyzer, new Repository(['auth' => [
            'defaults' => ['guard' => 'web'],
            'guards' => $guards,
            'providers' => [
                'users' => ['driver' => 'eloquent', 'model' => User::class],
                'admins' => ['driver' => 'database', 'table' => 'admins'],
                'backslash' => ['driver' => 'eloquent', 'model' => '\\' . User::class],
                'missing' => ['driver' => 'eloquent', 'model' => 'App\Models\Missing'],
                'not_authenticatable' => ['driver' => 'eloquent', 'model' => \stdClass::class],
            ],
        ]]));
        (new \ReflectionProperty(AuthConfigAnalyzer::class, 'instance'))->setValue(null, $analyzer);

        $storageProvider = new ClassLikeStorageProvider();
        $storageProvider->create(\stdClass::class);
        foreach ([User::class, GenericUser::class] as $authenticatable) {
            $storageProvider->create($authenticatable)->class_implements[\strtolower(Authenticatable::class)] = Authenticatable::class;
        }

        $codebase = (new \ReflectionClass(Codebase::class))->newInstanceWithoutConstructor();
        $codebase->classlikes = (new \ReflectionClass(ClassLikes::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(ClassLikes::class, 'classlike_storage_provider'))->setValue($codebase->classlikes, $storageProvider);

        $source = $this->createStub(StatementsSource::class);
        $source->method('getCodebase')->willReturn($codebase);
        $source->method('getFilePath')->willReturn('/app/Http/Controllers/TestController.php');
        $source->method('getFileName')->willReturn('TestController.php');

        $call = new MethodCall(
            new Variable('request'),
            'user',
            $argument instanceof Expr ? [new Arg($argument)] : [],
            ['startFilePos' => 0, 'endFilePos' => 10],
        );

        $type = RequestHandler::getMethodReturnType(new MethodReturnTypeProviderEvent(
            $source,
            Request::class,
            'user',
            $call,
            new Context(),
            new CodeLocation($source, $call),
        ));

        $this->assertSame($expected, $type?->getId());
    }
}
