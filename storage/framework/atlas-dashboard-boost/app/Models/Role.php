<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    public const SUPER_ADMIN = 'super_admin';

    public const MARKETING_MANAGER = 'marketing_manager';

    public const MARKETING_STAFF = 'marketing_staff';
}
