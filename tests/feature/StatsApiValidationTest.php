<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class StatsApiValidationTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testHistoryRejectsRangeLongerThanCap(): void
    {
        $this->assertErrorStatus('api/history?start=1900-01-01&end=2026-01-01', 422, 'validation_error');
    }

    public function testHistoryRejectsInvalidDate(): void
    {
        $this->assertErrorStatus('api/history?start=garbage', 422, 'validation_error');
        $this->assertErrorStatus('api/history?start=2026-02-30&end=2026-03-01', 422, 'validation_error');
    }

    public function testHistoryRejectsStartAfterEnd(): void
    {
        $this->assertErrorStatus('api/history?start=2026-03-02&end=2026-03-01', 422, 'validation_error');
    }

    public function testHistoryAcceptsFullYear(): void
    {
        $response = $this->withSession($this->authSession())->call('GET', 'api/history?start=2025-01-01&end=2025-12-31');

        $response->assertStatus(200);
        $json = json_decode((string) $response->getJSON(), true);
        $this->assertCount(365, $json['data']['days']);
    }

    public function testMonthlyRejectsInvalidMonth(): void
    {
        $this->assertErrorStatus('api/stats/monthly?month=2026-13', 422, 'validation_error');
    }

    public function testIntakeWithInvalidTimestampIsValidationError(): void
    {
        $response = $this
            ->withSession($this->authSession())
            ->withHeaders([csrf_header() => csrf_hash()])
            ->withBody(json_encode(['timestamp' => 'not-a-date', 'volume_ml' => 250]), 'application/json')
            ->call('POST', 'api/intake');

        $response->assertStatus(422);
        $this->dontSeeInDatabase('intake_events', ['volume_ml' => 250]);
    }

    public function testMissingEventIsNotFound(): void
    {
        $response = $this
            ->withSession($this->authSession())
            ->withHeaders([csrf_header() => csrf_hash()])
            ->call('POST', 'api/intake/999999/undo');

        $response->assertStatus(404);
    }

    private function assertErrorStatus(string $uri, int $status, string $code): void
    {
        $response = $this->withSession($this->authSession())->call('GET', $uri);

        $response->assertStatus($status);
        $json = json_decode((string) $response->getJSON(), true);
        $this->assertSame($code, $json['error']['code'] ?? null, $uri);
    }

    private function authSession(): array
    {
        return [
            'ismenos_auth_user_id' => 1,
            'ismenos_auth_is_admin' => true,
        ];
    }
}
