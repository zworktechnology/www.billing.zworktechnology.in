<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Spatie\Permission\Models\Role as BaseRole;

class Role extends BaseRole
{
    use HasUid;
}
