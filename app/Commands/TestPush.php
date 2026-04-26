<?php

namespace App\Commands;

use App\Models\UserModel;
use App\Services\PushNotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class TestPush extends BaseCommand
{
    protected $group = 'Ismenos';
    protected $name = 'ismenos:test-push';
    protected $description = 'Send test web push notification to subscribed user.';
    protected $usage = 'ismenos:test-push [userId]';
    protected $arguments = [
        'userId' => 'Optional user ID. Default: first user in users table.',
    ];

    public function run(array $params)
    {
        $user = $this->resolveUser($params);
        if ($user === null) {
            return EXIT_ERROR;
        }

        $userId = (int) $user['id'];
        $result = $this->pushService()->testDeliveryForUser($userId);

        return match ($result['status']) {
            'success' => $this->success($userId, (int) $result['sent']),
            'config_missing' => $this->failure('Push config missing or disabled.'),
            'no_subscriptions' => $this->failure(sprintf('No active push subscriptions for user #%d.', $userId)),
            default => $this->failure(sprintf('Push send failed for user #%d.', $userId)),
        };
    }

    /**
     * @param array<int|string, string|null> $params
     *
     * @return array<string, mixed>|null
     */
    protected function resolveUser(array $params): ?array
    {
        $requested = $params[0] ?? null;
        $users = $this->userModel();

        if ($requested !== null) {
            $id = (int) $requested;
            if ((string) $id !== (string) $requested || $id < 1) {
                $this->write('Invalid user ID.', 'red');

                return null;
            }

            $user = $users->find($id);
            if ($user === null) {
                $this->write(sprintf('User #%d not found.', $id), 'red');

                return null;
            }

            return $user;
        }

        $user = $users->orderBy('id', 'ASC')->first();
        if ($user === null) {
            $this->write('No users found.', 'yellow');
        }

        return $user;
    }

    protected function userModel(): UserModel
    {
        return new UserModel();
    }

    protected function pushService(): PushNotificationService
    {
        return new PushNotificationService();
    }

    protected function write(string $text, ?string $foreground = null): void
    {
        CLI::write($text, $foreground);
    }

    private function success(int $userId, int $sent): int
    {
        $this->write(sprintf('Test push sent to %d subscription(s) for user #%d.', $sent, $userId), 'green');

        return EXIT_SUCCESS;
    }

    private function failure(string $message): int
    {
        $this->write($message, 'yellow');

        return EXIT_ERROR;
    }
}
