<?php

namespace App\Services;

use App\Models\ContainerModel;
use App\Models\DrinkTypeModel;
use App\Models\QuickActionModel;
use InvalidArgumentException;

/**
 * Stops a record from pointing at another user's drink type, container, or quick action.
 */
class OwnedReferences
{
    private const MODELS = [
        'quick_action_id' => QuickActionModel::class,
        'drink_type_id'   => DrinkTypeModel::class,
        'container_id'    => ContainerModel::class,
    ];

    /**
     * @param array<string, mixed> $data
     */
    public static function assertOwned(int $userId, array $data): void
    {
        foreach (self::MODELS as $field => $model) {
            if (empty($data[$field])) {
                continue;
            }

            // Deleted records stay valid so an item that still points at one can be edited.
            if ((new $model())->withDeleted()->where('user_id', $userId)->find((int) $data[$field]) === null) {
                throw new InvalidArgumentException($field . ' not found.');
            }
        }
    }
}
