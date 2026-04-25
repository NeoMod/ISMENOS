<?php

namespace App\Models;

use CodeIgniter\Model;

class ContainerModel extends Model
{
    protected $table = 'containers';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'name',
        'capacity_ml',
        'is_enabled',
        'sort_order',
    ];
}
