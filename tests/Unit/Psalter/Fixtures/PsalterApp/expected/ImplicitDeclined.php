<?php

declare(strict_types=1);

namespace PsalterFixture\Cases;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class DeclinedBase extends Model
{
    public function fromAncestor(): void
    {
        DeclinedPost::where('title', 'a');
    }
}

class DeclinedPost extends DeclinedBase
{
    public function fromOwnMethod(): void
    {
        DeclinedPost::where('title', 'a');

        $closure = function (): void {
            DeclinedPost::find(1);
        };
        $closure();
    }

    public static function viaSpecialNames(): void
    {
        self::where('title', 'a');
        static::where('title', 'a');
    }
}

final class DeclinedChild extends DeclinedPost
{
    public function fromSubclass(): void
    {
        DeclinedPost::where('title', 'a');
    }

    public function viaParent(): void
    {
        parent::where('title', 'a');
    }
}

trait QueriesDeclinedPosts
{
    public function fromTrait(): void
    {
        DeclinedPost::where('title', 'a');

        $closure = fn(): mixed => DeclinedPost::find(1);
        $closure();
    }
}

final class DeclinedTraitHost
{
    use QueriesDeclinedPosts;
}

final class OwnQueryPost extends Model
{
    /** @return Builder<static> */
    public static function query(): Builder
    {
        return parent::query();
    }
}

trait InterceptsCalls
{
    public function __call($method, $parameters): mixed
    {
        return parent::__call($method, $parameters);
    }
}

final class TraitCallPost extends Model
{
    use InterceptsCalls;
}

final class OwnCallStaticPost extends Model
{
    public static function __callStatic($method, $parameters): mixed
    {
        return parent::__callStatic($method, $parameters);
    }
}

final class OwnForwardPost extends Model
{
    protected function forwardCallTo($object, $method, $parameters): mixed
    {
        return $object->{$method}(...$parameters);
    }
}

/** @property string $email */
final class DynamicWherePost extends Model {}

function declinedCalls(DeclinedPost $post): void
{
    $post->where('title', 'a');
    $callable = DeclinedPost::where(...);
    OwnQueryPost::where('title', 'a');
    TraitCallPost::where('title', 'a');
    OwnCallStaticPost::where('title', 'a');
    OwnForwardPost::where('title', 'a');
    DynamicWherePost::whereEmail('a@example.com');
}

/** @psalm-suppress ImplicitQueryBuilderCall */
function suppressedCall(): void
{
    DeclinedPost::where('title', 'a');
}
