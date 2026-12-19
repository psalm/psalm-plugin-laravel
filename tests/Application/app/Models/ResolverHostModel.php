<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A non-final model with a subclass that dispatches magic calls itself ({@see MagicCallModel}). */
class ResolverHostModel extends Model {}
