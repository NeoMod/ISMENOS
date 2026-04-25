<?php

namespace App\Services;

use App\Models\QuickActionModel;

class QuickActionService
{
    public function __construct(private readonly QuickActionModel $quickActions = new QuickActionModel())
    {
    }

    public function enabledForUser(int $userId): array
    {
        return $this->quickActions
            ->where('user_id', $userId)
            ->where('is_enabled', 1)
            ->orderBy('sort_order', 'ASC')
            ->findAll();
    }

    public function normalizePayload(int $userId, array $payload): array
    {
        $payload['user_id'] = $userId;

        if (array_key_exists('volume_ml', $payload) && $payload['volume_ml'] !== null) {
            $payload['volume_ml'] = max(1, (int) $payload['volume_ml']);
        }

        $payload['is_enabled'] = (int) ($payload['is_enabled'] ?? 1);
        $payload['sort_order'] = (int) ($payload['sort_order'] ?? 0);

        return $payload;
    }
}
