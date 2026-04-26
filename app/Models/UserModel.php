<?php

namespace App\Models;

use CodeIgniter\Model;

class UserModel extends Model
{
    protected $table = 'users';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'display_name',
        'login_name',
        'password_hash',
        'is_admin',
        'timezone',
        'daily_target_ml',
        'preferred_unit',
        'theme',
    ];
}
