<?php

namespace App\Controllers\Api;

use App\Exceptions\NotFoundException;
use App\Models\NotificationTargetModel;
use InvalidArgumentException;

class NotificationTargetsController extends BaseApiController
{
    private NotificationTargetModel $targets;

    public function __construct()
    {
        $this->targets = new NotificationTargetModel();
    }

    public function index()
    {
        return $this->handle(function () {
            $items = $this->targets
                ->where('user_id', $this->userId())
                ->orderBy('label', 'ASC')
                ->findAll();

            return [
                'items' => array_map(fn (array $item): array => $this->present($item), $items),
            ];
        });
    }

    public function create()
    {
        return $this->handle(function () {
            $id = $this->targets->insert($this->normalize($this->jsonInput(), true), true);

            return ['item' => $this->present($this->requireTarget((int) $id))];
        }, 201);
    }

    public function update(int $id)
    {
        return $this->handle(function () use ($id) {
            $this->requireTarget($id);
            $data = $this->normalize($this->jsonInput(), false);
            if ($data === []) {
                throw new InvalidArgumentException('Payload is empty.');
            }

            $this->targets->update($id, $data);

            return ['item' => $this->present($this->requireTarget($id))];
        });
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            $this->requireTarget($id);
            $this->targets->delete($id);

            return ['deleted' => true];
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalize(array $payload, bool $create): array
    {
        if (array_key_exists('last_sent_at', $payload)) {
            throw new InvalidArgumentException('last_sent_at is read-only.');
        }

        $data = [];

        if (array_key_exists('label', $payload) || array_key_exists('name', $payload)) {
            $label = trim((string) ($payload['label'] ?? $payload['name'] ?? ''));
            if ($label === '') {
                throw new InvalidArgumentException('label is required.');
            }

            $data['label'] = $label;
        } elseif ($create) {
            throw new InvalidArgumentException('label is required.');
        }

        if (array_key_exists('service_url', $payload)) {
            $serviceUrl = trim((string) $payload['service_url']);
            if ($serviceUrl === '') {
                throw new InvalidArgumentException('service_url is required.');
            }

            if (preg_match('/^[A-Za-z][A-Za-z0-9+.-]*:\/\//', $serviceUrl) !== 1) {
                throw new InvalidArgumentException('service_url must include a scheme.');
            }

            $data['service_url'] = $serviceUrl;
        } elseif ($create) {
            throw new InvalidArgumentException('service_url is required.');
        }

        if (array_key_exists('enabled', $payload) || array_key_exists('is_enabled', $payload)) {
            $data['is_enabled'] = $this->normalizeEnabled($payload['enabled'] ?? $payload['is_enabled']);
        }

        if (array_key_exists('type', $payload)) {
            $type = trim((string) $payload['type']);
            if ($type !== '' && $type !== 'apprise') {
                throw new InvalidArgumentException('type must be apprise when provided.');
            }
        }

        if ($create) {
            $data['user_id'] = $this->userId();
            $data['is_enabled'] = $data['is_enabled'] ?? 1;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private function present(array $item): array
    {
        return [
            'id' => (int) $item['id'],
            'label' => (string) $item['label'],
            'name' => (string) $item['label'],
            'service_url' => (string) $item['service_url'],
            'enabled' => (int) ($item['is_enabled'] ?? 0) === 1,
            'type' => 'apprise',
            'created_at' => $item['created_at'] ?? null,
            'updated_at' => $item['updated_at'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireTarget(int $id): array
    {
        $item = $this->targets->where('user_id', $this->userId())->find($id);
        if ($item === null) {
            throw new NotFoundException('Notification target not found.');
        }

        return $item;
    }

    private function normalizeEnabled(mixed $value): int
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_numeric($value)) {
            return ((int) $value) === 1 ? 1 : 0;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 'yes', 'on'], true) ? 1 : 0;
    }
}
