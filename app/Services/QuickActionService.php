<?php

namespace App\Services;

class QuickActionService
{
    public function normalizePayload(int $userId, array $payload, bool $create): array
    {
        OwnedReferences::assertOwned($userId, $payload);
        $payload['user_id'] = $userId;

        if (array_key_exists('volume_ml', $payload) && $payload['volume_ml'] !== null) {
            $payload['volume_ml'] = max(1, (int) $payload['volume_ml']);
        }

        // A partial update must not reset fields it leaves out.
        foreach (['is_enabled' => 1, 'sort_order' => 0] as $field => $default) {
            if ($create || array_key_exists($field, $payload)) {
                $payload[$field] = (int) ($payload[$field] ?? $default);
            }
        }

        return $payload;
    }
}
