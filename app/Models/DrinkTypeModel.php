<?php

namespace App\Models;

use CodeIgniter\Model;

class DrinkTypeModel extends Model
{
    protected $table = 'drink_types';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'name',
        'hydration_factor',
        'color',
        'is_default',
        'sort_order',
    ];
}
