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

        $this->assertGreaterThanOrEqual(13, count($header));
        $this->assertSame('id', $header[0] ?? null);
        $this->assertSame('event_time_utc', $header[1] ?? null);
        $this->assertSame('volume_ml', $header[2] ?? null);
        $this->assertSame('effective_volume_ml', $header[3] ?? null);
        $this->assertSame('drink_type', $header[4] ?? null);
        $this->assertSame('hydration_factor', $header[5] ?? null);
        $this->assertSame('source', $header[6] ?? null);
        $this->assertSame('container', $header[7] ?? null);
        $this->assertSame('quick_action', $header[8] ?? null);
        $this->assertSame('nfc_tag_id', $header[9] ?? null);
        $this->assertSame('undo_of_event_id', $header[10] ?? null);
        $this->assertSame('undone_at', $header[11] ?? null);
        $this->assertSame('note', $header[12] ?? null);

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
