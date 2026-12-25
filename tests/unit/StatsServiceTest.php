<?php

use App\Models\DailyGoalModel;
use App\Models\UserModel;
use App\Services\IntakeService;
use App\Services\StatsService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class StatsServiceTest extends CIUnitTestCase
{
    public function testRangeSummaryAggregatesDailyTotalsFromEvents(): void
    {
        $service = new StatsService(
            new FakeIntakeServiceForStats([
                [
                    'id' => 1,
                    'user_id' => 1,
                    'event_time' => '2026-04-26 06:00:00',
                    'volume_ml' => 300,
                    'effective_volume_ml' => 270,
                    'undone_at' => null,
                ],
                [
                    'id' => 2,
                    'user_id' => 1,
                    'event_time' => '2026-04-26 18:00:00',
                    'volume_ml' => 200,
                    'effective_volume_ml' => 200,
                    'undone_at' => null,
                ],
            ]),
            new NullDailyGoalModel(),
            new InMemoryStatsUserModel(),
        );

        $summary = $service->rangeSummary(1, '2026-04-26', '2026-04-26');

        $this->assertSame(500, $summary['totals']['volume_ml']);
        $this->assertSame(470, $summary['totals']['effective_volume_ml']);
        $this->assertSame(2, $summary['days'][0]['event_count']);
        $this->assertSame(23.5, $summary['totals']['percent']);
    }

    public function testRangeSummaryLoadsDailyGoalsInOneQuery(): void
    {
        $goals = new NullDailyGoalModel([['goal_date' => '2026-04-27', 'target_ml' => 3000]]);
        $service = new StatsService(new FakeIntakeServiceForStats([]), $goals, new InMemoryStatsUserModel());

        $summary = $service->rangeSummary(1, '2026-04-26', '2026-04-28');

        $this->assertSame([2000, 3000, 2000], array_column($summary['days'], 'target_ml'));
        $this->assertSame(1, $goals->findAllCalls);
    }

    public function testRangeSummaryDerivesTotalsFromImmutableEventLogAfterUndo(): void
    {
        $service = new StatsService(
            new FakeIntakeServiceForStats([
                [
                    'id' => 10,
                    'user_id' => 1,
                    'event_time' => '2026-04-26 08:00:00',
                    'volume_ml' => 250,
                    'effective_volume_ml' => 250,
                    'undone_at' => '2026-04-26 08:05:00',
                ],
                [
                    'id' => 11,
                    'user_id' => 1,
                    'event_time' => '2026-04-26 08:05:00',
                    'volume_ml' => -250,
                    'effective_volume_ml' => -250,
                    'undo_of_event_id' => 10,
                    'undone_at' => null,
                ],
            ]),
            new NullDailyGoalModel(),
            new InMemoryStatsUserModel(),
        );

        $summary = $service->rangeSummary(1, '2026-04-26', '2026-04-26');

        $this->assertSame(0, $summary['totals']['volume_ml']);
        $this->assertSame(0, $summary['totals']['effective_volume_ml']);
        $this->assertSame(0, $summary['days'][0]['event_count']);
        $this->assertCount(2, $summary['events']);
    }

    public function testUndoOnLaterDayCorrectsOriginalDayOnly(): void
    {
        $event = static fn (int $id, string $time, int $volume, ?int $undoOf = null, ?string $undoneAt = null): array => [
            'id' => $id,
            'user_id' => 1,
            'event_time' => $time,
            'volume_ml' => $volume,
            'effective_volume_ml' => $volume,
            'undo_of_event_id' => $undoOf,
            'undone_at' => $undoneAt,
        ];
        $service = new StatsService(
            new FakeIntakeServiceForStats([
                $event(1, '2026-04-25 23:50:00', 500, null, '2026-04-26 00:05:00'),
                $event(2, '2026-04-26 00:05:00', -500, 1),
                $event(3, '2026-04-26 08:00:00', 700),
            ]),
            new NullDailyGoalModel(),
            new InMemoryStatsUserModel(),
        );

        $summary = $service->rangeSummary(1, '2026-04-25', '2026-04-26');

        $this->assertSame([0, 700], array_column($summary['days'], 'volume_ml'));
        $this->assertSame([0, 700], array_column($summary['days'], 'effective_volume_ml'));
        $this->assertSame([0, 1], array_column($summary['days'], 'event_count'));
        $this->assertSame(700, $summary['totals']['volume_ml']);
    }
}

final class FakeIntakeServiceForStats extends IntakeService
{
    /**
     * @param array<int, array<string, mixed>> $events
     */
    public function __construct(private readonly array $events)
    {
    }

    public function eventsBetween(int $userId, string $utcStart, string $utcEnd): array
    {
        return array_values(array_filter($this->events, static function (array $event) use ($userId, $utcStart, $utcEnd): bool {
            return (int) $event['user_id'] === $userId
                && $event['event_time'] >= $utcStart
                && $event['event_time'] < $utcEnd;
        }));
    }
}

class NullDailyGoalModel extends DailyGoalModel
{
    public int $findAllCalls = 0;

    /**
     * @param list<array{goal_date: string, target_ml: int}> $goals
     */
    public function __construct(private readonly array $goals = [])
    {
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        return $this;
    }

    public function first()
    {
        return null;
    }

    public function findAll(?int $limit = null, int $offset = 0)
    {
        $this->findAllCalls++;

        return $this->goals;
    }
}

final class InMemoryStatsUserModel extends UserModel
{
    public function __construct()
    {
    }

    public function find($id = null)
    {
        if ((int) $id !== 1) {
            return null;
        }

        return [
            'id' => 1,
            'display_name' => 'Ismenos User',
            'timezone' => 'UTC',
            'daily_target_ml' => 2000,
            'preferred_unit' => 'ml',
            'theme' => 'system',
        ];
    }
}
