<?php declare(strict_types=1);

use App\Models\Customer;

/**
 * SoftDeletes::trashed() and getDeletedAtColumn() only read the model's own "deleted at"
 * attribute or class constant, so a `@psalm-mutation-free` caller may use them.
 */
final class TrashedGuard
{
    public function __construct(private readonly Customer $customer) {}

    /** @psalm-mutation-free */
    public function isActive(): bool
    {
        return ! $this->customer->trashed();
    }

    /** @psalm-mutation-free */
    public function column(): string
    {
        return $this->customer->getDeletedAtColumn();
    }

    /** @psalm-mutation-free */
    public function stillImpure(): void
    {
        $this->customer->restore(); // error: ImpureMethodCall "The context is read-props but method App\Models\Customer::restore requires"
    }
}

/** The Builder pseudo-methods declared by the trait's `@method` tags survive the stub. */
function soft_deletes_pseudo_methods_survive(): void
{
    $_builder = Customer::withTrashed();
                                                                                              \Psalm\Testing\assertType('Illuminate\\Database\\Eloquent\\Builder<Customer>', $_builder);
}
?>
