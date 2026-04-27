<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class IntakeApiFlowTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testCreateUndoFlowKeepsEventLogAndTotalsCorrect(): void
    {
        $historyDate = gmdate('Y-m-d');

        $payload = [
            'timestamp' => $historyDate . 'T08:30:00',
            'volume_ml' => 250,
            'drink_type_id' => 1,
            'note' => 'Morning glass',
        ];

        $create = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode($payload), 'application/json')
            ->call('POST', 'api/intake');

        $create->assertStatus(201);
        $createJson = json_decode((string) $create->getJSON(), true);
        $this->assertIsArray($createJson);
        $this->assertTrue($createJson['ok'] ?? false);

        $event = $createJson['data']['event'] ?? null;
        $this->assertIsArray($event);
        $eventId = (int) ($event['id'] ?? 0);
        $this->assertGreaterThan(0, $eventId);

        $this->seeInDatabase('intake_events', [
            'id' => $eventId,
            'user_id' => 1,
            'volume_ml' => 250,
            'effective_volume_ml' => 250,
            'drink_type_id' => 1,
            'undo_of_event_id' => null,
            'source' => 'manual',
        ]);

        $undo = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('POST', 'api/intake/' . $eventId . '/undo');

        $undo->assertStatus(200);
        $undoJson = json_decode((string) $undo->getJSON(), true);
        $this->assertIsArray($undoJson);
        $this->assertTrue($undoJson['ok'] ?? false);

        $undoEvent = $undoJson['data']['event'] ?? null;
        $this->assertIsArray($undoEvent);
        $undoId = (int) ($undoEvent['id'] ?? 0);
        $this->assertGreaterThan(0, $undoId);
        $this->assertNotSame($eventId, $undoId);

        $this->seeInDatabase('intake_events', [
            'id' => $undoId,
            'user_id' => 1,
            'volume_ml' => -250,
            'effective_volume_ml' => -250,
            'drink_type_id' => 1,
            'undo_of_event_id' => $eventId,
            'source' => 'undo',
        ]);

        $original = $this->db->table('intake_events')->where('id', $eventId)->get()->getRowArray();
        $this->assertIsArray($original);
        $this->assertNotEmpty($original['undone_at'] ?? null);

        $history = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/history?start=' . $historyDate . '&end=' . $historyDate);

        $history->assertStatus(200);
        $historyJson = json_decode((string) $history->getJSON(), true);
        $this->assertIsArray($historyJson);
        $this->assertTrue($historyJson['ok'] ?? false);
        $data = $historyJson['data'] ?? [];

        $this->assertSame(0, $data['totals']['volume_ml'] ?? null);
        $this->assertSame(0, $data['totals']['effective_volume_ml'] ?? null);
        $this->assertSame(2, count($data['events'] ?? []));
        $this->assertSame(0, $data['days'][0]['event_count'] ?? null);
        $this->assertSame(0, $data['days'][0]['volume_ml'] ?? null);
        $this->assertSame(0, $data['days'][0]['effective_volume_ml'] ?? null);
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
