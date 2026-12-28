<?php declare(strict_types=1);

use App\Builders\BuilderMacroModelBuilder;
use App\Builders\VehicleBuilder;
use App\Models\BuilderMacroModel;
use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use function Psalm\Testing\assertType;

/**
 * The closure of a nested `where()` / `orWhere()` receives the custom builder of the model.
 *
 * @see https://github.com/psalm/psalm-plugin-laravel/issues/1677
 */

/**
 * A builder that is not the builder of its model.
 *
 * @extends Builder<Vehicle>
 */
final class VehicleReportBuilder extends Builder
{
    public function electric(): self
    {
        return $this->where(function (VehicleBuilder $q): void {
            $q->whereElectric();
        });
    }
}

function test_typed_closure_param(Customer $customer): void
{
    Vehicle::query()->where(function (VehicleBuilder $q): void {
        $q->whereElectric();
    });
    Vehicle::where(function (VehicleBuilder $q): void {
        $q->whereElectric();
    });
    $customer->vehicles()->where(function (VehicleBuilder $q): void {
        $q->whereElectric();
    });
    BuilderMacroModel::query()->where(function (BuilderMacroModelBuilder $q): void {
        $q->where('id', 1);
    });
}

function test_wider_builder_is_accepted(): void
{
    Vehicle::query()->where(fn (Builder $q): Builder => $q->where('year', 2020));
    Vehicle::query()->orWhere(fn (Builder $q): Builder => $q->where('year', 2020));
}

function test_untyped_closure_param(Customer $customer): void
{
    Vehicle::query()->where(function ($q): void {
        $q->whereElectric()->orWhere(function ($nested): void {
            $nested->whereElectric();
            assertType('VehicleBuilder<Vehicle>', $nested);
        });
        assertType('VehicleBuilder<Vehicle>', $q);
    });
    Vehicle::orWhere(function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    });
    $customer->vehicles()->orWhere(function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    });
}

function test_literal_null_operator_is_nested(): void
{
    Vehicle::query()->where(function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }, null, null, 'or');
    Vehicle::query()->where(boolean: 'or', column: function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    });
    Vehicle::query()->orWhere(function ($q): void {
        $q->whereElectric();
        assertType('VehicleBuilder<Vehicle>', $q);
    }, null, null);
}
?>
