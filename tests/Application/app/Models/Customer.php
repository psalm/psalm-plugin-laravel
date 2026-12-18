<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Car owner who brings vehicles to the repair shop.
 *
 * Authenticatable model with all accessor/mutator patterns and scopes.
 *
 * @property string $id
 * @property CarbonInterface|null $email_verified_at
 * @property Vehicle|null $primary_vehicle Nullable HasOne relationship to the Vehicle Model
 * @property non-empty-string $first_name_using_legacy_accessor
 * @property int<0, max> $vehicles_count Declared to verify @property takes precedence over aggregate type inference
 * @property int<0, 10> $work_orders_count Declared to verify @property also wins over a proven loadCount()
 * @property int|null $vehicles_max_year Declared to verify @property wins over the column-aware withMax() type
 *
 * @psalm-taint-source pii $first_name Personal data: reads of the accessor are `pii` taint sources
 */
class Customer extends Authenticatable
{
    use SoftDeletes;

    protected $table = 'customers';

    /**
     * The customer's primary vehicle (first registered).
     *
     * @psalm-return HasOne<Vehicle, $this>
     */
    public function primaryVehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class);
    }

    /**
     * Latest acquired vehicle (HasOneOfMany).
     *
     * @psalm-return HasOne<Vehicle, $this>
     */
    public function latestVehicle(): HasOne
    {
        return $this->hasOne(Vehicle::class)->latestOfMany('acquired_at');
    }

    /**
     * All vehicles belonging to this customer.
     *
     * @psalm-return HasMany<Vehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /**
     * All work orders for this customer's vehicles.
     *
     * @psalm-return HasManyThrough<WorkOrder, Vehicle, $this>
     */
    public function workOrders(): HasManyThrough
    {
        return $this->hasManyThrough(WorkOrder::class, Vehicle::class);
    }

    /**
     * Admin bookmarks for this customer (inverse of Admin::customers()).
     *
     * @psalm-return MorphToMany<Admin>
     */
    public function bookmarkedAdmins(): MorphToMany
    {
        return $this->morphedByMany(Admin::class, 'bookmarkable');
    }

    /**
     * No declared return type — exercises the AST body inference path.
     */
    public function latestReport()
    {
        return $this->morphOne(DamageReport::class, 'reportable');
    }

    /**
     * Legacy scope: called as Customer::query()->active().
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }

    /**
     * Modern scope using #[Scope] attribute (Laravel 12+): called as Customer::query()->verified().
     */
    #[Scope]
    public function verified(Builder $query): void
    {
        $query->whereNotNull('email_verified_at');
    }

    /**
     * Variance lock for the higher-order where proxy: calling `->orWhere->scope()` inside a
     * non-final model method whose return is typed `Builder<self>` must NOT raise
     * InvalidReturnStatement. The proxy carries `@template-covariant TModel`, so the inferred
     * `Builder<Customer>` (Model&static collapses to Customer) satisfies `Builder<self>`.
     * See HigherOrderBuilderProxy.phpstub and issue #1062.
     *
     * @return Builder<self>
     */
    public function activeOrVerified(): Builder
    {
        return static::query()->orWhere->verified();
    }

    /**
     * Value-returning scope: ->first() returns ?self. Laravel's Builder::callScope evaluates
     * `$scope(...) ?? $this`, so the null result is swapped for the builder and a forwarded
     * call (Customer::query()->firstActive(), Customer::firstActive()) is `self | Builder<self>`,
     * never null. Exercises issue #1053.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFirstActive($query): ?self
    {
        return $query->where('active', 1)->first();
    }

    /**
     * Non-null scalar value-returning scope: count() never returns null, so the `?? $this`
     * fallback is dead and a forwarded call is a plain int, with no Builder union (issue #1053).
     *
     * @param  Builder<self>  $query
     */
    public function scopeActiveCount($query): int
    {
        return $query->where('active', 1)->count();
    }

    /**
     * Legacy scope with a parameter: called as Customer::query()->ofName('Ada').
     * Exercises the instance-call params hand-off (the caller passes everything after $query).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfName($query, string $name)
    {
        return $query->where('name', $name);
    }

    /**
     * Legacy scope with a defaulted parameter: called as Customer::query()->ofStatus().
     * A zero-arg call must not emit TooFewArguments.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfStatus($query, string $status = 'active')
    {
        return $query->where('status', $status);
    }

    /**
     * Legacy variadic scope: called as Customer::query()->ofNames('Ada', 'Bo').
     *
     * Exercises variadic forwarding: the native variadic flag on `...$names` must survive the
     * leading-$query slice in getScopeParams() so a zero-arg call is allowed (variadic =
     * optional, no TooFewArguments) and extra args draw no TooManyArguments, while each forwarded
     * value is still checked against the `string` element type.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfNames($query, string ...$names)
    {
        return $query->whereIn('name', $names);
    }

    public function getFirstNameUsingLegacyAccessorAttribute(): string
    {
        return $this->name;
    }

    /** Legacy setter */
    public function setNicknameAttribute(string $value): void
    {
        $this->attributes['nickname'] = \strtolower($value);
    }

    /**
     * Modern Accessor, see https://laravel.com/docs/master/eloquent-mutators#accessors-and-mutators
     *
     * @return Attribute<string, string>
     */
    protected function firstName(): Attribute
    {
        return Attribute::make(
            get: fn(mixed $value): string => \ucfirst((string) $value),
            set: fn(string $value): string => \strtolower($value),
        );
    }

    /**
     * Read-only Attribute — TSet is never, so writes should be rejected.
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(
            fn(mixed $value): string => 'computed',
        );
    }
}
