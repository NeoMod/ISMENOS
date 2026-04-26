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

        $result = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/push/config');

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
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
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

        $index = $this
            ->withSession($this->authSession())
            ->call('GET', 'api/push-subscriptions');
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

        $delete = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('DELETE', 'api/push-subscriptions/' . (int) $row['id']);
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

    public function testDeleteAllPushSubscriptionsRouteDeletesOnlyCurrentUserSubscriptions(): void
    {
        $this->db->table('users')->insert([
            'id' => 2,
            'display_name' => 'Second User',
            'timezone' => 'UTC',
            'daily_target_ml' => 2000,
            'preferred_unit' => 'ml',
            'theme' => 'system',
        ]);

        $this->db->table('push_subscriptions')->insertBatch([
            [
                'user_id' => 1,
                'endpoint' => 'https://push.example.test/sub/a',
                'p256dh' => 'pkey-a',
                'auth' => 'auth-a',
            ],
            [
                'user_id' => 1,
                'endpoint' => 'https://push.example.test/sub/b',
                'p256dh' => 'pkey-b',
                'auth' => 'auth-b',
            ],
            [
                'user_id' => 2,
                'endpoint' => 'https://push.example.test/sub/c',
                'p256dh' => 'pkey-c',
                'auth' => 'auth-c',
            ],
        ]);

        $delete = $this
            ->withSession($this->authSession())
            ->withHeaders($this->csrfHeaders())
            ->call('DELETE', 'api/push-subscriptions');

        $delete->assertStatus(200);
        $deleteJson = json_decode((string) $delete->getJSON(), true);
        $this->assertIsArray($deleteJson);
        $this->assertTrue($deleteJson['ok'] ?? false);
        $this->assertTrue($deleteJson['data']['deleted'] ?? false);
        $this->assertSame(2, $deleteJson['data']['count'] ?? null);

        $this->dontSeeInDatabase('push_subscriptions', [
            'user_id' => 1,
            'deleted_at' => null,
        ]);
        $this->seeInDatabase('push_subscriptions', [
            'user_id' => 2,
            'endpoint' => 'https://push.example.test/sub/c',
            'deleted_at' => null,
        ]);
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
