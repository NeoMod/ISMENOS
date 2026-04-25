<?php

namespace App\Services;

use App\Models\PushSubscriptionModel;

class PushNotificationService
{
    public function __construct(private readonly PushSubscriptionModel $subscriptions = new PushSubscriptionModel())
    {
    }

    public function saveSubscription(int $userId, array $payload, ?string $userAgent = null): array
    {
        $id = $this->subscriptions->insert([
            'user_id'    => $userId,
            'endpoint'   => $payload['endpoint'] ?? '',
            'p256dh'     => $payload['keys']['p256dh'] ?? '',
            'auth'       => $payload['keys']['auth'] ?? '',
            'user_agent' => $userAgent,
        ], true);

        return $this->subscriptions->find($id);
    }
}
