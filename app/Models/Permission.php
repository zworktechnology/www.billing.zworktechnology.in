<?php

namespace App\Models;

use App\Models\Concerns\HasUid;
use Spatie\Permission\Models\Permission as BasePermission;

class Permission extends BasePermission
{
    use HasUid;
}
