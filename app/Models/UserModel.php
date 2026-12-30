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
        'is_enabled',
        'timezone',
        'daily_target_ml',
        'preferred_unit',
        'theme',
        'quiet_start',
        'quiet_end',
    ];

    /**
     * Reduces a user row to the fields safe to return to clients; never includes credentials.
     *
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    public static function publicProfile(array $user): array
    {
        return array_intersect_key($user, array_flip([
            'id',
            'display_name',
            'timezone',
            'daily_target_ml',
            'preferred_unit',
            'theme',
            'quiet_start',
            'quiet_end',
        ]));
    }
}
