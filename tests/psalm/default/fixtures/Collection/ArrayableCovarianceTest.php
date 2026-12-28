<?php // a typed Collection is accepted where a plain Arrayable is expected
// psalm-tester: requires laravel/framework <14.0.0
declare(strict_types=1);

namespace App\Sandbox\ArrayableCovariance;

use Illuminate\Console\Command;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\Rule;

/** @param Collection<string, int> $totals */
function views(Collection $totals, Factory $factory): void
{
    view('report', $totals);
    $factory->make('report', $totals);
    View::make('report', $totals);
}

/**
 * @param Collection<int, int> $ids
 * @param Collection<int, list{string, int}> $rows
 */
function other_parameters(Collection $ids, Collection $rows, Command $command): void
{
    Rule::in($ids);
    $command->table(['name', 'total'], $rows);
}

/** @param Arrayable<array-key, float> $prices */
function takes_prices(Arrayable $prices): int
{
    return \count($prices->toArray());
}

/** @param Arrayable<int, int|float> $values */
function takes_numbers(Arrayable $values): int
{
    return \count($values->toArray());
}

/** @param Collection<int, int> $counts */
function wider_value(Collection $counts): void
{
    takes_numbers($counts);
}

/** @param Collection<int, string> $names */
function still_rejected(Collection $names, \stdClass $data): void
{
    view('report', $data); // error: InvalidArgument
    takes_prices($names); // error: InvalidArgument
}
