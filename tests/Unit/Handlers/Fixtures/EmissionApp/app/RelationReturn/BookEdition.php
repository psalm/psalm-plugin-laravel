<?php

declare(strict_types=1);

namespace RelationReturnFixture;

use App\Models\Customer;
use App\Models\SpecializationPivot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\Pivot;
use UnregisteredRelationFixture\Unregistered;

/**
 * @property-read Book $book
 * @property-read ConcreteTargetBook $conflictingBook
 */
final class BookEdition extends Model
{
    private Book $nativeBook;
    /** @var Book */
    private $documentedBook;
    private BookAlias $aliasedBook;
    private Book $conflictingBook;
    private ?Book $maybeBook;
    private Book|ConcreteTargetBook $eitherBook;
    private PublisherSource $interfaceBook;
    private OpenTargetBook $openBook;
    private ConcreteTargetBook $concreteBook;
    private Unregistered $unregisteredBook;
    private static Book $staticBook;

    public function publisher(): BelongsTo
    {
        return $this->book->publisher();
    }

    public function unregisteredCustomer(): BelongsTo
    {
        return $this->unregisteredBook->customer();
    }

    public function unregisteredPublisher(): BelongsTo
    {
        return $this->unregisteredBook->registeredPublisher();
    }

    public function lateBoundVolumes(): HasMany
    {
        return $this->concreteBook->lateBoundVolumes();
    }

    public function nativePublisher(): BelongsTo
    {
        return $this->nativeBook->publisher();
    }

    public function documentedPublisher(): BelongsTo
    {
        return $this->documentedBook->publisher();
    }

    public function inheritedPublisher(): BelongsTo
    {
        return $this->concreteBook->inheritedPublisher();
    }

    public function overriddenPublisher(): BelongsTo
    {
        return $this->concreteBook->overriddenPublisher();
    }

    public function aliasedCustomer(): BelongsTo
    {
        return $this->aliasedBook->aliasedCustomer();
    }

    public function deepPublisher(): BelongsTo
    {
        return $this->concreteBook->delegatedPublisher();
    }

    public function publisherOrNull(bool $include): ?BelongsTo
    {
        if (!$include) {
            return null;
        }

        return $this->book->publisher();
    }

    public function sameOwner(bool $useNative): BelongsTo
    {
        if ($useNative) {
            return $this->nativeBook->publisher();
        }

        return $this->book->publisher();
    }

    public function throughPublisher(): HasManyThrough
    {
        return $this->book->customerThroughPublisher();
    }

    public function pivotPublisher(): BelongsToMany
    {
        return $this->book->namedPivot()->as('edition')->withPivot('role');
    }

    public function declaredPivot(): BelongsToMany
    {
        return $this->book->rankedCustomers();
    }

    public function aliasedDeclaredPivot(): BelongsToMany
    {
        return $this->book->aliasedRankedCustomers();
    }

    /** @return BelongsToMany<Customer, Book, Pivot&object{role:int}, 'pivot'> */
    public function shapedProperty(): BelongsToMany
    {
        return $this->book->customers()->withPivot('role');
    }

    public function reshapedProperty(): BelongsToMany
    {
        return $this->shapedProperty();
    }

    public function uncertainPivot(string $accessor): BelongsToMany
    {
        return $this->book->dynamicAccessor($accessor);
    }

    /** @param class-string<Model> $intermediate */
    public function uncertainThrough(string $intermediate): HasManyThrough
    {
        return $this->book->dynamicIntermediate($intermediate);
    }

    public function nullableProperty(): BelongsTo
    {
        return $this->maybeBook->publisher();
    }

    public function unionProperty(): BelongsTo
    {
        return $this->eitherBook->publisher();
    }

    public function interfaceProperty(): BelongsTo
    {
        return $this->interfaceBook->inheritedPublisher();
    }

    public function openProperty(): BelongsTo
    {
        return $this->openBook->inheritedPublisher();
    }

    public function staticProperty(): BelongsTo
    {
        return $this->staticBook->publisher();
    }

    public function conflictingProperty(): BelongsTo
    {
        return $this->conflictingBook->publisher();
    }

    public function nullableTarget(bool $include): BelongsTo
    {
        return $this->book->nullablePublisher($include);
    }

    public function staticTarget(): BelongsTo
    {
        return $this->book->staticPublisher($this->book);
    }

    public function protectedTarget(): BelongsTo
    {
        return $this->book->protectedPublisher();
    }

    public function privateTarget(): BelongsTo
    {
        return $this->book->privatePublisher();
    }

    public function magicTarget(): BelongsTo
    {
        return $this->book->magicPublisher();
    }

    public function dynamicTarget(string $method): BelongsTo
    {
        return $this->book->$method();
    }

    public function dynamicProperty(string $property): BelongsTo
    {
        return $this->$property->publisher();
    }

    public function foreignTarget(Publisher $foreign): BelongsTo
    {
        return $this->book->foreignPublisher($foreign);
    }

    public function cyclicPublisher(): BelongsTo
    {
        return $this->book->cyclicPublisher();
    }

    public function differentOwners(bool $original): BelongsTo
    {
        if ($original) {
            return $this->book->publisher();
        }

        return $this->concreteBook->inheritedPublisher();
    }
}

