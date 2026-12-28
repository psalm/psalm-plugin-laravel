<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Models\Invoice;

/** @extends Factory<Invoice> */
final class InvoiceFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
