<?php

namespace App\Models;

use CodeIgniter\Model;

class NfcTagModel extends Model
{
    protected $table = 'nfc_tags';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps = true;
    protected $allowedFields = [
        'user_id',
        'label',
        'token_hash',
        'action_type',
        'mode',
        'quick_action_id',
        'volume_ml',
        'drink_type_id',
        'container_id',
        'custom_url',
        'is_enabled',
        'last_scanned_at',
    ];

    public function findByToken(string $token): ?array
    {
        return $this->where('token_hash', hash('sha256', $token))->first();
    }
}
