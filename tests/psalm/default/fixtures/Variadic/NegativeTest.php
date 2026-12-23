<?php declare(strict_types=1);

namespace App;

use Illuminate\Cache\Repository;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\ControllerMiddlewareOptions;
use Illuminate\Routing\PendingResourceRegistration;
use Illuminate\Session\Store as SessionStore;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ServiceProvider;

/**
 * @psalm-variadic must not swallow arity checks. The annotation allows extra
 * arguments beyond the declared named parameters — it must not relax the
 * requirement for those named parameters themselves.
 *
 * These calls intentionally omit required arguments and MUST still be rejected
 * by Psalm as TooFewArguments. If any assertion vanishes, @psalm-variadic was
 * misapplied on a mandatory parameter.
 */
function container_tag_too_few(Container $c): void
{
    $c->tag('Foo'); // error: TooFewArguments "Too few arguments for Illuminate\Container\Container::tag - expecting tags to be passed"
}

function cache_tags_too_few(Repository $c): void
{
    $c->tags(); // error: TooFewArguments "Too few arguments for Illuminate\Cache\Repository::tags - expecting names to be passed"
}

function filesystem_delete_too_few(Filesystem $fs): void
{
    $fs->delete(); // error: TooFewArguments "Too few arguments for Illuminate\Filesystem\Filesystem::delete - expecting paths to be passed"
}

function pipeline_through_too_few(Pipeline $p): void
{
    $p->through(); // error: TooFewArguments "Too few arguments for Illuminate\Pipeline\Pipeline::through - expecting pipes to be passed"
}

function pipeline_pipe_too_few(Pipeline $p): void
{
    $p->pipe(); // error: TooFewArguments "Too few arguments for Illuminate\Pipeline\Pipeline::pipe - expecting pipes to be passed"
}

/** @param Collection<array-key, mixed> $c */
function collection_has_too_few(Collection $c): void
{
    $c->has(); // error: TooFewArguments "Too few arguments for Illuminate\Support\Collection::has - expecting key to be passed"
}

/** @param Collection<array-key, mixed> $c */
function collection_zip_too_few(Collection $c): void
{
    $c->zip(); // error: TooFewArguments "Too few arguments for Illuminate\Support\Collection::zip - expecting items to be passed"
}

function session_has_too_few(SessionStore $s): void
{
    $s->has(); // error: TooFewArguments "Too few arguments for Illuminate\Session\Store::has - expecting key to be passed"
}

function session_hasAny_too_few(SessionStore $s): void
{
    $s->hasAny(); // error: TooFewArguments "Too few arguments for Illuminate\Session\Store::hasAny - expecting key to be passed"
}

function session_exists_too_few(SessionStore $s): void
{
    $s->exists(); // error: TooFewArguments "Too few arguments for Illuminate\Session\Store::exists - expecting key to be passed"
}

function middleware_only_too_few(ControllerMiddlewareOptions $m): void
{
    $m->only(); // error: TooFewArguments "Too few arguments for Illuminate\Routing\ControllerMiddlewareOptions::only - expecting methods to be passed"
}

function middleware_except_too_few(ControllerMiddlewareOptions $m): void
{
    $m->except(); // error: TooFewArguments "Too few arguments for Illuminate\Routing\ControllerMiddlewareOptions::except - expecting methods to be passed"
}

function resource_only_too_few(PendingResourceRegistration $r): void
{
    $r->only(); // error: TooFewArguments "Too few arguments for Illuminate\Routing\PendingResourceRegistration::only - expecting methods to be passed"
}

function resource_except_too_few(PendingResourceRegistration $r): void
{
    $r->except(); // error: TooFewArguments "Too few arguments for Illuminate\Routing\PendingResourceRegistration::except - expecting methods to be passed"
}

function request_only_too_few(Request $r): void
{
    $r->only(); // error: TooFewArguments "Too few arguments for Illuminate\Http\Request::only - expecting keys to be passed"
}

function request_except_too_few(Request $r): void
{
    $r->except(); // error: TooFewArguments "Too few arguments for Illuminate\Http\Request::except - expecting keys to be passed"
}

/** @param LazyCollection<array-key, mixed> $c */
function lazy_collection_has_too_few(LazyCollection $c): void
{
    $c->has(); // error: TooFewArguments "Too few arguments for Illuminate\Support\LazyCollection::has - expecting key to be passed"
}

/** @param LazyCollection<array-key, mixed> $c */
function lazy_collection_has_any_too_few(LazyCollection $c): void
{
    $c->hasAny(); // error: TooFewArguments "Too few arguments for Illuminate\Support\LazyCollection::hasAny - expecting key to be passed"
}

/** @param LazyCollection<array-key, mixed> $c */
function lazy_collection_doesnt_contain_too_few(LazyCollection $c): void
{
    $c->doesntContain(); // error: TooFewArguments "Too few arguments for Illuminate\Support\LazyCollection::doesntContain - expecting key to be passed"
}

/** @param LazyCollection<array-key, mixed> $c */
function lazy_collection_doesnt_contain_strict_too_few(LazyCollection $c): void
{
    $c->doesntContainStrict(); // error: TooFewArguments "Too few arguments for Illuminate\Support\LazyCollection::doesntContainStrict - expecting key to be passed"
}

/** @param LazyCollection<array-key, mixed> $c */
function lazy_collection_zip_too_few(LazyCollection $c): void
{
    $c->zip(); // error: TooFewArguments "Too few arguments for Illuminate\Support\LazyCollection::zip - expecting items to be passed"
}

function message_bag_has_too_few(MessageBag $bag): void
{
    $bag->has(); // error: TooFewArguments "Too few arguments for Illuminate\Support\MessageBag::has - expecting key to be passed"
}

function message_bag_missing_too_few(MessageBag $bag): void
{
    $bag->missing(); // error: TooFewArguments "Too few arguments for Illuminate\Support\MessageBag::missing - expecting key to be passed"
}

function service_provider_commands_too_few(ServiceProvider $sp): void
{
    $sp->commands(); // error: TooFewArguments "Too few arguments for Illuminate\Support\ServiceProvider::commands - expecting commands to be passed"
}
?>
