--FILE--
<?php declare(strict_types=1);

namespace Tests\Psalm\LaravelPlugin\Sandbox;

use App\Models\Customer;
use App\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * `refresh()` reloads the attributes, so a nullable one may be null again (ModelAggregateLoadHandler).
 * The readmitted null is not reported on use: a check made before `refresh()` still counts (#1641).
 */
final class CustomerHolder
{
    public function __construct(public Customer $customer) {}

    public function onAPropertyReceiver(): string
    {
        if ($this->customer->email_verified_at === null) {
            return 'unverified';
        }

        $this->customer->refresh();

        return $this->customer->email_verified_at === null ? 'reset' : 'verified';
    }
}

/**
 * @property ?CarbonInterface $published_at
 * @property ?string $title
 */
final class RefreshedArticle extends Model
{
    private ?string $title = null;

    public function onThis(): string
    {
        if ($this->published_at === null) {
            return 'draft';
        }

        $this->refresh();

        return $this->published_at === null ? 'unpublished' : 'published';
    }

    /** A real property is not an attribute, whatever `@property` says: refresh() does not write it. */
    public function contradictionOnARealProperty(string $title): string
    {
        $this->title = $title;
        $this->refresh();

        return $this->title === null ? 'untitled' : 'titled';
    }
}

function null_check_after_refresh(Customer $customer): string
{
    if ($customer->email_verified_at === null) {
        return 'unverified';
    }

    $customer->refresh();

    return $customer->email_verified_at === null ? 'reset' : 'verified';
}

function null_check_on_the_refresh_result(Customer $customer): string
{
    if ($customer->email_verified_at === null) {
        return 'unverified';
    }

    return $customer->refresh()->email_verified_at === null ? 'reset' : 'verified';
}

function compound_condition(Customer $customer, bool $strict): string
{
    if ($strict && $customer->email_verified_at === null) {
        return 'unverified';
    }

    $customer->refresh();
    if ($strict) {
        return $customer->email_verified_at === null ? 'reset' : 'verified';
    }

    return '';
}

function refresh_in_one_branch(Customer $customer, bool $reload): string
{
    if ($customer->email_verified_at === null) {
        return 'unverified';
    }

    if ($reload) {
        $customer->refresh();
    }

    return $customer->email_verified_at === null ? 'reset' : 'verified';
}

function refresh_in_one_branch_when_known_null(Customer $customer, bool $reload): string
{
    if ($customer->email_verified_at !== null) {
        return 'verified';
    }

    if ($reload) {
        $customer->refresh();
    }

    return $customer->email_verified_at !== null ? 'verified later' : 'unverified';
}

function refresh_in_a_loop(Customer $customer): string
{
    if ($customer->email_verified_at !== null) {
        return 'verified';
    }

    for ($i = 0; $i < 3; $i++) {
        $customer->refresh();
        if ($customer->email_verified_at !== null) {
            return 'verified later';
        }
    }

    return 'unverified';
}

function null_before_not_null_after(Customer $customer): string
{
    if ($customer->email_verified_at !== null) {
        return 'verified';
    }

    $customer->refresh();
    /** @psalm-check-type-exact $verifiedAt = CarbonInterface|null */
    $verifiedAt = $customer->email_verified_at;

    return $verifiedAt !== null ? 'verified later' : 'unverified';
}

function takes_customer(Customer $customer): void
{
    echo $customer->id;
}

function takes_date(CarbonInterface $date): void
{
    echo $date->getTimestamp();
}

function instanceof_narrowing_is_kept(Invoice $invoice): void
{
    \assert($invoice->billable instanceof Customer);
    $invoice->refresh();
    takes_customer($invoice->billable);
}

function use_as_a_receiver(Customer $customer): int
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();

    return $customer->email_verified_at->getTimestamp();
}

function use_as_an_argument(Customer $customer): void
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();
    takes_date($customer->email_verified_at);
}

function use_as_a_return_value(Customer $customer): CarbonInterface
{
    \assert($customer->email_verified_at !== null);
    $customer->refresh();

    return $customer->email_verified_at;
}

function contradiction_without_refresh(Customer $customer): string
{
    if ($customer->email_verified_at === null) {
        return 'unverified';
    }

    return $customer->email_verified_at === null ? 'reset' : 'verified';
}

function contradiction_after_an_uncalled_refresh(Customer $customer): string
{
    if ($customer->email_verified_at === null) {
        return 'unverified';
    }

    $reload = $customer->refresh(...);
    $state = $customer->email_verified_at === null ? 'reset' : 'verified';
    $reload();

    return $state;
}

function contradiction_on_a_non_nullable_attribute(Customer $customer): string
{
    if ($customer->id === '') {
        return 'blank';
    }

    $customer->refresh();

    return $customer->id === null ? 'missing' : 'present';
}

/** @property-read ?string $label */
final class RefreshableWidget
{
    public function __get(string $name): ?string
    {
        return $name === '' ? null : $name;
    }

    public function refresh(): void
    {
        echo 'refreshed';
    }
}

function contradiction_after_a_refresh_of_another_object(RefreshableWidget $widget): string
{
    if ($widget->label === null) {
        return 'none';
    }

    $widget->refresh();

    return $widget->label === null ? 'reset' : 'labelled';
}
?>
--EXPECTF--
TypeDoesNotContainNull on line %d: string does not contain null
RedundantCondition on line %d: Type string for $this->title is never null
DocblockTypeContradiction on line %d: Carbon\CarbonInterface does not contain null
RedundantConditionGivenDocblockType on line %d: Docblock-defined type Carbon\CarbonInterface for $customer->email_verified_at is never null
DocblockTypeContradiction on line %d: Carbon\CarbonInterface does not contain null
RedundantConditionGivenDocblockType on line %d: Docblock-defined type Carbon\CarbonInterface for $customer->email_verified_at is never null
DocblockTypeContradiction on line %d: Cannot resolve types for $customer->id - docblock-defined type string does not contain null
DocblockTypeContradiction on line %d: string does not contain null
RedundantConditionGivenDocblockType on line %d: Docblock-defined type non-empty-string for $customer->id is never null
DocblockTypeContradiction on line %d: string does not contain null
RedundantConditionGivenDocblockType on line %d: Docblock-defined type string for $widget->label is never null
