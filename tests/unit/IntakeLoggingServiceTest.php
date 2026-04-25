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
final class IntakeLoggingServiceTest extends CIUnitTestCase
{
    public function testLogIntakeCreatesEventWithEffectiveVolumeFromHydrationFactor(): void
    {
        $service = $this->makeService(
            drinkTypes: [
                $this->drinkType(['id' => 2, 'hydration_factor' => 0.80, 'is_default' => 0]),
                $this->drinkType(['id' => 1, 'hydration_factor' => 1.00, 'is_default' => 1]),
            ],
        );

        $event = $service->logIntake(1, [
            'timestamp' => '2026-04-26 10:15:00',
            'volume_ml' => 250,
            'drink_type_id' => 2,
            'note' => 'Tea mug',
        ]);

        $this->assertSame(250, $event['volume_ml']);
        $this->assertSame(200, $event['effective_volume_ml']);
        $this->assertSame(2, $event['drink_type_id']);
        $this->assertSame('2026-04-26 10:15:00', $event['event_time']);
        $this->assertSame('Tea mug', $event['note']);
    }

    public function testLogIntakeUsesContainerCapacityWhenVolumeMissing(): void
    {
        $service = $this->makeService(
            containers: [$this->container(['id' => 5, 'capacity_ml' => 750, 'is_enabled' => 1])],
        );

        $event = $service->logIntake(1, [
            'container_id' => 5,
        ]);

        $this->assertSame(750, $event['volume_ml']);
        $this->assertSame(750, $event['effective_volume_ml']);
        $this->assertSame(5, $event['container_id']);
    }

    public function testLogIntakeRejectsInvalidVolume(): void
    {
        $service = $this->makeService();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('volume_ml must be greater than zero.');

        $service->logIntake(1, [
            'volume_ml' => 0,
        ]);
    }

    public function testLogIntakeRejectsContainerWithoutCapacity(): void
    {
        $service = $this->makeService(
            containers: [$this->container(['id' => 5, 'capacity_ml' => null, 'is_enabled' => 1])],
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Container must have capacity_ml before use.');

        $service->logIntake(1, [
            'container_id' => 5,
        ]);
    }

    /**
     * @param array<int, array<string, mixed>>|null $drinkTypes
     * @param array<int, array<string, mixed>>|null $containers
     * @param array<int, array<string, mixed>>|null $quickActions
     */
    private function makeService(
        ?array $drinkTypes = null,
        ?array $containers = null,
        ?array $quickActions = null,
    ): TestLoggingIntakeService {
        $eventModel = new LoggingInMemoryIntakeEventModel();

        return new TestLoggingIntakeService(
            $eventModel,
            new LoggingDrinkTypeModel($drinkTypes ?? [$this->drinkType()]),
            new LoggingContainerModel($containers ?? []),
            new LoggingQuickActionModel($quickActions ?? []),
            new LoggingUserModel([$this->user()]),
        );
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function user(array $override = []): array
    {
        return $override + [
            'id' => 1,
            'display_name' => 'Ismenos User',
            'timezone' => 'UTC',
            'daily_target_ml' => 2000,
            'preferred_unit' => 'ml',
            'theme' => 'system',
        ];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function drinkType(array $override = []): array
    {
        return $override + [
            'id' => 1,
            'user_id' => 1,
            'name' => 'Water',
            'hydration_factor' => 1.00,
            'color' => '#2563eb',
            'is_default' => 1,
            'sort_order' => 10,
        ];
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private function container(array $override = []): array
    {
        return $override + [
            'id' => 5,
            'user_id' => 1,
            'name' => 'Bottle',
            'capacity_ml' => 750,
            'is_enabled' => 1,
            'sort_order' => 10,
        ];
    }
}

final class TestLoggingIntakeService extends IntakeService
{
    public function __construct(
        private readonly LoggingInMemoryIntakeEventModel $eventsModel,
        LoggingDrinkTypeModel $drinkTypes,
        LoggingContainerModel $containers,
        LoggingQuickActionModel $quickActions,
        LoggingUserModel $users,
    ) {
        parent::__construct($eventsModel, $drinkTypes, $containers, $quickActions, $users);
    }

    public function eventWithRelations(int $eventId): array
    {
        $event = $this->eventsModel->find($eventId);

        if ($event === null) {
            throw new \RuntimeException('Intake event not found.');
        }

        return $event;
    }
}

final class LoggingInMemoryIntakeEventModel extends IntakeEventModel
{
    /** @var array<int, array<string, mixed>> */
    private array $events = [];

    public function __construct()
    {
    }

    public function insert($row = null, bool $returnID = true)
    {
        $row = (array) $row;
        $id = count($this->events) + 1;
        $row['id'] = $id;
        $this->events[] = $row;

        return $returnID ? $id : true;
    }

    public function find($id = null)
    {
        foreach ($this->events as $event) {
            if ((int) $event['id'] === (int) $id) {
                return $event;
            }
        }

        return null;
    }
}

final class LoggingDrinkTypeModel extends DrinkTypeModel
{
    /** @var array<int, array<string, mixed>> */
    private array $items;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /** @var list<array{0:string,1:string}> */
    private array $orderBys = [];

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function __construct(array $items)
    {
        $this->items = array_values($items);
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
        $this->reset();

        foreach ($items as $item) {
            if ((int) $item['id'] === (int) $id) {
                return $item;
            }
        }

        return null;
    }

    public function first()
    {
        $items = $this->filtered();
        $this->reset();

        return $items[0] ?? null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        $items = array_values(array_filter($this->items, function (array $item): bool {
            foreach ($this->filters as [$key, $value]) {
                if (($item[$key] ?? null) !== $value) {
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

    private function reset(): void
    {
        $this->filters = [];
        $this->orderBys = [];
    }
}

final class LoggingContainerModel extends ContainerModel
{
    /** @var array<int, array<string, mixed>> */
    private array $items;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function __construct(array $items)
    {
        $this->items = array_values($items);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function find($id = null)
    {
        foreach ($this->items as $item) {
            if ((int) $item['id'] === (int) $id && $this->matchesFilters($item)) {
                $this->filters = [];

                return $item;
            }
        }

        $this->filters = [];

        return null;
    }

    private function matchesFilters(array $item): bool
    {
        foreach ($this->filters as [$key, $value]) {
            if (($item[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }
}

final class LoggingQuickActionModel extends QuickActionModel
{
    /** @var array<int, array<string, mixed>> */
    private array $items;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function __construct(array $items)
    {
        $this->items = array_values($items);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function find($id = null)
    {
        foreach ($this->items as $item) {
            if ((int) $item['id'] === (int) $id && $this->matchesFilters($item)) {
                $this->filters = [];

                return $item;
            }
        }

        $this->filters = [];

        return null;
    }

    private function matchesFilters(array $item): bool
    {
        foreach ($this->filters as [$key, $value]) {
            if (($item[$key] ?? null) !== $value) {
                return false;
            }
        }

        return true;
    }
}

final class LoggingUserModel extends UserModel
{
    /** @var array<int, array<string, mixed>> */
    private array $users;

    /**
     * @param array<int, array<string, mixed>> $users
     */
    public function __construct(array $users)
    {
        $this->users = array_values($users);
    }

    public function find($id = null)
    {
        foreach ($this->users as $user) {
            if ((int) $user['id'] === (int) $id) {
                return $user;
            }
        }

        return null;
    }
}
