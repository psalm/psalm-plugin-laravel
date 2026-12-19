<?php

declare(strict_types=1);

namespace SchemaPerConnectionFixture\Models;

use Illuminate\Database\Eloquent\Model;

abstract class ConnectionModel extends Model
{
    #[\Override]
    protected $connection = 'subcontract_agreements';
}
