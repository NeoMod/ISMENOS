<?php

namespace App\Controllers\Api;

use App\Exceptions\NotFoundException;
use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;
use App\Services\NotificationService;
use DateTimeZone;
use InvalidArgumentException;

class NotificationRulesController extends BaseApiController
{
    private NotificationRuleModel $rules;
    private NotificationTargetModel $targets;

    public function __construct()
    {
        $this->rules = new NotificationRuleModel();
        $this->targets = new NotificationTargetModel();
    }

    public function index()
    {
        return $this->handle(function () {
            $items = $this->rules
                ->where('user_id', $this->userId())
                ->orderBy('send_time', 'ASC')
                ->findAll();

            return [
                'items' => array_map(fn (array $item): array => $this->present($item), $items),
            ];
        });
    }

    public function create()
    {
        return $this->handle(function () {
            $id = $this->rules->insert($this->normalize($this->jsonInput(), true), true);

            return ['item' => $this->present($this->requireRule((int) $id))];
        }, 201);
    }

    public function update(int $id)
    {
        return $this->handle(function () use ($id) {
            $existing = $this->requireRule($id);
            $data = $this->normalize($this->jsonInput(), false, $existing);
            if ($data === []) {
                throw new InvalidArgumentException('Payload is empty.');
            }

            // Try again at once after a change instead of waiting out the retry delay.
            $this->rules->update($id, $data + ['last_failed_at' => null]);

            return ['item' => $this->present($this->requireRule($id))];
        });
    }

    public function test(int $id)
    {
        return $this->handle(fn () => (new NotificationService())->sendTest($this->userId(), $this->requireRule($id)));
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            $this->requireRule($id);
            $this->rules->delete($id);

            return ['deleted' => true];
        });
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function normalize(array $payload, bool $create, ?array $existing = null): array
    {
        if (array_key_exists('last_sent_at', $payload)) {
            throw new InvalidArgumentException('last_sent_at is read-only.');
        }

        $data = [];
        $ruleType = $payload['type'] ?? $payload['rule_type'] ?? ($existing['rule_type'] ?? NotificationService::SUMMARY);
        $ruleType = trim((string) $ruleType);

        if ($ruleType === '') {
            $ruleType = NotificationService::SUMMARY;
        }

        if (! in_array($ruleType, [NotificationService::SUMMARY, NotificationService::REMINDER], true)) {
            throw new InvalidArgumentException('type must be daily_summary or behind_goal.');
        }

        $data['rule_type'] = $ruleType;

        if (array_key_exists('enabled', $payload) || array_key_exists('is_enabled', $payload)) {
            $data['is_enabled'] = $this->normalizeEnabled($payload['enabled'] ?? $payload['is_enabled']);
        }

        if (array_key_exists('send_time', $payload)) {
            $data['send_time'] = $this->normalizeTime('send_time', $payload['send_time']);
        } elseif ($create) {
            $data['send_time'] = $ruleType === NotificationService::REMINDER ? '08:00:00' : '21:00:00';
        }

        $data += $this->normalizeReminder($ruleType, $payload, $data + ($existing ?? []));

        if (array_key_exists('timezone', $payload)) {
            $data['timezone'] = $this->normalizeTimezone($payload['timezone']);
        } elseif ($create) {
            $data['timezone'] = '';
        }

        if (array_key_exists('target_id', $payload)) {
            $data['target_id'] = $this->normalizeTargetId($payload['target_id']);
        } elseif ($create) {
            $data['target_id'] = null;
        }

        if (($create || array_key_exists('target_id', $data)) && ($data['target_id'] ?? null) !== null) {
            $targetId = (int) $data['target_id'];
            $target = $this->targets
                ->where('user_id', $this->userId())
                ->where('is_enabled', 1)
                ->find($targetId);

            if ($target === null) {
                throw new InvalidArgumentException('target_id must reference an enabled notification target.');
            }
        }

        if ($create) {
            $data['user_id'] = $this->userId();
            $data['is_enabled'] = $data['is_enabled'] ?? 0;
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
            'type' => (string) $item['rule_type'],
            'enabled' => (int) ($item['is_enabled'] ?? 0) === 1,
            'send_time' => (string) $item['send_time'],
            'end_time' => $item['end_time'] ?? null,
            'interval_minutes' => isset($item['interval_minutes']) ? (int) $item['interval_minutes'] : null,
            'timezone' => ($item['timezone'] ?? '') === '' ? null : $item['timezone'],
            'target_id' => $item['target_id'] === null ? null : (int) $item['target_id'],
            'last_sent_at' => $item['last_sent_at'] ?? null,
            'last_failed_at' => $item['last_failed_at'] ?? null,
            'problem' => (new NotificationService())->deliveryProblem($this->userId(), $item),
            'created_at' => $item['created_at'] ?? null,
            'updated_at' => $item['updated_at'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requireRule(int $id): array
    {
        $item = $this->rules->where('user_id', $this->userId())->find($id);
        if ($item === null) {
            throw new NotFoundException('Notification rule not found.');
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

    private function normalizeTime(string $field, mixed $value): string
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException($field . ' must be HH:MM or HH:MM:SS.');
        }

        $normalized = trim($value);
        if (preg_match('/^(2[0-3]|[01]\d):([0-5]\d)$/', $normalized) === 1) {
            return $normalized . ':00';
        }

        if (preg_match('/^(2[0-3]|[01]\d):([0-5]\d):([0-5]\d)$/', $normalized) === 1) {
            return $normalized;
        }

        throw new InvalidArgumentException($field . ' must be HH:MM or HH:MM:SS.');
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $current values already decided, falling back to the stored rule
     *
     * @return array{end_time: string|null, interval_minutes: int|null}
     */
    private function normalizeReminder(string $ruleType, array $payload, array $current): array
    {
        if ($ruleType !== NotificationService::REMINDER) {
            return ['end_time' => null, 'interval_minutes' => null];
        }

        $endTime = $this->normalizeTime('end_time', $payload['end_time'] ?? $current['end_time'] ?? '21:00:00');
        // An end time before the start time means the window runs past midnight.
        if ($endTime === $current['send_time']) {
            throw new InvalidArgumentException('end_time must differ from send_time.');
        }

        $interval = filter_var($payload['interval_minutes'] ?? $current['interval_minutes'] ?? 120, FILTER_VALIDATE_INT);
        if ($interval === false || $interval < 30 || $interval > 720) {
            throw new InvalidArgumentException('interval_minutes must be between 30 and 720.');
        }

        return ['end_time' => $endTime, 'interval_minutes' => $interval];
    }

    private function normalizeTimezone(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $timezone = trim((string) $value);
        if ($timezone === '') {
            return '';
        }

        try {
            new DateTimeZone($timezone);
        } catch (\Throwable) {
            throw new InvalidArgumentException('timezone must be valid IANA timezone or null.');
        }

        return $timezone;
    }

    private function normalizeTargetId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value) || (int) $value < 1) {
            throw new InvalidArgumentException('target_id must be null or positive integer.');
        }

        return (int) $value;
    }
}
