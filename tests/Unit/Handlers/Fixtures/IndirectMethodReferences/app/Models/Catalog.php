<?php

declare(strict_types=1);

namespace IndirectMethodReferencesFixture\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Laravel finds the factory of a `HasFactory` model by name (#2683). */
final class Product extends Model
{
    use HasFactory;
}

abstract class BaseVariant extends Model
{
    use HasFactory;
}

final class Variant extends BaseVariant {}

/** Only a route file names it, at its top level. */
final class Invoice extends Model
{
    use HasFactory;
}

/** Only a free function names it. */
final class Receipt extends Model
{
    use HasFactory;
}

/** No live code names it (only a dead method, a property type and a function that never names it): its factory stays dead. */
final class Orphan extends Model
{
    use HasFactory;
}
