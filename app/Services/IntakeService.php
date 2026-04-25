<?php

namespace App\Services;

use App\Models\ContainerModel;
use App\Models\DrinkTypeModel;
use App\Models\IntakeEventModel;
use App\Models\QuickActionModel;
use App\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class IntakeService
{
    public function __construct(
        private readonly IntakeEventModel $events = new IntakeEventModel(),
        private readonly DrinkTypeModel $drinkTypes = new DrinkTypeModel(),
        private readonly ContainerModel $containers = new ContainerModel(),
        private readonly QuickActionModel $quickActions = new QuickActionModel(),
        private readonly UserModel $users = new UserModel(),
        private readonly ?object $database = null,
    ) {
    }

    public function logIntake(int $userId, array $payload, string $source = 'manual', ?int $nfcTagId = null): array
    {
        $profile = $this->requireUser($userId);
        $quickAction = null;

        if (! empty($payload['quick_action_id'])) {
            $quickAction = $this->quickActions
                ->where('user_id', $userId)
                ->where('is_enabled', 1)
                ->find((int) $payload['quick_action_id']);

            if ($quickAction === null) {
                throw new InvalidArgumentException('Quick action not found or disabled.');
            }

            $payload = array_filter($payload, static fn ($value) => $value !== null && $value !== '') + $quickAction;
        }

        $container = null;
        if (! empty($payload['container_id'])) {
            $container = $this->containers->where('user_id', $userId)->find((int) $payload['container_id']);

            if ($container === null) {
                throw new InvalidArgumentException('Container not found.');
            }

            if ((int) $container['is_enabled'] !== 1 || empty($container['capacity_ml'])) {
                throw new InvalidArgumentException('Container must have capacity_ml before use.');
            }
        }

        $volumeMl = (int) ($payload['volume_ml'] ?? $container['capacity_ml'] ?? 0);
        if ($volumeMl <= 0) {
            throw new InvalidArgumentException('volume_ml must be greater than zero.');
        }

        $drinkType = $this->resolveDrinkType($userId, $payload['drink_type_id'] ?? null);
        $hydrationFactor = (float) $drinkType['hydration_factor'];
        $effectiveVolumeMl = (int) round($volumeMl * $hydrationFactor);
        $eventTime = $this->normalizeEventTime($payload['timestamp'] ?? $payload['event_time'] ?? null, $profile['timezone']);

        $eventId = $this->events->insert([
            'user_id'             => $userId,
            'event_time'          => $eventTime,
            'volume_ml'           => $volumeMl,
            'effective_volume_ml' => $effectiveVolumeMl,
            'drink_type_id'       => (int) $drinkType['id'],
            'hydration_factor'    => $hydrationFactor,
            'source'              => $source,
            'container_id'        => $container['id'] ?? null,
            'quick_action_id'     => $quickAction['id'] ?? ($payload['quick_action_id'] ?? null),
            'nfc_tag_id'          => $nfcTagId,
            'note'                => $payload['note'] ?? null,
            'metadata'            => isset($payload['metadata']) ? json_encode($payload['metadata']) : null,
        ], true);

        return $this->eventWithRelations((int) $eventId);
    }

    public function updateNote(int $userId, int $eventId, array $payload): array
    {
        $event = $this->requireEvent($userId, $eventId);

        if ((int) ($event['undo_of_event_id'] ?? 0) > 0) {
            throw new InvalidArgumentException('Undo events cannot be patched.');
        }

        $this->events->update($eventId, [
            'note' => array_key_exists('note', $payload) ? $payload['note'] : $event['note'],
        ]);

        return $this->eventWithRelations($eventId);
    }

    public function undo(int $userId, int $eventId, string $source = 'undo', ?int $nfcTagId = null): array
    {
        $db = $this->database();
        $db->transBegin();
        $transactionOpen = true;

        try {
            $event = $this->requireEvent($userId, $eventId);

            if ((int) ($event['undo_of_event_id'] ?? 0) > 0) {
                throw new InvalidArgumentException('Cannot undo an undo event.');
            }

            if (! empty($event['undone_at'])) {
                $existingUndo = $this->findUndoEvent($userId, $eventId);
                $db->transCommit();
                $transactionOpen = false;

                return $this->resolveExistingUndo($existingUndo);
            }

            $now = gmdate('Y-m-d H:i:s');
            $undoId = $this->events->insert([
                'user_id'             => $userId,
                'event_time'          => $now,
                'volume_ml'           => -1 * (int) $event['volume_ml'],
                'effective_volume_ml' => -1 * (int) $event['effective_volume_ml'],
                'drink_type_id'       => $event['drink_type_id'],
                'hydration_factor'    => $event['hydration_factor'],
                'source'              => $source,
                'container_id'        => $event['container_id'],
                'quick_action_id'     => $event['quick_action_id'],
                'nfc_tag_id'          => $nfcTagId,
                'note'                => 'Undo of event #' . $eventId,
                'undo_of_event_id'    => $eventId,
                'metadata'            => json_encode(['undo_source' => $source]),
            ], true);

            if ($undoId === false) {
                $existingUndo = $this->findUndoEvent($userId, $eventId);
                if ($existingUndo !== null) {
                    throw new InvalidArgumentException('Intake event already undone.');
                }

                throw new RuntimeException('Failed to create undo event.');
            }

            if (! $this->events->update($eventId, ['undone_at' => $now])) {
                throw new RuntimeException('Failed to mark intake event as undone.');
            }

            $db->transCommit();
            $transactionOpen = false;

            return $this->eventWithRelations((int) $undoId);
        } catch (Throwable $exception) {
            if ($transactionOpen) {
                $db->transRollback();
            }

            if ($this->isUniqueUndoViolation($exception)) {
                return $this->resolveExistingUndo($this->findUndoEvent($userId, $eventId));
            }

            throw $exception;
        }
    }

    public function undoLast(int $userId, string $source = 'undo', ?int $nfcTagId = null): array
    {
        $event = $this->events
            ->where('user_id', $userId)
            ->where('undo_of_event_id', null)
            ->where('undone_at', null)
            ->where('volume_ml >', 0)
            ->orderBy('event_time', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        if ($event === null) {
            throw new RuntimeException('No intake event available to undo.');
        }

        return $this->undo($userId, (int) $event['id'], $source, $nfcTagId);
    }

    public function softDeleteAsUndo(int $userId, int $eventId): array
    {
        return $this->undo($userId, $eventId, 'delete_undo');
    }

    public function eventsBetween(int $userId, string $utcStart, string $utcEnd): array
    {
        return $this->events
            ->select('intake_events.*, drink_types.name AS drink_type_name, drink_types.color AS drink_type_color, containers.name AS container_name, quick_actions.label AS quick_action_label')
            ->join('drink_types', 'drink_types.id = intake_events.drink_type_id', 'left')
            ->join('containers', 'containers.id = intake_events.container_id', 'left')
            ->join('quick_actions', 'quick_actions.id = intake_events.quick_action_id', 'left')
            ->where('intake_events.user_id', $userId)
            ->where('intake_events.event_time >=', $utcStart)
            ->where('intake_events.event_time <', $utcEnd)
            ->orderBy('intake_events.event_time', 'DESC')
            ->findAll();
    }

    public function eventWithRelations(int $eventId): array
    {
        $event = $this->events
            ->select('intake_events.*, drink_types.name AS drink_type_name, drink_types.color AS drink_type_color, containers.name AS container_name, quick_actions.label AS quick_action_label')
            ->join('drink_types', 'drink_types.id = intake_events.drink_type_id', 'left')
            ->join('containers', 'containers.id = intake_events.container_id', 'left')
            ->join('quick_actions', 'quick_actions.id = intake_events.quick_action_id', 'left')
            ->find($eventId);

        if ($event === null) {
            throw new RuntimeException('Intake event not found.');
        }

        return $event;
    }

    private function requireUser(int $userId): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            throw new RuntimeException('User not found.');
        }

        return $user;
    }

    private function requireEvent(int $userId, int $eventId): array
    {
        $event = $this->events->where('user_id', $userId)->find($eventId);
        if ($event === null) {
            throw new RuntimeException('Intake event not found.');
        }

        return $event;
    }

    private function findUndoEvent(int $userId, int $eventId): ?array
    {
        return $this->events
            ->where('user_id', $userId)
            ->where('undo_of_event_id', $eventId)
            ->orderBy('id', 'DESC')
            ->first();
    }

    private function resolveExistingUndo(?array $existingUndo): array
    {
        if ($existingUndo === null) {
            throw new InvalidArgumentException('Intake event already undone.');
        }

        return $this->eventWithRelations((int) $existingUndo['id']);
    }

    private function resolveDrinkType(int $userId, mixed $drinkTypeId): array
    {
        if (! empty($drinkTypeId)) {
            $drinkType = $this->drinkTypes->where('user_id', $userId)->find((int) $drinkTypeId);
            if ($drinkType !== null) {
                return $drinkType;
            }
        }

        $default = $this->drinkTypes
            ->where('user_id', $userId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('sort_order', 'ASC')
            ->first();

        if ($default === null) {
            throw new RuntimeException('At least one drink type is required.');
        }

        return $default;
    }

    private function database(): object
    {
        return $this->database ?? $this->events->db;
    }

    private function isUniqueUndoViolation(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach (['duplicate', 'unique', '23000', '1062', '2067'] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeEventTime(mixed $value, string $timezone): string
    {
        if (empty($value)) {
            return gmdate('Y-m-d H:i:s');
        }

        $localTime = new DateTimeImmutable((string) $value, new DateTimeZone($timezone));

        return $localTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
