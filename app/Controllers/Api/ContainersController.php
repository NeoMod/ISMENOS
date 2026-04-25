<?php

namespace App\Controllers\Api;

use App\Models\ContainerModel;
use InvalidArgumentException;

class ContainersController extends CrudController
{
    protected string $modelClass = ContainerModel::class;
    protected array $fields = ['name', 'capacity_ml', 'is_enabled', 'sort_order'];
    protected string $defaultOrder = 'sort_order';

    public function update(int $id)
    {
        return $this->handle(function () use ($id) {
            $model = $this->model();
            $existing = $model->where('user_id', $this->userId())->find($id);
            if ($existing === null) {
                throw new InvalidArgumentException('Container not found.');
            }

            $data = $this->normalize($this->jsonInput(), false);
            $capacity = $data['capacity_ml'] ?? $existing['capacity_ml'];
            $enabled = $data['is_enabled'] ?? $existing['is_enabled'];

            if ((int) $enabled === 1 && empty($capacity)) {
                throw new InvalidArgumentException('capacity_ml is required before enabling a container.');
            }

            $model->update($id, $data);

            return ['item' => $model->find($id)];
        });
    }

    protected function normalize(array $payload, bool $create): array
    {
        $data = parent::normalize($payload, $create);

        if ($create && empty($data['name'])) {
            throw new InvalidArgumentException('name is required.');
        }

        if (array_key_exists('capacity_ml', $data)) {
            $data['capacity_ml'] = $data['capacity_ml'] === null ? null : max(1, (int) $data['capacity_ml']);
        }

        if (($data['is_enabled'] ?? null) && empty($data['capacity_ml']) && $create) {
            throw new InvalidArgumentException('capacity_ml is required before enabling a container.');
        }

        if ($create && empty($data['capacity_ml'])) {
            $data['is_enabled'] = 0;
        }

        return $data;
    }
}
