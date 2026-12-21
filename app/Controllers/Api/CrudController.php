<?php

namespace App\Controllers\Api;

use App\Exceptions\NotFoundException;
use CodeIgniter\Model;
use InvalidArgumentException;

abstract class CrudController extends BaseApiController
{
    protected string $modelClass;
    protected array $fields = [];
    protected string $defaultOrder = 'id';

    public function index()
    {
        return $this->handle(function () {
            $items = $this->model()
                ->where('user_id', $this->userId())
                ->orderBy($this->defaultOrder, 'ASC')
                ->findAll();

            return ['items' => $items];
        });
    }

    public function create()
    {
        return $this->handle(function () {
            $payload = $this->normalize($this->jsonInput(), true);
            $id = $this->model()->insert($payload, true);

            return ['item' => $this->model()->find($id)];
        }, 201);
    }

    public function update(int $id)
    {
        return $this->handle(function () use ($id) {
            $model = $this->model();
            $item = $model->where('user_id', $this->userId())->find($id);
            if ($item === null) {
                throw new NotFoundException('Resource not found.');
            }

            $model->update($id, $this->normalize($this->jsonInput(), false));

            return ['item' => $model->find($id)];
        });
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            $model = $this->model();
            $item = $model->where('user_id', $this->userId())->find($id);
            if ($item === null) {
                throw new NotFoundException('Resource not found.');
            }

            $model->delete($id);

            return ['deleted' => true];
        });
    }

    protected function model(): Model
    {
        return new $this->modelClass();
    }

    protected function normalize(array $payload, bool $create): array
    {
        $data = [];
        foreach ($this->fields as $field) {
            if (array_key_exists($field, $payload)) {
                $data[$field] = $payload[$field] === '' ? null : $payload[$field];
            }
        }

        if ($create) {
            $data['user_id'] = $this->userId();
        }

        if ($create && empty($data)) {
            throw new InvalidArgumentException('Payload is empty.');
        }

        return $data;
    }
}
