<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class NotificationCrudApiTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testNotificationTargetsCrudRoutes(): void
    {
        $create = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'name' => 'Phone',
                'service_url' => 'mailto://alerts@example.test',
                'enabled' => true,
                'type' => 'apprise',
            ]), 'application/json')
            ->call('POST', 'api/notification-targets');

        $create->assertStatus(201);
        $createJson = json_decode((string) $create->getJSON(), true);
        $this->assertTrue($createJson['ok'] ?? false);
        $targetId = (int) ($createJson['data']['item']['id'] ?? 0);
        $this->assertGreaterThan(0, $targetId);
        $this->assertSame('Phone', $createJson['data']['item']['label'] ?? null);
        $this->assertSame('Phone', $createJson['data']['item']['name'] ?? null);
        $this->assertTrue($createJson['data']['item']['enabled'] ?? false);
        $this->assertSame('apprise', $createJson['data']['item']['type'] ?? null);

        $index = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/notification-targets');

        $index->assertStatus(200);
        $indexJson = json_decode((string) $index->getJSON(), true);
        $this->assertTrue($indexJson['ok'] ?? false);
        $this->assertCount(1, $indexJson['data']['items'] ?? []);

        $update = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'label' => 'Tablet',
                'enabled' => false,
            ]), 'application/json')
            ->call('PATCH', 'api/notification-targets/' . $targetId);

        $update->assertStatus(200);
        $updateJson = json_decode((string) $update->getJSON(), true);
        $this->assertTrue($updateJson['ok'] ?? false);
        $this->assertSame('Tablet', $updateJson['data']['item']['label'] ?? null);
        $this->assertFalse($updateJson['data']['item']['enabled'] ?? true);

        $delete = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('DELETE', 'api/notification-targets/' . $targetId);

        $delete->assertStatus(200);
        $deleteJson = json_decode((string) $delete->getJSON(), true);
        $this->assertTrue($deleteJson['ok'] ?? false);
        $this->assertTrue($deleteJson['data']['deleted'] ?? false);
    }

    public function testNotificationRulesCrudSupportsAppriseAndPushRules(): void
    {
        $this->db->table('notification_targets')->insert([
            'user_id' => 1,
            'label' => 'Email',
            'service_url' => 'mailto://alerts@example.test',
            'is_enabled' => 1,
        ]);
        $targetId = (int) $this->db->insertID();

        $createApprise = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'enabled' => true,
                'send_time' => '21:15',
                'timezone' => 'Europe/Rome',
                'target_id' => $targetId,
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');

        $createApprise->assertStatus(201);
        $createAppriseJson = json_decode((string) $createApprise->getJSON(), true);
        $this->assertTrue($createAppriseJson['ok'] ?? false);
        $appriseRuleId = (int) ($createAppriseJson['data']['item']['id'] ?? 0);
        $this->assertGreaterThan(0, $appriseRuleId);
        $this->assertSame('daily_summary', $createAppriseJson['data']['item']['type'] ?? null);
        $this->assertSame('21:15:00', $createAppriseJson['data']['item']['send_time'] ?? null);
        $this->assertSame('Europe/Rome', $createAppriseJson['data']['item']['timezone'] ?? null);
        $this->assertSame($targetId, $createAppriseJson['data']['item']['target_id'] ?? null);
        $this->assertArrayHasKey('last_sent_at', $createAppriseJson['data']['item']);
        $this->assertNull($createAppriseJson['data']['item']['last_sent_at']);

        $createPush = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'enabled' => true,
                'send_time' => '07:30:15',
                'timezone' => null,
                'target_id' => null,
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');

        $createPush->assertStatus(201);
        $createPushJson = json_decode((string) $createPush->getJSON(), true);
        $this->assertTrue($createPushJson['ok'] ?? false);
        $pushRuleId = (int) ($createPushJson['data']['item']['id'] ?? 0);
        $this->assertGreaterThan(0, $pushRuleId);
        $this->assertArrayHasKey('target_id', $createPushJson['data']['item']);
        $this->assertNull($createPushJson['data']['item']['target_id']);
        $this->assertArrayHasKey('timezone', $createPushJson['data']['item']);
        $this->assertNull($createPushJson['data']['item']['timezone']);

        $index = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/notification-rules');

        $index->assertStatus(200);
        $indexJson = json_decode((string) $index->getJSON(), true);
        $this->assertTrue($indexJson['ok'] ?? false);
        $this->assertCount(2, $indexJson['data']['items'] ?? []);

        $update = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'enabled' => false,
                'send_time' => '22:45',
            ]), 'application/json')
            ->call('PATCH', 'api/notification-rules/' . $appriseRuleId);

        $update->assertStatus(200);
        $updateJson = json_decode((string) $update->getJSON(), true);
        $this->assertTrue($updateJson['ok'] ?? false);
        $this->assertFalse($updateJson['data']['item']['enabled'] ?? true);
        $this->assertSame('22:45:00', $updateJson['data']['item']['send_time'] ?? null);

        $delete = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('DELETE', 'api/notification-rules/' . $pushRuleId);

        $delete->assertStatus(200);
        $deleteJson = json_decode((string) $delete->getJSON(), true);
        $this->assertTrue($deleteJson['ok'] ?? false);
        $this->assertTrue($deleteJson['data']['deleted'] ?? false);
    }

    public function testNotificationCrudValidationFailures(): void
    {
        $this->db->table('notification_targets')->insert([
            'user_id' => 1,
            'label' => 'Disabled target',
            'service_url' => 'mailto://alerts@example.test',
            'is_enabled' => 0,
        ]);
        $disabledTargetId = (int) $this->db->insertID();

        $missingServiceUrl = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'label' => 'Broken target',
            ]), 'application/json')
            ->call('POST', 'api/notification-targets');
        $missingServiceUrl->assertStatus(422);

        $invalidType = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'reminder',
                'send_time' => '21:00',
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');
        $invalidType->assertStatus(422);

        $invalidTime = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'send_time' => '25:61',
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');
        $invalidTime->assertStatus(422);

        $invalidTimezone = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'send_time' => '21:00',
                'timezone' => 'Mars/Olympus',
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');
        $invalidTimezone->assertStatus(422);

        $disabledTarget = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'send_time' => '21:00',
                'target_id' => $disabledTargetId,
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');
        $disabledTarget->assertStatus(422);

        $clientWritableLastSentAt = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->withBody(json_encode([
                'type' => 'daily_summary',
                'send_time' => '21:00',
                'last_sent_at' => '2026-04-27 10:00:00',
            ]), 'application/json')
            ->call('POST', 'api/notification-rules');
        $clientWritableLastSentAt->assertStatus(422);
    }

    public function testNotificationCrudRoutesBlockUnauthenticatedAccess(): void
    {
        $targets = $this->call('GET', 'api/notification-targets');
        $targets->assertStatus(401);

        $rules = $this->call('GET', 'api/notification-rules');
        $rules->assertStatus(401);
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
