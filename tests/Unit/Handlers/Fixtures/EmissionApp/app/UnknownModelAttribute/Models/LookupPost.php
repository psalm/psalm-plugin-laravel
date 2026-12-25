<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;

/** A static lookup call on this model reaches the userland {@see LookupBuilder}. */
#[UseEloquentBuilder(LookupBuilder::class)]
class LookupPost extends Model
{
    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];
}
