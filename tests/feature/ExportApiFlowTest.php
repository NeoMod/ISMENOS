<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class ExportApiFlowTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testExportJsonRouteReturnsCurrentUserEventLog(): void
    {
        $eventId = $this->createIntakeEvent();

        $result = $this->call('GET', 'api/export.json?start=2026-04-26&end=2026-04-26');

        $result->assertStatus(200);
        $result->assertHeader('Content-Type', 'application/json; charset=UTF-8');
        $result->assertHeader('Content-Disposition', 'attachment; filename="ismenos-export.json"');

        $json = json_decode((string) $result->getJSON(), true);
        $this->assertIsArray($json);
        $this->assertSame(250, $json['totals']['volume_ml'] ?? null);
        $this->assertSame(250, $json['totals']['effective_volume_ml'] ?? null);
        $this->assertSame($eventId, $json['events'][0]['id'] ?? null);
        $this->assertSame('Morning export test', $json['events'][0]['note'] ?? null);
    }

    public function testExportCsvRouteReturnsCurrentUserEventLog(): void
    {
        $eventId = $this->createIntakeEvent();

        $result = $this->call('GET', 'api/export.csv?start=2026-04-26&end=2026-04-26');

        $result->assertStatus(200);
        $result->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $result->assertHeader('Content-Disposition', 'attachment; filename="ismenos-export.csv"');

        $csv = (string) $result->getBody();
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $this->assertCount(2, $lines);

        $header = str_getcsv($lines[0]);
        $row = str_getcsv($lines[1]);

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
        $this->assertSame((string) $eventId, $row[0]);
        $this->assertSame('250', $row[2]);
        $this->assertSame('250', $row[3]);
        $this->assertSame('Water', $row[4]);
        $this->assertSame('manual', $row[6]);
        $this->assertSame('Morning export test', $row[12]);
    }

    private function createIntakeEvent(): int
    {
        $payload = [
            'timestamp' => '2026-04-26T08:30:00',
            'volume_ml' => 250,
            'drink_type_id' => 1,
            'note' => 'Morning export test',
        ];

        $create = $this
            ->withBody(json_encode($payload), 'application/json')
            ->call('POST', 'api/intake');

        $create->assertStatus(201);
        $json = json_decode((string) $create->getJSON(), true);
        $this->assertIsArray($json);

        return (int) ($json['data']['event']['id'] ?? 0);
    }
}
