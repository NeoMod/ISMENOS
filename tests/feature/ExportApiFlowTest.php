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

        $result = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/export.json?start=2026-04-26&end=2026-04-26');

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

        $result = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/export.csv?start=2026-04-26&end=2026-04-26');

        $result->assertStatus(200);
        $result->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $result->assertHeader('Content-Disposition', 'attachment; filename="ismenos-export.csv"');

        $csv = (string) $result->getBody();
        $this->assertStringContainsString('id,event_time_utc,volume_ml,effective_volume_ml,drink_type,hydration_factor,source,container,quick_action,nfc_tag_id,undo_of_event_id,undone_at,note', $csv);
        $this->assertStringContainsString((string) $eventId, $csv);
        $this->assertStringContainsString('Morning export test', $csv);
        $this->assertStringContainsString('Water', $csv);
        $this->assertStringContainsString('manual', $csv);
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
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode($payload), 'application/json')
            ->call('POST', 'api/intake');

        $create->assertStatus(201);
        $json = json_decode((string) $create->getJSON(), true);
        $this->assertIsArray($json);

        return (int) ($json['data']['event']['id'] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function authSession(): array
    {
        return [
            'ismenos_auth_user_id' => 1,
            'ismenos_auth_is_admin' => true,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function csrfHeaders(): array
    {
        return [
            csrf_header() => csrf_hash(),
        ];
    }
}
