<?php declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use App\Models\Customer;
use App\Models\Vehicle;

/**
 * @mixin Builder<Customer>
 */
final class NonEloquentBuilderMixin {}

final class EloquentBuilderCustomerRepository
{
    /** @return Builder<Customer> */
    public function getNewQuery(): Builder
    {
        $query = (new Customer())->newQuery();
                                                                  \Psalm\Testing\assertType('Builder<Customer>', $query);
        return $query;
    }

    /** @return Builder<Customer> */
    public function getNewModelQuery(): Builder
    {
        $query = (new Customer())->newModelQuery();
                                                                  \Psalm\Testing\assertType('Builder<Customer>', $query);
        return $query;
    }

    /** @param Builder<Customer> $builder */
    public function firstOrFailFromBuilderInstance(Builder $builder): Customer {
        return $builder->firstOrFail();
    }

    /** @param Builder<Customer> $builder */
    public function findOrFailFromBuilderInstance(Builder $builder): Customer {
        return $builder->findOrFail(1);
    }

    /**
    * @param Builder<Customer> $builder
    * @return Collection<int, Customer>
    */
    public function findMultipleOrFailFromBuilderInstance(Builder $builder): Collection {
        return $builder->findOrFail([1, 2]);
    }

    /** @param Builder<Customer> $builder */
    public function findOne(Builder $builder): ?Customer {
        return $builder->find(1);
    }

    /** @param Builder<Customer> $builder */
    public function findViaArray(Builder $builder): Collection {
        return $builder->find([1]);
    }

    /** @return Builder<Customer> */
    public function getWhereBuilderViaInstance(array $attributes): Builder {
        $query = (new Customer())->where($attributes);
                                                                  \Psalm\Testing\assertType('Builder<Customer>', $query);
        return $query;
    }

    public function chunkReturnsTemplatedCollection(): void
    {
        Customer::query()
            ->chunk(10, function (Collection $collection) {
                                                                                                                                
                echo $collection->count(); \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $collection);
            });
    }

    /** chunkById() types its callback like chunk() does, both for a hinted and an unhinted parameter. */
    public function chunkByIdReturnsTemplatedCollection(): void
    {
        Customer::query()
            ->chunkById(10, function (Collection $collection) {
                                                                                                                                
                echo $collection->count(); \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $collection);
            });

        Customer::query()
            ->chunkById(10, function ($collection) {
                                                                                                                                
                echo $collection->count(); \Psalm\Testing\assertType('\\Illuminate\\Database\\Eloquent\\Collection<int, \\App\\Models\\Customer>', $collection);
            });
    }

    /**
     * paginate() resolves to the concrete Illuminate\Pagination class (issue #1052),
     * so the concrete-only getCollection() resolves on the result (subsumes #978).
     *
     * @return LengthAwarePaginator<int, Customer>
     */
    public function testPaginate(): LengthAwarePaginator
    {
        $paginator = Customer::query()->paginate();
                                                                                       

        // getCollection() narrows to Eloquent\Collection when TValue is a Model (issue #1384).
        $_collection = $paginator->getCollection(); \Psalm\Testing\assertType('LengthAwarePaginator<int, Customer>', $paginator);
                                                                                \Psalm\Testing\assertType('Collection<int, Customer>', $_collection);

        return $paginator;
    }

    /** @return Paginator<int, Customer> */
    public function testSimplePaginate(): Paginator
    {
        $paginator = Customer::query()->simplePaginate();
                                                                             \Psalm\Testing\assertType('Paginator<int, Customer>', $paginator);

        return $paginator;
    }

    /** @return CursorPaginator<int, Customer> */
    public function testCursorPaginate(Builder $builder): CursorPaginator
    {
        $paginator = Customer::query()->cursorPaginate();
                                                                                   \Psalm\Testing\assertType('CursorPaginator<int, Customer>', $paginator);

        return $paginator;
    }

    /** @return Builder<Customer> */
    public function getWhereBuilderViaStatic(array $attributes): Builder
    {
      $query = Customer::where($attributes);
                                                                \Psalm\Testing\assertType('Builder<Customer>', $query);
      return $query;
    }

    public function setModelChangesBuilderTemplate(): void
    {
        $_result = Customer::query()->setModel(new Vehicle());
                                                                   \Psalm\Testing\assertType('Builder<Vehicle>', $_result);
    }

//    /** @return Collection<int, Customer> */
//    public function getWhereViaStatic(array $attributes): Collection
//    {
//      return Customer::where($attributes)->get();
//    }
}

/**
* @psalm-param Builder<Customer> $builder
* @psalm-return Builder<Customer>
*/
function can_call_methods_on_underlying_query_builder(Builder $builder): Builder {
    return $builder->orderBy('id', 'asc');
}

function test_whereDateWithDateTimeInterface(Builder $builder): Builder {
    return $builder->whereDate('created_at', '>', new \DateTimeImmutable());
}

function test_whereDateWithString(Builder $builder): Builder {
    return $builder->whereDate('created_at', '>', (new \DateTimeImmutable())->format('d/m/Y'));
}

function test_whereDateWithNull(Builder $builder): Builder
{
    return $builder->whereDate('created_at', '>', null);
}

function test_whereDateWithInt(Builder $builder): Builder
{
    return $builder->whereDate('created_at', '>', 1); // error: InvalidArgument "Argument 3 of Illuminate\Database\Eloquent\Builder::whereDate expects DateTimeInterface|null|string, but 1 provided"
}

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/776
 * Arrow-function closure returns the chained Builder (`mixed`-compatible),
 * not `void` or `static`. Must not raise InvalidArgument.
 */
function test_where_arrow_closure(): Builder
{
    return Customer::query()->where(fn ($q) => $q->where('email', 'x')->orWhere('name', 'y'));
}

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/776
 * Long-form closure with explicit `void` return must remain accepted.
 */
function test_where_long_form_closure(): Builder
{
    return Customer::query()->where(function ($q): void {
        $q->where('email', 'x')->orWhere('name', 'y');
    });
}

/**
 * Regression for https://github.com/psalm/psalm-plugin-laravel/issues/776
 * Same closure shape on firstWhere (a sibling stub fixed in the same PR).
 */
function test_firstWhere_arrow_closure(): ?Customer
{
    return Customer::query()->firstWhere(fn ($q) => $q->where('email', 'x'));
}

function test_non_eloquent_mixin_does_not_use_model_builder_forwarding(): void
{
    $_result = (new NonEloquentBuilderMixin())->where(['id' => 1]);
                                                                      \Psalm\Testing\assertType('NonEloquentBuilderMixin', $_result);
}

function test_scopes_on_builder_contract_preserves_concrete_builder_surface(BuilderContract $query): BuilderContract
{
    $_result = $query->scopes(['active'])->whereNull('deleted_at');
                                                             \Psalm\Testing\assertType('Builder<Model>', $_result);
    return $_result;
}

/**
 * paginate() accepts a Closure $perPage and the fifth $total argument (Laravel v13).
 * These named-argument forms must type-check without TooManyArguments / InvalidArgument.
 */
function test_paginate_accepts_total_and_closure(): void
{
    $_total = Customer::query()->paginate(total: fn (): int => 100);
                                                                                

    $_closure = Customer::query()->paginate(perPage: fn (int $total): int => $total, total: 100); \Psalm\Testing\assertType('LengthAwarePaginator<int, Customer>', $_total);
                                                                                   \Psalm\Testing\assertType('LengthAwarePaginator<int, Customer>', $_closure);
}
?>
