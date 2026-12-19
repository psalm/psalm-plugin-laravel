<?php

declare(strict_types=1);

namespace App\Builders;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Generic custom builder with an own template that does not carry the model: the model is fixed to Customer.
 *
 * @template TOther of Model
 * @extends Builder<Customer>
 */
final class FixedModelGenericBuilder extends Builder {}
