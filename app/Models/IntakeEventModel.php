<?php

namespace App\Models;

use CodeIgniter\Model;

class IntakeEventModel extends Model
{
    protected $table = 'intake_events';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'event_time',
        'volume_ml',
        'effective_volume_ml',
        'drink_type_id',
        'hydration_factor',
        'source',
        'container_id',
        'quick_action_id',
        'nfc_tag_id',
        'note',
        'undo_of_event_id',
        'undone_at',
        'metadata',
    ];
}
