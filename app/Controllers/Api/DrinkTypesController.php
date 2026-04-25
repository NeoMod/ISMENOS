<?php

namespace App\Controllers\Api;

use App\Models\DrinkTypeModel;
use InvalidArgumentException;

class DrinkTypesController extends CrudController
{
    protected string $modelClass = DrinkTypeModel::class;
    protected array $fields = ['name', 'hydration_factor', 'color', 'is_default', 'sort_order'];
    protected string $defaultOrder = 'sort_order';

    protected function normalize(array $payload, bool $create): array
    {
        $data = parent::normalize($payload, $create);

        if ($create && empty($data['name'])) {
            throw new InvalidArgumentException('name is required.');
        }

        if (isset($data['hydration_factor'])) {
            $factor = (float) $data['hydration_factor'];
            if ($factor < 0.1 || $factor > 2.0) {
                throw new InvalidArgumentException('hydration_factor must be between 0.1 and 2.0.');
            }
            $data['hydration_factor'] = $factor;
        }

        return $data;
    }
}
