<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class PushSubscriptionsApiTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    protected function tearDown(): void
    {
        putenv('PUSH_NOTIFICATIONS_ENABLED');
        putenv('PUSH_VAPID_PUBLIC_KEY');
        putenv('PUSH_VAPID_PRIVATE_KEY');
        putenv('PUSH_VAPID_SUBJECT');
        parent::tearDown();
    }

    public function testPushConfigRouteReturnsPublicConfig(): void
    {
        putenv('APP_BASE_URL=https://water.example.test');
        putenv('PUSH_NOTIFICATIONS_ENABLED=true');
        putenv('PUSH_VAPID_PUBLIC_KEY=test-public-key');
        putenv('PUSH_VAPID_PRIVATE_KEY=test-private-key');
        putenv('PUSH_VAPID_SUBJECT=https://water.example.test');

        $result = $this->call('GET', 'api/push/config');

        $result->assertStatus(200);
        $result->assertJSONFragment([
            'ok' => true,
            'data' => [
                'enabled' => true,
                'public_key' => 'test-public-key',
            ],
        ]);
    }

    public function testPushSubscriptionCrudRoutes(): void
    {
        $payload = [
            'endpoint' => 'https://push.example.test/sub/1',
            'keys' => [
                'p256dh' => 'pkey',
                'auth' => 'akey',
            ],
        ];

        $create = $this
            ->withBody(json_encode($payload), 'application/json')
            ->call('POST', 'api/push-subscriptions');

        $create->assertStatus(201);
        $createJson = json_decode((string) $create->getJSON(), true);
        $this->assertIsArray($createJson);
        $this->assertTrue($createJson['ok'] ?? false);
        $this->assertSame('https://push.example.test/sub/1', $createJson['data']['item']['endpoint'] ?? null);
        $this->seeInDatabase('push_subscriptions', [
            'user_id' => 1,
            'endpoint' => 'https://push.example.test/sub/1',
        ]);

        $index = $this->call('GET', 'api/push-subscriptions');
        $index->assertStatus(200);
        $indexJson = json_decode((string) $index->getJSON(), true);
        $this->assertIsArray($indexJson);
        $this->assertTrue($indexJson['ok'] ?? false);
        $this->assertSame('https://push.example.test/sub/1', $indexJson['data']['items'][0]['endpoint'] ?? null);

        $row = $this->db->table('push_subscriptions')
            ->where('user_id', 1)
            ->where('endpoint', 'https://push.example.test/sub/1')
            ->get()
            ->getRowArray();

        $delete = $this->call('DELETE', 'api/push-subscriptions/' . (int) $row['id']);
        $delete->assertStatus(200);
        $deleteJson = json_decode((string) $delete->getJSON(), true);
        $this->assertIsArray($deleteJson);
        $this->assertTrue($deleteJson['ok'] ?? false);
        $this->assertTrue($deleteJson['data']['deleted'] ?? false);
        $this->dontSeeInDatabase('push_subscriptions', [
            'id' => (int) $row['id'],
            'deleted_at' => null,
        ]);
    }
}
