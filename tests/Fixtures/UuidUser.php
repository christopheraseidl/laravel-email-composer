<?php

namespace CSeidl\EmailComposer\Tests\Fixtures;

use Illuminate\Database\Eloquent\Concerns\HasUuids;

/** A user model with UUID keys, in a table other than `users`. */
class UuidUser extends User
{
    use HasUuids;

    protected $table = 'accounts';
}
