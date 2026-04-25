<?php

namespace App\Models;

use CodeIgniter\Model;

class QuickActionModel extends Model
{
    protected $table = 'quick_actions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'label',
        'volume_ml',
        'drink_type_id',
        'container_id',
        'icon',
        'color',
        'is_enabled',
        'sort_order',
    ];
}
