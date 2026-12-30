<?php

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Models\PushSubscriptionModel;
use Config\Push;
use InvalidArgumentException;

class PushNotificationService
{
    public function __construct(
        private readonly PushSubscriptionModel $subscriptions = new PushSubscriptionModel(),
        private readonly Push $config = new Push(),
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function configForClient(): array
    {
        return [
            'enabled' => $this->isConfigured(),
            'public_key' => $this->config->vapidPublicKey,
            'default_icon_url' => $this->absoluteUrl($this->config->defaultIconPath),
            'default_badge_url' => $this->absoluteUrl($this->config->defaultBadgePath),
            'default_click_url' => $this->absoluteUrl($this->config->defaultClickPath),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        return array_map(
            fn (array $subscription): array => $this->sanitizeSubscription($subscription),
            $this->subscriptions->where('user_id', $userId)->findAll(),
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function saveSubscription(int $userId, array $payload, ?string $userAgent = null): array
    {
        $normalized = $this->normalizeSubscriptionPayload($payload);
        // A browser has one endpoint whoever is signed in; keep the previous person's notifications off it.
        foreach ($this->subscriptions->where('endpoint', $normalized['endpoint'])->findAll() as $subscription) {
            if ((int) $subscription['user_id'] !== $userId) {
                $this->subscriptions->delete((int) $subscription['id']);
            }
        }
        $existing = $this->subscriptions
            ->withDeleted()
            ->where('user_id', $userId)
            ->where('endpoint', $normalized['endpoint'])
            ->first();

        if ($existing !== null) {
            if (! empty($existing['deleted_at'])) {
                $this->subscriptions->delete((int) $existing['id'], true);
            } else {
                $this->subscriptions->update((int) $existing['id'], $normalized + [
                    'user_id' => $userId,
                    'user_agent' => $userAgent,
                ]);

                return $this->sanitizeSubscription($this->subscriptions->find((int) $existing['id']) ?? []);
            }
        }

        $id = $this->subscriptions->insert($normalized + [
            'user_id' => $userId,
            'user_agent' => $userAgent,
        ], true);

        return $this->sanitizeSubscription($this->subscriptions->find((int) $id) ?? []);
    }

    public function deleteSubscription(int $userId, int $id): void
    {
        $subscription = $this->subscriptions
            ->where('user_id', $userId)
            ->find($id);

        if ($subscription === null) {
            throw new NotFoundException('Push subscription not found.');
        }

        $this->subscriptions->delete($id);
    }

    public function deleteAllSubscriptions(int $userId): int
    {
        $subscriptions = $this->subscriptions
            ->where('user_id', $userId)
            ->findAll();

        foreach ($subscriptions as $subscription) {
            $this->subscriptions->delete((int) $subscription['id']);
        }

        return count($subscriptions);
    }

    public function deliveryProblem(int $userId): ?string
    {
        if (! $this->isConfigured()) {
            return 'push_not_configured';
        }

        return $this->subscriptions->where('user_id', $userId)->findAll() === [] ? 'no_devices' : null;
    }

    public function sendToUser(int $userId, string $title, string $body, array $options = []): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        $subscriptions = $this->subscriptions->where('user_id', $userId)->findAll();
        if ($subscriptions === []) {
            return 0;
        }

        $payload = json_encode($this->notificationPayload($title, $body, $options), JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return 0;
        }

        $sent = 0;
        foreach ($this->dispatchNotifications($subscriptions, $payload, $options) as $report) {
            if (($report['success'] ?? false) === true) {
                $sent++;
                continue;
            }

            // The endpoint is a secret address, so only its host is logged.
            log_message('warning', 'Browser push to {host} failed: {reason}', [
                'host' => parse_url((string) ($report['endpoint'] ?? ''), PHP_URL_HOST) ?: 'unknown',
                'reason' => str_replace((string) ($report['endpoint'] ?? ''), '[endpoint]', (string) ($report['reason'] ?? 'no reason given')),
            ]);

            if (($report['expired'] ?? false) === true) {
                $this->deleteByEndpoint($userId, (string) ($report['endpoint'] ?? ''));
            }
        }

        return $sent;
    }

    /**
     * @return array{status:string,sent:int}
     */
    public function testDeliveryForUser(int $userId): array
    {
        if (! $this->isConfigured()) {
            return [
                'status' => 'config_missing',
                'sent' => 0,
            ];
        }

        if ($this->listForUser($userId) === []) {
            return [
                'status' => 'no_subscriptions',
                'sent' => 0,
            ];
        }

        $sent = $this->sendToUser(
            $userId,
            'ISMENOS test push',
            'Test push notification from ISMENOS.',
            [
                'tag' => 'test-push',
                'topic' => 'test-push',
            ],
        );

        if ($sent < 1) {
            return [
                'status' => 'send_failed',
                'sent' => 0,
            ];
        }

        return [
            'status' => 'success',
            'sent' => $sent,
        ];
    }

    protected function isConfigured(): bool
    {
        return $this->config->enabled
            && $this->config->vapidPublicKey !== ''
            && $this->config->vapidPrivateKey !== ''
            && $this->config->vapidSubject !== '';
    }

    /**
     * @param array<int, array<string, mixed>> $subscriptions
     * @param array<string, mixed> $options
     *
     * @return array<int, array<string, mixed>>
     */
    protected function dispatchNotifications(array $subscriptions, string $payload, array $options = []): array
    {
        // With wrong keys the push client cannot even be built; report that as undelivered instead of an unexplained 500.
        try {
            $webPush = $this->createWebPushClient($options);
        } catch (\ErrorException | InvalidArgumentException $exception) {
            log_message('error', 'Browser push cannot start: {message} Check the PUSH_VAPID_* settings.', ['message' => $exception->getMessage()]);

            return [];
        }

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(
                \Minishlink\WebPush\Subscription::create([
                    // The current standard (RFC 8291); the library still defaults to a draft that some push services reject.
                    'contentEncoding' => 'aes128gcm',
                    'endpoint' => $subscription['endpoint'],
                    'keys' => [
                        'p256dh' => $subscription['p256dh'],
                        'auth' => $subscription['auth'],
                    ],
                ]),
                $payload,
            );
        }

        $reports = [];
        foreach ($webPush->flush() as $report) {
            $reports[] = [
                'success' => $report->isSuccess(),
                'endpoint' => $report->getEndpoint(),
                'expired' => $report->isSubscriptionExpired(),
                'reason' => $report->getReason(),
            ];
        }

        return $reports;
    }

    /**
     * @param array<string, mixed> $options
     */
    protected function createWebPushClient(array $options = []): \Minishlink\WebPush\WebPush
    {
        $auth = [
            'VAPID' => [
                'subject' => $this->config->vapidSubject,
                'publicKey' => $this->config->vapidPublicKey,
                'privateKey' => $this->config->vapidPrivateKey,
            ],
        ];

        $defaultOptions = [
            'TTL' => (int) ($options['ttl'] ?? $this->config->ttl),
            'urgency' => (string) ($options['urgency'] ?? $this->config->urgency),
            'topic' => substr((string) ($options['topic'] ?? 'daily-summary'), 0, 32),
            'contentType' => 'application/json',
        ];

        // Without a logger the library raises PHP notices, which CodeIgniter turns into exceptions.
        $client = new \Minishlink\WebPush\WebPush($auth, $defaultOptions, logger: service('logger'));
        $client->setReuseVAPIDHeaders(true);

        return $client;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{endpoint:string,p256dh:string,auth:string}
     */
    private function normalizeSubscriptionPayload(array $payload): array
    {
        $endpoint = trim((string) ($payload['endpoint'] ?? ''));
        $keys = $payload['keys'] ?? [];
        if (is_string($keys)) {
            $decoded = json_decode($keys, true);
            $keys = is_array($decoded) ? $decoded : [];
        }

        $p256dh = trim((string) (
            $keys['p256dh']
            ?? $payload['p256dh']
            ?? $payload['keys[p256dh]']
            ?? ''
        ));
        $auth = trim((string) (
            $keys['auth']
            ?? $payload['auth']
            ?? $payload['keys[auth]']
            ?? ''
        ));

        if ($endpoint === '' || filter_var($endpoint, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('endpoint must be valid URL');
        }

        if ($p256dh === '') {
            throw new InvalidArgumentException('keys.p256dh is required');
        }

        if ($auth === '') {
            throw new InvalidArgumentException('keys.auth is required');
        }

        return [
            'endpoint' => $endpoint,
            'p256dh' => $p256dh,
            'auth' => $auth,
        ];
    }

    /**
     * @param array<string, mixed> $subscription
     *
     * @return array<string, mixed>
     */
    private function sanitizeSubscription(array $subscription): array
    {
        return [
            'id' => (int) ($subscription['id'] ?? 0),
            'endpoint' => $subscription['endpoint'] ?? null,
            'user_agent' => $subscription['user_agent'] ?? null,
            'created_at' => $subscription['created_at'] ?? null,
            'updated_at' => $subscription['updated_at'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function notificationPayload(string $title, string $body, array $options = []): array
    {
        return [
            'title' => $title,
            'body' => $body,
            'icon' => $this->absoluteUrl((string) ($options['icon_path'] ?? $this->config->defaultIconPath)),
            'badge' => $this->absoluteUrl((string) ($options['badge_path'] ?? $this->config->defaultBadgePath)),
            'url' => $this->absoluteUrl((string) ($options['click_path'] ?? $this->config->defaultClickPath)),
            'tag' => (string) ($options['tag'] ?? 'daily-summary'),
            'timestamp' => (int) (($options['timestamp'] ?? time()) * 1000),
        ];
    }

    private function absoluteUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path) === 1) {
            return $path;
        }

        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: config('App')->baseURL), '/');
        $normalized = '/' . ltrim($path, '/');

        return $baseUrl . $normalized;
    }

    private function deleteByEndpoint(int $userId, string $endpoint): void
    {
        if ($endpoint === '') {
            return;
        }

        $subscription = $this->subscriptions
            ->where('user_id', $userId)
            ->where('endpoint', $endpoint)
            ->first();

        if ($subscription !== null) {
            $this->subscriptions->delete((int) $subscription['id']);
        }
    }
}