function checkPropertyDelegation(BookEdition $edition, Publisher $foreign, bool $include): void
{
    $publisher = $edition->publisher();
    /** @psalm-check-type-exact $publisher = BelongsTo<Publisher, Book> */
    $native = $edition->nativePublisher();
    /** @psalm-check-type-exact $native = BelongsTo<Publisher, Book> */
    $documented = $edition->documentedPublisher();
    /** @psalm-check-type-exact $documented = BelongsTo<Publisher, Book> */
    $inherited = $edition->inheritedPublisher();
    /** @psalm-check-type-exact $inherited = BelongsTo<Publisher, ConcreteTargetBook> */
    $overridden = $edition->overriddenPublisher();
    /** @psalm-check-type-exact $overridden = BelongsTo<Publisher, ConcreteTargetBook> */
    $alias = $edition->aliasedCustomer();
    /** @psalm-check-type-exact $alias = BelongsTo<Customer, Book> */
    $deep = $edition->deepPublisher();
    /** @psalm-check-type-exact $deep = BelongsTo<Publisher, Book> */
    $nullable = $edition->publisherOrNull($include);
    /** @psalm-check-type-exact $nullable = BelongsTo<Publisher, Book>|null */
    $same = $edition->sameOwner($include);
    /** @psalm-check-type-exact $same = BelongsTo<Publisher, Book> */
    $through = $edition->throughPublisher();
    /** @psalm-check-type-exact $through = HasManyThrough<Customer, Publisher, Book> */
    $pivot = $edition->pivotPublisher();
    /** @psalm-check-type-exact $pivot = BelongsToMany<Customer, Book, SpecializationPivot&object{role:mixed}, 'edition'> */
    $uncertainPivot = $edition->uncertainPivot('edition');
    /** @psalm-check-type-exact $uncertainPivot = BelongsToMany<Customer, Book, Pivot, 'pivot'> */
    $uncertainThrough = $edition->uncertainThrough(Publisher::class);
    /** @psalm-check-type-exact $uncertainThrough = HasManyThrough<Model, Model, Model> */
    $nullableProperty = $edition->nullableProperty();
    /** @psalm-check-type-exact $nullableProperty = BelongsTo<Model, Model> */
    $union = $edition->unionProperty();
    /** @psalm-check-type-exact $union = BelongsTo<Model, Model> */
    $interface = $edition->interfaceProperty();
    /** @psalm-check-type-exact $interface = BelongsTo<Model, Model> */
    $open = $edition->openProperty();
    /** @psalm-check-type-exact $open = BelongsTo<Model, Model> */
    $staticProperty = $edition->staticProperty();
    /** @psalm-check-type-exact $staticProperty = BelongsTo<Model, Model> */
    $conflict = $edition->conflictingProperty();
    /** @psalm-check-type-exact $conflict = BelongsTo<Model, Model> */
    $nullableTarget = $edition->nullableTarget($include);
    /** @psalm-check-type-exact $nullableTarget = BelongsTo<Model, Model> */
    $static = $edition->staticTarget();
    /** @psalm-check-type-exact $static = BelongsTo<Model, Model> */
    $protected = $edition->protectedTarget();
    /** @psalm-check-type-exact $protected = BelongsTo<Model, Model> */
    $private = $edition->privateTarget();
    /** @psalm-check-type-exact $private = BelongsTo<Model, Model> */
    $magic = $edition->magicTarget();
    /** @psalm-check-type-exact $magic = BelongsTo<Model, Model> */
    $dynamic = $edition->dynamicTarget('publisher');
    /** @psalm-check-type-exact $dynamic = BelongsTo<Model, Model> */
    $dynamicProperty = $edition->dynamicProperty('book');
    /** @psalm-check-type-exact $dynamicProperty = BelongsTo<Model, Model> */
    $foreignOwner = $edition->foreignTarget($foreign);
    /** @psalm-check-type-exact $foreignOwner = BelongsTo<Model, Model> */
    $cycle = $edition->cyclicPublisher();
    /** @psalm-check-type-exact $cycle = BelongsTo<Model, Model> */
    $different = $edition->differentOwners($include);
    /** @psalm-check-type-exact $different = BelongsTo<Model, Model> */
    unset($different);
}

function checkPrivateDispatch(ConcreteTargetBook $book): void
{
    $relation = $book->lexicallyPrivatePublisher($book);
    /** @psalm-check-type-exact $relation = BelongsTo<Model, Model> */
    \get_debug_type($relation);
}

function checkDeclaredPivotDelegation(BookEdition $edition): void
{
    $declared = $edition->declaredPivot();
    /** @psalm-trace $declared */
    $aliasedDeclared = $edition->aliasedDeclaredPivot();
    /** @psalm-trace $aliasedDeclared */
    $shaped = $edition->shapedProperty();
    /** @psalm-trace $shaped */
    $reshaped = $edition->reshapedProperty();
    /** @psalm-trace $reshaped */
    \get_debug_type($reshaped);
}

function checkUnregisteredDelegation(BookEdition $edition, Unregistered $book): void
{
    $direct = $book->customer();
    /** @psalm-check-type-exact $direct = BelongsTo<Model, Model> */
    $wrapper = $edition->unregisteredCustomer();
    /** @psalm-check-type-exact $wrapper = BelongsTo<Model, Model> */
    $nested = $edition->unregisteredPublisher();
    /** @psalm-check-type-exact $nested = BelongsTo<Model, Model> */
    \get_debug_type($nested);
}

function checkLateBoundDelegation(BookEdition $edition): void
{
    $volumes = $edition->lateBoundVolumes();
    /** @psalm-check-type-exact $volumes = HasMany<Model, Model> */
    BookEdition::query()->whereHas('lateBoundVolumes', static function ($builder): void {
        /** @psalm-check-type-exact $builder = mixed */
        \get_debug_type($builder);
    });
    BookEdition::query()->whereHas('lateBoundVolumes', /** @param Builder<ConcreteTargetBook> $builder */ static function (Builder $builder): void {
        $builder->whereKey(1);
    });
}
