<?php // a query, relation or model method called on a collection throws

declare(strict_types=1);

namespace App\Sandbox\UndefinedCollectionMethod;

use App\Models\Customer;
use App\Models\Mechanic;
use Illuminate\Support\Collection;

/** @param Collection<int, string> $names */
function clear(Collection $names): void
{
    $names->delete(); // error: UndefinedMagicMethod "Magic method Illuminate\Support\Collection::delete does not exist, it is a method of Illuminate\Database\Eloquent\Builder"
}

function query_result(): void
{
    Customer::query()->get()->delete(); // error: UndefinedMagicMethod "Magic method Illuminate\Database\Eloquent\Collection::delete does not exist, it is a method of Illuminate\Database\Eloquent\Builder"

    $all = Customer::all();
    $all->delete(); // error: UndefinedMagicMethod "Illuminate\Database\Eloquent\Collection::delete does not exist"
    $all->save(); // error: UndefinedMagicMethod "::save does not exist, it is a method of Illuminate\Database\Eloquent\Model"
    $all->orderBy('id'); // error: UndefinedMagicMethod "::orderby does not exist, it is a method of Illuminate\Database\Query\Builder"
    $all->paginate(10); // error: UndefinedMagicMethod "::paginate does not exist"
    $all->filter(static fn(Customer $customer): bool => $customer->exists)->delete(); // error: UndefinedMagicMethod "::delete does not exist"
    $all->where('id', 1)->update([]); // error: UndefinedMagicMethod "::update does not exist"
    $all->pluck('id')->exists(); // error: UndefinedMagicMethod "Illuminate\Support\Collection::exists does not exist, it is a method of Illuminate\Database\Query\Builder"
    $all->groupBy('id')->delete(); // error: UndefinedMagicMethod "::delete does not exist"
    Customer::onlyTrashed()->get()->restore(); // error: UndefinedMagicMethod "::restore does not exist, it is a method of Illuminate\Database\Eloquent\SoftDeletes"
}

function relation_property(Mechanic $mechanic): void
{
    $mechanic->specializations->attach(1); // error: UndefinedMagicMethod "::attach does not exist, it is a method of Illuminate\Database\Eloquent\Relations\BelongsToMany"
}

/** @param Collection<int, string>|null $names */
function nullable(?Collection $names): void
{
    $names?->delete(); // error: UndefinedMagicMethod "::delete does not exist"
    $names->delete(); // error: PossiblyNullReference, UndefinedMagicMethod
}
