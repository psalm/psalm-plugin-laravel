<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use IndirectMethodReferencesFixture\Models\Receipt;

/** @extends Factory<Receipt> */
final class ReceiptFactory extends Factory
{
    #[\Override]
    public function definition(): array
    {
        return [];
    }
}
