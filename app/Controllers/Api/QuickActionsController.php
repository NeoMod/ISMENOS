<?php

namespace App\Controllers\Api;

use App\Models\QuickActionModel;
use App\Services\QuickActionService;
use InvalidArgumentException;

class QuickActionsController extends CrudController
{
    protected string $modelClass = QuickActionModel::class;
    protected array $fields = ['label', 'volume_ml', 'drink_type_id', 'container_id', 'icon', 'color', 'is_enabled', 'sort_order'];
    protected string $defaultOrder = 'sort_order';

    public function reorder()
    {
        return $this->handle(function () {
            (new QuickActionService())->reorder($this->userId(), $this->jsonInput()['ids'] ?? null);

            return ['reordered' => true];
        });
    }

    protected function normalize(array $payload, bool $create): array
    {
        $data = parent::normalize($payload, $create);

        if ($create && empty($data['label'])) {
            throw new InvalidArgumentException('label is required.');
        }

        return (new QuickActionService())->normalizePayload($this->userId(), $data, $create);
    }
}
