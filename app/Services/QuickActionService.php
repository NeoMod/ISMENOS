<?php

namespace App\Services;

use App\Models\QuickActionModel;
use InvalidArgumentException;

class QuickActionService
{
    /**
     * @param mixed $ids every quick action of the user, in the wanted order
     */
    public function reorder(int $userId, mixed $ids): void
    {
        $model = new QuickActionModel();
        $owned = array_map(intval(...), array_column($model->where('user_id', $userId)->findAll(), 'id'));
        $ids = is_array($ids) ? array_values(array_filter(array_map(static fn (mixed $id) => filter_var($id, FILTER_VALIDATE_INT), $ids))) : [];

        $sorted = $ids;
        sort($sorted);
        sort($owned);
        if ($sorted === [] || $sorted !== $owned) {
            throw new InvalidArgumentException('ids must list each of your quick actions once.');
        }

        $model->db->transException(true)->transStart();
        foreach ($ids as $index => $id) {
            $model->update($id, ['sort_order' => ($index + 1) * 10]);
        }
        $model->db->transComplete();
    }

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
