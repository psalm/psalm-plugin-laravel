<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo as CustomerRelation;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use KnownAttributeFixture\Models\Post;

trait NonModelHostedRelation
{
    public function nonModelCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

trait UnregisteredHostedRelation
{
    public function unregisteredCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}

/**
 * @psalm-type BareRelation = BelongsTo
 * @method BelongsTo<Publisher, Book> magicPublisher()
 */
final class Book extends Model
{
    use HostedRelation {
        traitCustomer as aliasedCustomer;
        rankedCustomers as aliasedRankedCustomers;
    }
    use NonModelHostedRelation;
    use SharedRelations;
    use UnregisteredHostedRelation;

    public ?BelongsTo $bareProperty = null;

    private BookEdition $edition;

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function cyclicPublisher(): BelongsTo
    {
        return $this->edition->cyclicPublisher();
    }

    public function branchedUnregisteredPublisher(bool $include): BelongsTo
    {
        if ($include) {
            return $this->edition->publisher();
        }

        return $this->edition->unregisteredPublisher();
    }

    public function resharedRankedCustomers(): BelongsToMany
    {
        return $this->rankedCustomers();
    }

    /** @return BelongsTo<Publisher, Book> */
    protected function protectedPublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    /** @return BelongsTo<Publisher, Book> */
    private function privatePublisher(): BelongsTo
    {
        return $this->belongsTo(Publisher::class);
    }

    public function customerThroughPublisher(): HasManyThrough
    {
        return $this->hasManyThrough(Customer::class, Publisher::class);
    }

    public function customer(?BelongsTo $alsoBare = null): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function unscopedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function unscopedCustomerWithKeys(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id')->withoutGlobalScopes();
    }

    public function interceptedUnscopedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->WithoutGlobalScopes();
    }

    public function unscopedCustomerWithArgument(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes([]);
    }

    public function unscopedCustomBuilder(): BelongsTo
    {
        return $this->belongsTo(Post::class)->withoutGlobalScopes();
    }

