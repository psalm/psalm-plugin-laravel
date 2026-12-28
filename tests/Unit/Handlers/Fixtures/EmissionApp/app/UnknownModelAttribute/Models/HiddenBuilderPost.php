<?php

declare(strict_types=1);

namespace KnownAttributeFixture\Models;

use Illuminate\Database\Eloquent\Model;

/** Its native return type does not tell which builder a static lookup call reaches. */
class HiddenBuilderPost extends Model
{
    protected $table = 'posts';

    /** @var list<string> */
    protected $fillable = ['author_id', 'title', 'body'];

    public function newEloquentBuilder($query)
    {
        return new LookupBuilder($query);
    }
}
