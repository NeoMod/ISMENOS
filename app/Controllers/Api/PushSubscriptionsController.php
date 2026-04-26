<?php

namespace App\Controllers\Api;

use App\Services\PushNotificationService;

class PushSubscriptionsController extends BaseApiController
{
    public function config()
    {
        return $this->handle(fn () => (new PushNotificationService())->configForClient());
    }

    public function index()
    {
        return $this->handle(fn () => ['items' => (new PushNotificationService())->listForUser($this->userId())]);
    }

    public function create()
    {
        return $this->handle(fn () => [
            'item' => (new PushNotificationService())->saveSubscription(
                $this->userId(),
                $this->jsonInput(),
                $this->request->getUserAgent()->getAgentString(),
            ),
        ], 201);
    }

    public function delete(int $id)
    {
        return $this->handle(function () use ($id) {
            (new PushNotificationService())->deleteSubscription($this->userId(), $id);

            return ['deleted' => true];
        });
    }

    public function deleteAll()
    {
        return $this->handle(function () {
            $deleted = (new PushNotificationService())->deleteAllSubscriptions($this->userId());

            return [
                'deleted' => true,
                'count' => $deleted,
            ];
        });
    }
}
