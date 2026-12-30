<?php

use App\Models\PushSubscriptionModel;
use App\Services\PushNotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Push;

/**
 * @internal
 */
final class PushNotificationServiceTest extends CIUnitTestCase
{
    public function testSaveSubscriptionRejectsInvalidPayload(): void
    {
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel(), $this->pushConfig());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('endpoint must be valid URL');

        $service->saveSubscription(1, [
            'endpoint' => '',
            'keys' => [
                'p256dh' => 'abc',
                'auth' => 'def',
            ],
        ]);
    }

    public function testSaveSubscriptionUpsertsExistingEndpoint(): void
    {
        $model = new InMemoryPushSubscriptionModel();
        $service = new PushNotificationService($model, $this->pushConfig());

        $first = $service->saveSubscription(1, $this->subscriptionPayload('https://push.example.test/sub/1'), 'UA/1');
        $second = $service->saveSubscription(1, $this->subscriptionPayload('https://push.example.test/sub/1', 'new-key'), 'UA/2');

        $this->assertSame($first['id'], $second['id']);
        $this->assertCount(1, $service->listForUser(1));
        $this->assertSame('UA/2', $model->find($first['id'])['user_agent']);
        $this->assertSame('new-key', $model->find($first['id'])['p256dh']);
    }

    public function testSaveSubscriptionAcceptsFlatFormEncodedKeyFields(): void
    {
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel(), $this->pushConfig());

        $item = $service->saveSubscription(1, [
            'endpoint' => 'https://push.example.test/sub/form',
            'keys[p256dh]' => 'form-pkey',
            'keys[auth]' => 'form-auth',
        ], 'UA/form');

        $this->assertSame('https://push.example.test/sub/form', $item['endpoint']);
    }

    public function testDeleteSubscriptionRespectsUserScope(): void
    {
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel([
            [
                'id' => 1,
                'user_id' => 2,
                'endpoint' => 'https://push.example.test/sub/1',
                'p256dh' => 'pkey',
                'auth' => 'akey',
                'user_agent' => 'UA',
            ],
        ]), $this->pushConfig());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Push subscription not found.');

        $service->deleteSubscription(1, 1);
    }

    public function testConfigForClientReturnsAbsoluteUrls(): void
    {
        putenv('APP_BASE_URL=https://water.example.test');
        $config = $this->pushConfig();
        $config->defaultIconPath = '/icon.svg';
        $config->defaultBadgePath = '/badge.svg';
        $config->defaultClickPath = '/app/';
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel(), $config);

        $client = $service->configForClient();

        $this->assertTrue($client['enabled']);
        $this->assertSame('public-key', $client['public_key']);
        $this->assertSame('https://water.example.test/icon.svg', $client['default_icon_url']);
        $this->assertSame('https://water.example.test/badge.svg', $client['default_badge_url']);
        $this->assertSame('https://water.example.test/app/', $client['default_click_url']);
        putenv('APP_BASE_URL');
    }

    public function testSendToUserDropsExpiredSubscriptions(): void
    {
        $model = new InMemoryPushSubscriptionModel([
            [
                'id' => 1,
                'user_id' => 1,
                'endpoint' => 'https://push.example.test/sub/1',
                'p256dh' => 'pkey-1',
                'auth' => 'akey-1',
                'user_agent' => 'UA/1',
            ],
            [
                'id' => 2,
                'user_id' => 1,
                'endpoint' => 'https://push.example.test/sub/2',
                'p256dh' => 'pkey-2',
                'auth' => 'akey-2',
                'user_agent' => 'UA/2',
            ],
        ]);
        $service = new TestPushNotificationService(
            $model,
            $this->pushConfig(),
            [
                ['success' => true, 'endpoint' => 'https://push.example.test/sub/1', 'expired' => false],
                ['success' => false, 'endpoint' => 'https://push.example.test/sub/2', 'expired' => true],
            ],
        );

        $sent = $service->sendToUser(1, 'Title', 'Body', ['click_path' => '/app/']);

        $this->assertSame(1, $sent);
        $this->assertCount(1, $model->findAll());
        $this->assertSame('https://push.example.test/sub/1', $model->findAll()[0]['endpoint']);
        $this->assertSame('Title', $service->lastPayload['title']);
        $this->assertSame('Body', $service->lastPayload['body']);
        $this->assertSame('https://water.example.test/app/', $service->lastPayload['url']);
    }

    public function testTestDeliveryForUserReportsMissingConfig(): void
    {
        $config = new Push();
        $config->enabled = false;
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel(), $config);

        $result = $service->testDeliveryForUser(1);

        $this->assertSame('config_missing', $result['status']);
        $this->assertSame(0, $result['sent']);
    }

    public function testTestDeliveryForUserReportsNoSubscriptions(): void
    {
        $service = new PushNotificationService(new InMemoryPushSubscriptionModel(), $this->pushConfig());

        $result = $service->testDeliveryForUser(1);

        $this->assertSame('no_subscriptions', $result['status']);
        $this->assertSame(0, $result['sent']);
    }

    public function testTestDeliveryForUserReportsSuccess(): void
    {
        $service = new TestPushNotificationService(
            new InMemoryPushSubscriptionModel([
                [
                    'id' => 1,
                    'user_id' => 1,
                    'endpoint' => 'https://push.example.test/sub/1',
                    'p256dh' => 'pkey-1',
                    'auth' => 'akey-1',
                    'user_agent' => 'UA/1',
                ],
            ]),
            $this->pushConfig(),
            [
                ['success' => true, 'endpoint' => 'https://push.example.test/sub/1', 'expired' => false],
            ],
        );

        $result = $service->testDeliveryForUser(1);

        $this->assertSame('success', $result['status']);
        $this->assertSame(1, $result['sent']);
        $this->assertSame('ISMENOS test push', $service->lastPayload['title']);
        $this->assertSame('Test push notification from ISMENOS.', $service->lastPayload['body']);
        $this->assertStringEndsWith('/app/', $service->lastPayload['url']);
    }

    public function testTestDeliveryForUserReportsSendFailure(): void
    {
        $service = new TestPushNotificationService(
            new InMemoryPushSubscriptionModel([
                [
                    'id' => 1,
                    'user_id' => 1,
                    'endpoint' => 'https://push.example.test/sub/1',
                    'p256dh' => 'pkey-1',
                    'auth' => 'akey-1',
                    'user_agent' => 'UA/1',
                ],
            ]),
            $this->pushConfig(),
            [
                ['success' => false, 'endpoint' => 'https://push.example.test/sub/1', 'expired' => false],
            ],
        );

        $result = $service->testDeliveryForUser(1);

        $this->assertSame('send_failed', $result['status']);
        $this->assertSame(0, $result['sent']);
    }

    /**
     * @return array<string, mixed>
     */
    public function testARealPushClientReportsFailuresInsteadOfThrowing(): void
    {
        try {
            openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        } catch (\ErrorException $exception) {
            $this->markTestSkipped('This PHP cannot create keys: ' . $exception->getMessage());
        }

        $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
        $browser = \Minishlink\WebPush\VAPID::createVapidKeys();
        // Nothing listens on this port, so the send itself must fail, but only after encryption and signing worked.
        $subscriptions = new InMemoryPushSubscriptionModel([['id' => 1, 'user_id' => 7, 'endpoint' => 'https://127.0.0.1:9/secret', 'p256dh' => $browser['publicKey'], 'auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '='), 'content_encoding' => 'aes128gcm']]);
        $config = $this->pushConfig();
        $config->enabled = true;
        $config->vapidSubject = 'mailto:admin@example.test';
        $config->vapidPublicKey = $keys['publicKey'];
        $config->vapidPrivateKey = $keys['privateKey'];

        $this->assertSame(0, (new PushNotificationService($subscriptions, $config))->sendToUser(7, 'Title', 'Body'));
        $this->assertLogContains('warning', 'Browser push to 127.0.0.1 failed');

        $config->vapidPrivateKey = 'wrong';
        $this->assertSame(0, (new PushNotificationService($subscriptions, $config))->sendToUser(7, 'Title', 'Body'));
        $this->assertLogContains('error', 'Browser push cannot start');
    }

    private function subscriptionPayload(string $endpoint, string $p256dh = 'pkey'): array
    {
        return [
            'endpoint' => $endpoint,
            'keys' => [
                'p256dh' => $p256dh,
                'auth' => 'akey',
            ],
        ];
    }

    private function pushConfig(): Push
    {
        putenv('APP_BASE_URL=https://water.example.test');

        $config = new Push();
        $config->enabled = true;
        $config->vapidSubject = 'https://water.example.test';
        $config->vapidPublicKey = 'public-key';
        $config->vapidPrivateKey = 'private-key';

        return $config;
    }
}

final class TestPushNotificationService extends PushNotificationService
{
    /** @var array<string, mixed>|null */
    public ?array $lastPayload = null;

    /**
     * @param array<int, array<string, mixed>> $reports
     */
    public function __construct(
        PushSubscriptionModel $subscriptions,
        Push $config,
        private readonly array $reports,
    ) {
        parent::__construct($subscriptions, $config);
    }

    protected function dispatchNotifications(array $subscriptions, string $payload, array $options = []): array
    {
        $decoded = json_decode($payload, true);
        $this->lastPayload = is_array($decoded) ? $decoded : null;

        return $this->reports;
    }
}

final class InMemoryPushSubscriptionModel extends PushSubscriptionModel
{
    /** @var array<int, array<string, mixed>> */
    private array $items;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    private bool $includeDeleted = false;

    /**
     * @param array<int, array<string, mixed>> $items
     */
    public function __construct(array $items = [])
    {
        $this->items = array_values($items);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function withDeleted(bool $val = true)
    {
        $this->includeDeleted = $val;

        return $this;
    }

    public function findAll(?int $limit = null, int $offset = 0)
    {
        $items = array_values($this->filtered());
        $this->resetState();

        return $items;
    }

    public function first()
    {
        $items = $this->filtered();
        $this->resetState();

        return $items[0] ?? null;
    }

    public function find($id = null)
    {
        $items = $this->filtered();
        $this->resetState();

        foreach ($items as $item) {
            if ((int) $item['id'] === (int) $id) {
                return $item;
            }
        }

        return null;
    }

    public function insert($row = null, bool $returnID = true)
    {
        $id = count($this->items) + 1;
        $this->items[] = (array) $row + [
            'id' => $id,
            'created_at' => '2026-04-26 12:00:00',
            'updated_at' => '2026-04-26 12:00:00',
            'deleted_at' => null,
        ];

        return $returnID ? $id : true;
    }

    public function update($id = null, $row = null): bool
    {
        foreach ($this->items as &$item) {
            if ((int) $item['id'] !== (int) $id) {
                continue;
            }

            foreach ((array) $row as $field => $value) {
                $item[$field] = $value;
            }
            $item['updated_at'] = '2026-04-26 12:05:00';
        }
        unset($item);

        return true;
    }

    public function delete($id = null, bool $purge = false)
    {
        foreach ($this->items as $index => $item) {
            if ((int) $item['id'] !== (int) $id) {
                continue;
            }

            if ($purge) {
                unset($this->items[$index]);
            } else {
                $this->items[$index]['deleted_at'] = '2026-04-26 12:10:00';
            }
        }

        $this->items = array_values($this->items);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        return array_values(array_filter($this->items, function (array $item): bool {
            if (! $this->includeDeleted && ! empty($item['deleted_at'])) {
                return false;
            }

            foreach ($this->filters as [$key, $value]) {
                if (($item[$key] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }

    private function resetState(): void
    {
        $this->filters = [];
        $this->includeDeleted = false;
    }
}
