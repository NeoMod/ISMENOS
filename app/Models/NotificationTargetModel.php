<?php

namespace App\Models;

use CodeIgniter\Model;

class NotificationTargetModel extends Model
{
    protected $table = 'notification_targets';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'label',
        'service_url',
        'is_enabled',
    ];
}
