<?php

use App\Services\ExportService;
use App\Services\StatsService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ExportServiceTest extends CIUnitTestCase
{
    public function testJsonReturnsHistoryPayloadAndPassesUserScope(): void
    {
        $stats = new FakeStatsServiceForExport();
        $service = new ExportService($stats);

        $payload = $service->json(7, '2026-04-01', '2026-04-30');

        $this->assertSame(7, $stats->lastUserId);
        $this->assertSame('2026-04-01', $stats->lastStartDate);
        $this->assertSame('2026-04-30', $stats->lastEndDate);
        $this->assertSame(2, $payload['totals']['event_count']);
        $this->assertCount(2, $payload['events']);
    }

    public function testCsvContainsRequiredHeaderAndEventFields(): void
    {
        $service = new ExportService(new FakeStatsServiceForExport());

        $csv = $service->csv(7, '2026-04-01', '2026-04-30');
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $header = str_getcsv($lines[0]);
        $firstRow = str_getcsv($lines[1]);

        $this->assertSame([
            'id',
            'event_time_utc',
            'volume_ml',
            'effective_volume_ml',
            'drink_type',
            'hydration_factor',
            'source',
            'container',
            'quick_action',
            'nfc_tag_id',
            'undo_of_event_id',
            'undone_at',
            'note',
        ], $header);
        $this->assertSame('10', $firstRow[0]);
        $this->assertSame('2026-04-26 08:00:00', $firstRow[1]);
        $this->assertSame('Water', $firstRow[4]);
        $this->assertSame('nfc', $firstRow[6]);
        $this->assertSame('Desk tag', $firstRow[12]);
    }
}

final class FakeStatsServiceForExport extends StatsService
{
    public ?int $lastUserId = null;
    public ?string $lastStartDate = null;
    public ?string $lastEndDate = null;

    public function __construct()
    {
    }

    public function history(int $userId, ?string $startDate, ?string $endDate): array
    {
        $this->lastUserId = $userId;
        $this->lastStartDate = $startDate;
        $this->lastEndDate = $endDate;

        return [
            'profile' => ['id' => $userId],
            'range' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'timezone' => 'UTC',
            ],
            'totals' => [
                'event_count' => 2,
                'volume_ml' => 250,
                'effective_volume_ml' => 250,
            ],
            'days' => [],
            'events' => [
                [
                    'id' => 10,
                    'event_time' => '2026-04-26 08:00:00',
                    'volume_ml' => 250,
                    'effective_volume_ml' => 250,
                    'drink_type_name' => 'Water',
                    'hydration_factor' => 1,
                    'source' => 'nfc',
                    'container_name' => 'Bottle',
                    'quick_action_label' => 'Glass',
                    'nfc_tag_id' => 22,
                    'undo_of_event_id' => null,
                    'undone_at' => null,
                    'note' => 'Desk tag',
                ],
                [
                    'id' => 11,
                    'event_time' => '2026-04-26 09:00:00',
                    'volume_ml' => -250,
                    'effective_volume_ml' => -250,
                    'drink_type_name' => 'Water',
                    'hydration_factor' => 1,
                    'source' => 'undo',
                    'container_name' => 'Bottle',
                    'quick_action_label' => 'Glass',
                    'nfc_tag_id' => 22,
                    'undo_of_event_id' => 10,
                    'undone_at' => null,
                    'note' => 'Undo of event #10',
                ],
            ],
        ];
    }
}
