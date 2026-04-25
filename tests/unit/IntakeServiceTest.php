<?php

use App\Models\ContainerModel;
use App\Models\DrinkTypeModel;
use App\Models\IntakeEventModel;
use App\Models\QuickActionModel;
use App\Models\UserModel;
use App\Services\IntakeService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class IntakeServiceTest extends CIUnitTestCase
{
    public function testUndoCreatesExactlyOneNegativeEvent(): void
    {
        $service = $this->makeService([$this->event()]);

        $undo = $service->undo(1, 10);

        $this->assertSame(10, $undo['undo_of_event_id']);
        $this->assertSame(-250, $undo['volume_ml']);
        $this->assertSame(-250, $undo['effective_volume_ml']);
        $this->assertSame('undo', $undo['source']);
        $this->assertCount(2, $service->eventsState());
        $this->assertNotNull($service->findStoredEvent(10)['undone_at']);
    }

    public function testUpdateNoteThrowsImmutableErrorAndDoesNotMutateEvent(): void
    {
        $service = $this->makeService([$this->event(['note' => 'Original note'])]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Intake events are immutable. Undo event and create new one instead.');

        try {
            $service->updateNote(1, 10, ['note' => 'Changed note']);
        } finally {
            $this->assertSame('Original note', $service->findStoredEvent(10)['note']);
            $this->assertCount(1, $service->eventsState());
        }
    }

    public function testSecondUndoAttemptReturnsExistingUndoWithoutDuplicate(): void
    {
        $service = $this->makeService([$this->event()]);

        $firstUndo = $service->undo(1, 10);
        $secondUndo = $service->undo(1, 10);

        $this->assertSame($firstUndo['id'], $secondUndo['id']);
        $this->assertCount(1, $service->undoEventsFor(10));
        $this->assertCount(2, $service->eventsState());
    }

    public function testUniqueConstraintConflictReturnsExistingUndoWithoutDuplicate(): void
    {
        $model = new UndoInMemoryIntakeEventModel([$this->event()]);
        $model->simulateConcurrentUndoFor(10);
        $service = $this->makeServiceWithModel($model);

        $undo = $service->undo(1, 10);

        $this->assertSame(10, $undo['undo_of_event_id']);
        $this->assertCount(1, $service->undoEventsFor(10));
        $this->assertCount(2, $service->eventsState());
        $this->assertNotNull($service->findStoredEvent(10)['undone_at']);
    }

    public function testTotalAfterUndoIsZero(): void
    {
        $service = $this->makeService([$this->event()]);

        $service->undo(1, 10);

        $this->assertSame(0, $service->sumVolume());
        $this->assertSame(0, $service->sumEffectiveVolume());
    }

    public function testRollbackLeavesNoPartialStateWhenMarkUndoneFails(): void
    {
        $model = new UndoInMemoryIntakeEventModel([$this->event()]);
        $model->failUpdateFor(10);
        $service = $this->makeServiceWithModel($model);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to mark intake event as undone.');

        try {
            $service->undo(1, 10);
        } finally {
            $this->assertCount(1, $service->eventsState());
            $this->assertNull($service->findStoredEvent(10)['undone_at']);
            $this->assertCount(0, $service->undoEventsFor(10));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $events
     */
    private function makeService(array $events): TestIntakeService
    {
        return $this->makeServiceWithModel(new UndoInMemoryIntakeEventModel($events));
    }

    private function makeServiceWithModel(UndoInMemoryIntakeEventModel $model): TestIntakeService
    {
        return new TestIntakeService($model, new UndoFakeTransactionConnection($model));
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function event(array $override = []): array
    {
        return $override + [
            'id' => 10,
            'user_id' => 1,
            'event_time' => '2026-04-26 12:00:00',
            'volume_ml' => 250,
            'effective_volume_ml' => 250,
            'drink_type_id' => 1,
            'hydration_factor' => 1.0,
            'source' => 'manual',
            'container_id' => null,
            'quick_action_id' => null,
            'nfc_tag_id' => null,
            'note' => 'Desk glass',
            'undo_of_event_id' => null,
            'undone_at' => null,
            'metadata' => null,
        ];
    }
}

final class TestIntakeService extends IntakeService
{
    public function __construct(
        private readonly UndoInMemoryIntakeEventModel $eventModel,
        UndoFakeTransactionConnection $database,
    ) {
        parent::__construct(
            $eventModel,
            new UndoDrinkTypeModel(),
            new UndoContainerModel(),
            new UndoQuickActionModel(),
            new UndoUserModel(),
            $database,
        );
    }

    public function eventWithRelations(int $eventId): array
    {
        $event = $this->eventModel->find($eventId);

        if ($event === null) {
            throw new \RuntimeException('Intake event not found.');
        }

        return $event;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function eventsState(): array
    {
        return $this->eventModel->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function undoEventsFor(int $eventId): array
    {
        return array_values(array_filter(
            $this->eventModel->all(),
            static fn (array $event): bool => (int) ($event['undo_of_event_id'] ?? 0) === $eventId,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function findStoredEvent(int $eventId): array
    {
        $event = $this->eventModel->find($eventId);

        if ($event === null) {
            throw new \RuntimeException('Intake event not found.');
        }

        return $event;
    }

    public function sumVolume(): int
    {
        return array_sum(array_map(
            static fn (array $event): int => (int) $event['volume_ml'],
            $this->eventModel->all(),
        ));
    }

    public function sumEffectiveVolume(): int
    {
        return array_sum(array_map(
            static fn (array $event): int => (int) $event['effective_volume_ml'],
            $this->eventModel->all(),
        ));
    }
}

final class UndoInMemoryIntakeEventModel extends IntakeEventModel
{
    /** @var array<int, array<string, mixed>> */
    private array $events;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /** @var list<array{0:string,1:string}> */
    private array $orderBys = [];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $externalCommittedState = null;

    private ?int $simulateConcurrentUndoForEventId = null;

    /** @var array<int, bool> */
    private array $failUpdateForIds = [];

    /**
     * @param array<int, array<string, mixed>> $events
     */
    public function __construct(array $events)
    {
        $this->events = array_values($events);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function orderBy(string $orderBy, string $direction = '')
    {
        $this->orderBys[] = [$orderBy, strtoupper($direction) ?: 'ASC'];

        return $this;
    }

    public function find($id = null)
    {
        $items = $this->filtered();
        $this->resetQueryState();

        foreach ($items as $event) {
            if ((int) $event['id'] === (int) $id) {
                return $event;
            }
        }

        return null;
    }

    public function first()
    {
        $items = $this->filtered();
        $this->resetQueryState();

        return $items[0] ?? null;
    }

    public function insert($row = null, bool $returnID = true)
    {
        $row = (array) $row;
        $undoOfEventId = isset($row['undo_of_event_id']) ? (int) $row['undo_of_event_id'] : null;

        if ($undoOfEventId !== null && $this->simulateConcurrentUndoForEventId === $undoOfEventId) {
            $this->simulateConcurrentUndoForEventId = null;
            $this->commitExternalUndo($undoOfEventId, $row);

            throw new \RuntimeException('Duplicate entry for key unique_undo_of_event_id');
        }

        if ($undoOfEventId !== null && $this->hasUndoFor($undoOfEventId)) {
            throw new \RuntimeException('Duplicate entry for key unique_undo_of_event_id');
        }

        $id = $this->nextId();
        $row['id'] = $id;
        $this->events[] = $row;

        return $returnID ? $id : true;
    }

    public function update($id = null, $row = null): bool
    {
        if (isset($this->failUpdateForIds[(int) $id])) {
            return false;
        }

        $updated = false;
        foreach ($this->events as &$event) {
            if ((int) $event['id'] === (int) $id) {
                foreach ((array) $row as $field => $value) {
                    $event[$field] = $value;
                }

                $updated = true;
                break;
            }
        }
        unset($event);

        return $updated;
    }

    public function simulateConcurrentUndoFor(int $eventId): void
    {
        $this->simulateConcurrentUndoForEventId = $eventId;
    }

    public function failUpdateFor(int $eventId): void
    {
        $this->failUpdateForIds[$eventId] = true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function snapshot(): array
    {
        return $this->events;
    }

    /**
     * @param array<int, array<string, mixed>> $snapshot
     */
    public function restoreSnapshot(array $snapshot): void
    {
        $this->events = array_values($snapshot);

        if ($this->externalCommittedState !== null) {
            foreach ($this->externalCommittedState as $event) {
                $this->mergeEvent($event);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->events;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        $items = array_values(array_filter($this->events, function (array $event): bool {
            foreach ($this->filters as [$key, $value]) {
                if (($event[$key] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        }));

        foreach (array_reverse($this->orderBys) as [$key, $direction]) {
            usort($items, static function (array $left, array $right) use ($key, $direction): int {
                $comparison = ($left[$key] ?? null) <=> ($right[$key] ?? null);

                return $direction === 'DESC' ? -1 * $comparison : $comparison;
            });
        }

        return $items;
    }

    private function resetQueryState(): void
    {
        $this->filters = [];
        $this->orderBys = [];
    }

    private function hasUndoFor(int $eventId): bool
    {
        foreach ($this->events as $event) {
            if ((int) ($event['undo_of_event_id'] ?? 0) === $eventId) {
                return true;
            }
        }

        return false;
    }

    private function commitExternalUndo(int $eventId, array $row): void
    {
        $eventTime = (string) ($row['event_time'] ?? gmdate('Y-m-d H:i:s'));

        foreach ($this->events as &$event) {
            if ((int) $event['id'] === $eventId) {
                $event['undone_at'] = $eventTime;
            }
        }
        unset($event);

        $row['id'] = $this->nextId();
        $this->events[] = $row;
        $this->externalCommittedState = $this->events;
    }

    /**
     * @param array<string, mixed> $event
     */
    private function mergeEvent(array $event): void
    {
        $merged = false;
        foreach ($this->events as &$stored) {
            if ((int) $stored['id'] === (int) $event['id']) {
                $stored = $event;
                $merged = true;
                break;
            }
        }
        unset($stored);

        if (! $merged) {
            $this->events[] = $event;
        }
    }

    private function nextId(): int
    {
        $ids = array_map(static fn (array $event): int => (int) $event['id'], $this->events);

        return $ids === [] ? 1 : max($ids) + 1;
    }
}

final class UndoFakeTransactionConnection
{
    /** @var array<int, array<string, mixed>> */
    private array $snapshot = [];

    public function __construct(private readonly UndoInMemoryIntakeEventModel $eventModel)
    {
    }

    public function transBegin(): bool
    {
        $this->snapshot = $this->eventModel->snapshot();

        return true;
    }

    public function transCommit(): bool
    {
        $this->snapshot = [];

        return true;
    }

    public function transRollback(): bool
    {
        $this->eventModel->restoreSnapshot($this->snapshot);
        $this->snapshot = [];

        return true;
    }
}

final class UndoDrinkTypeModel extends DrinkTypeModel
{
    public function __construct()
    {
    }
}

final class UndoContainerModel extends ContainerModel
{
    public function __construct()
    {
    }
}

final class UndoQuickActionModel extends QuickActionModel
{
    public function __construct()
    {
    }
}

final class UndoUserModel extends UserModel
{
    public function __construct()
    {
    }
}
