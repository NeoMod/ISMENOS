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
        $this->assertGreaterThanOrEqual(250, $json['totals']['volume_ml'] ?? 0);
        $this->assertGreaterThanOrEqual(250, $json['totals']['effective_volume_ml'] ?? 0);

        $matchingEvent = null;
        foreach ($json['events'] ?? [] as $event) {
            if ((int) ($event['id'] ?? 0) === $eventId) {
                $matchingEvent = $event;
                break;
            }
        }

        $this->assertIsArray($matchingEvent);
        $this->assertSame('Morning export test', $matchingEvent['note'] ?? null);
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
        $this->assertGreaterThanOrEqual(2, count($lines));

        $header = str_getcsv($lines[0]);
        if (isset($header[0])) {
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        }

        $expectedHeader = [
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
        ];

        $this->assertSame($expectedHeader, array_slice($header, 0, count($expectedHeader)));

        $matchingRow = null;
        foreach (array_slice($lines, 1) as $line) {
            $row = str_getcsv($line);
            if (($row[0] ?? null) === (string) $eventId) {
                $matchingRow = $row;
                break;
            }
        }

        $this->assertIsArray($matchingRow);
        $this->assertSame('250', $matchingRow[2]);
        $this->assertSame('250', $matchingRow[3]);
        $this->assertSame('Water', $matchingRow[4]);
        $this->assertSame('manual', $matchingRow[6]);
        $this->assertSame('Morning export test', $matchingRow[12]);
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
