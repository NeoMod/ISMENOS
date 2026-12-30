<?php

namespace App\Models;

use CodeIgniter\Model;

class NotificationRuleModel extends Model
{
    protected $table = 'notification_rules';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'target_id',
        'rule_type',
        'is_enabled',
        'send_time',
        'end_time',
        'interval_minutes',
        'timezone',
        'last_sent_at',
        'last_failed_at',
    ];
}
