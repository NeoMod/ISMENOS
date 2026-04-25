<?php

namespace App\Models;

use CodeIgniter\Model;

class DailyGoalModel extends Model
{
    protected $table = 'daily_goals';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'goal_date',
        'target_ml',
        'note',
    ];
}