    public function unscopedWithPrelude(): BelongsTo
    {
        BelongsTo::macro('withoutGlobalScopes', static fn(): string => 'intercepted');

        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function unscopedWithExecutableKey(): BelongsTo
    {
        return $this->belongsTo(Customer::class, self::registerMacroAndReturnKey())->withoutGlobalScopes();
    }

    private static function registerMacroAndReturnKey(): string
    {
        BelongsTo::macro('withoutGlobalScopes', static fn(): string => 'intercepted');

        return 'customer_id';
    }

    /** @return BelongsTo<Customer, Book> */
    public function secondTarget(): BelongsTo
    {
        throw new \LogicException();
    }

    public function nullableCustomer(bool $include): ?BelongsTo
    {
        if (!$include) {
            return null;
        }

        return $this->belongsTo(Customer::class);
    }

    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class);
    }

    public static function staticCustomer(self $model): BelongsTo
    {
        return $model->belongsTo(Customer::class);
    }

    public static function staticForeign(Customer $model): BelongsTo
    {
        return $model->belongsTo(Customer::class);
    }

    public function instanceForeign(Customer $model): BelongsTo
    {
        return $model->belongsTo(Customer::class);
    }

    public function delegatedForeign(): BelongsTo
    {
        return $this->instanceForeign(new Customer());
    }

    public function branchedForeign(bool $include, Customer $model): BelongsTo
    {
        if ($include) {
            return $model->belongsTo(Customer::class);
        }

        return $this->belongsTo(Customer::class);
    }

    public function namedPivot(): BelongsToMany
    {
        return $this->belongsToMany(table: 'book_customer', related: Customer::class)
            ->using(class: SpecializationPivot::class)
            ->as(accessor: 'membership');
    }

    public function forwardedFactory(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->as('membership')->where('active', true);
    }

    public function forwardedDelegate(): BelongsToMany
    {
        return $this->dynamicAccessor('ignored')->as('membership')->where('active', true);
    }

    public function forwardedStub(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->as('membership')->latest();
    }

    /** @param class-string<Pivot> $table */
    public function dynamicPivotTable(string $table): BelongsToMany
    {
        return $this->belongsToMany(related: Customer::class, table: $table);
    }

    /** @param class-string<Pivot> $pivot */
    public function dynamicUsing(string $pivot): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->using(class: $pivot);
    }

    public function dynamicAccessor(string $accessor): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)->as(accessor: $accessor);
    }

    /** @param class-string<Pivot> $pivot */
    public function outerDynamicMutators(string $pivot, string $accessor): BelongsToMany
    {
        return $this->belongsToMany(Customer::class)
            ->using(Pivot::class)->using($pivot)
            ->as('membership')->as($accessor);
    }

    public function delegatedDynamicAccessor(): BelongsToMany
    {
        return $this->dynamicAccessor('membership')->withPivot('role');
    }

    public function delegatedKnownAccessor(): BelongsToMany
    {
        return $this->dynamicAccessor('ignored')->as('membership');
    }

    public function knownAccessorOnly(): BelongsToMany
    {
        return $this->dynamicUsing(SpecializationPivot::class)->as('membership');
    }

    public function delegatedKnownPivot(): BelongsToMany
    {
        return $this->dynamicUsing(Pivot::class)->using(SpecializationPivot::class);
    }

    /** @param class-string<Pivot> $table */
    public function directKnownPivot(string $table, string $accessor): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, $table)
            ->using(SpecializationPivot::class)
            ->as($accessor)->as('membership');
    }

    public function branchedDynamicAccessor(bool $include, string $accessor): BelongsToMany
    {
        if ($include) {
            return $this->belongsToMany(Customer::class)->as($accessor)->withPivot('role');
        }

        return $this->belongsToMany(Customer::class)->withPivot('role');
    }

    public function unresolvedMorph(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param class-string<Model> $related */
    public function dynamicRelated(string $related): BelongsTo
    {
        return $this->belongsTo($related);
    }

    /** @param class-string<Model> $intermediate */
    public function dynamicIntermediate(string $intermediate): HasManyThrough
    {
        return $this->hasManyThrough(Customer::class, $intermediate);
    }

    public function superclass(): Relation
    {
        return $this->belongsTo(Customer::class);
    }

    public function differentRelation(): HasOne
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo */
    public function docblock(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return ?CustomerRelation Reports no issue from this description. */
    public function docblockNullableAlias(): ?BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Customer, Book>
     * @phpstan-return null|CustomerRelation
     */
    public function docblockPhpstanWins(): ?BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Customer, Book>
     * @phpstan-return BelongsTo<Customer, Book>
     * @psalm-return \Illuminate\Database\Eloquent\Relations\BelongsTo|null
     */
    public function docblockPsalmWins(): ?BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo */
    public function docblockWrittenNonNull(): ?BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo|null */
    public function docblockWrittenNullable(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<BelongsTo, Collection> */
    public function docblockNested(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo
     * @phpstan-return BelongsTo
     * @psalm-return HasOne
     */
    public function docblockConflict(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BareRelation */
    public function docblockTypeAlias(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @param class-string<Model> $related
     * @return BelongsTo
     */
    public function docblockUnresolved(string $related): BelongsTo
    {
        return $this->belongsTo($related);
    }

    public function union(): BelongsTo|int
    {
        return $this->belongsTo(Customer::class);
    }

    public function collection(): Collection
    {
        return \collect([1]);
    }
}

\class_alias(Book::class, 'RelationReturnFixture\BookAlias');

function checkRelations(Book $book, bool $include): void
{
    $customer = $book->customer();
    /** @psalm-check-type-exact $customer = BelongsTo<Customer, Book> */
    $unscopedCustomer = $book->unscopedCustomer();
    /** @psalm-check-type-exact $unscopedCustomer = BelongsTo<Customer, Book> */
    $unscopedCustomerWithKeys = $book->unscopedCustomerWithKeys();
    /** @psalm-check-type-exact $unscopedCustomerWithKeys = BelongsTo<Customer, Book> */
    $interceptedUnscopedCustomer = $book->interceptedUnscopedCustomer();
    /** @psalm-check-type-exact $interceptedUnscopedCustomer = BelongsTo<Customer, Book> */
    $traitCustomer = $book->traitCustomer();
    /** @psalm-check-type-exact $traitCustomer = BelongsTo<Customer, Book> */
    $sharedCustomer = $book->sharedCustomer();
    /** @psalm-check-type-exact $sharedCustomer = BelongsTo<Customer, Book> */
    $nullable = $book->nullableCustomer($include);
    /** @psalm-check-type-exact $nullable = BelongsTo<Customer, Book>|null */
    $customers = $book->customers();
    /** @psalm-check-type-exact $customers = BelongsToMany<Customer, Book, Pivot, 'pivot'> */
    $staticCustomer = Book::staticCustomer($book);
    /** @psalm-check-type-exact $staticCustomer = BelongsTo<Customer, Book> */
    $namedPivot = $book->namedPivot();
    /** @psalm-check-type-exact $namedPivot = BelongsToMany<Customer, Book, SpecializationPivot, 'membership'> */
    $forwardedFactory = $book->forwardedFactory();
    /** @psalm-check-type-exact $forwardedFactory = BelongsToMany<Customer, Book, Pivot, 'membership'> */
    $forwardedDelegate = $book->forwardedDelegate();
    /** @psalm-check-type-exact $forwardedDelegate = BelongsToMany<Customer, Book, Pivot, 'membership'> */
    $forwardedStub = $book->forwardedStub();
    /** @psalm-check-type-exact $forwardedStub = BelongsToMany<Customer, Book, Pivot, 'membership'> */
    $dynamicPivot = $book->dynamicUsing(Pivot::class);
    /** @psalm-check-type-exact $dynamicPivot = BelongsToMany<Customer, Book, Pivot, 'pivot'> */
    $knownAccessor = $book->delegatedKnownAccessor();
    /** @psalm-check-type-exact $knownAccessor = BelongsToMany<Customer, Book, Pivot, 'membership'> */
    $knownPivot = $book->delegatedKnownPivot();
    /** @psalm-check-type-exact $knownPivot = BelongsToMany<Customer, Book, SpecializationPivot, 'pivot'> */
    $directKnownPivot = $book->directKnownPivot(Pivot::class, 'ignored');
    /** @psalm-check-type-exact $directKnownPivot = BelongsToMany<Customer, Book, SpecializationPivot, 'membership'> */
    $branchedPivot = $book->branchedDynamicAccessor($include, 'membership');
    /** @psalm-trace $branchedPivot */
    \array_key_exists(new \stdClass(), []);
    $ranked = $book->rankedCustomers();
    /** @psalm-trace $ranked */
    $aliasedRanked = $book->aliasedRankedCustomers();
    /** @psalm-trace $aliasedRanked */
    $resharedRanked = $book->resharedRankedCustomers();
    /** @psalm-trace $resharedRanked */
    $branchedUnregistered = $book->branchedUnregisteredPublisher($include);
    /** @psalm-check-type-exact $branchedUnregistered = BelongsTo<Model, Model> */
    \get_debug_type($branchedUnregistered);
}
