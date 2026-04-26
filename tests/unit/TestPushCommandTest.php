<?php

use App\Commands\TestPush;
use App\Services\PushNotificationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class TestPushCommandTest extends CIUnitTestCase
{
    public function testCommandReportsMissingConfig(): void
    {
        $command = new FakeTestPushCommand(
            ['id' => 7],
            new FakeTestPushNotificationService(['status' => 'config_missing', 'sent' => 0]),
        );

        $exit = $command->run([]);

        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertSame(['Push config missing or disabled.'], $command->messages);
    }

    public function testCommandReportsNoSubscriptions(): void
    {
        $command = new FakeTestPushCommand(
            ['id' => 7],
            new FakeTestPushNotificationService(['status' => 'no_subscriptions', 'sent' => 0]),
        );

        $exit = $command->run([]);

        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertSame(['No active push subscriptions for user #7.'], $command->messages);
    }

    public function testCommandReportsSuccessfulDispatch(): void
    {
        $service = new FakeTestPushNotificationService(['status' => 'success', 'sent' => 2]);
        $command = new FakeTestPushCommand(['id' => 7], $service);

        $exit = $command->run([]);

        $this->assertSame(EXIT_SUCCESS, $exit);
        $this->assertSame(['Test push sent to 2 subscription(s) for user #7.'], $command->messages);
        $this->assertSame(7, $service->calledUserId);
    }

    public function testCommandReportsSendFailure(): void
    {
        $command = new FakeTestPushCommand(
            ['id' => 7],
            new FakeTestPushNotificationService(['status' => 'send_failed', 'sent' => 0]),
        );

        $exit = $command->run([]);

        $this->assertSame(EXIT_ERROR, $exit);
        $this->assertSame(['Push send failed for user #7.'], $command->messages);
    }
}

final class FakeTestPushCommand extends TestPush
{
    /** @var list<string> */
    public array $messages = [];

    /**
     * @param array<string, mixed>|null $user
     */
    public function __construct(
        private readonly ?array $user,
        private readonly PushNotificationService $service,
    ) {
        parent::__construct(service('logger'), service('commands'));
    }

    protected function resolveUser(array $params): ?array
    {
        return $this->user;
    }

    protected function pushService(): PushNotificationService
    {
        return $this->service;
    }

    protected function write(string $text, ?string $foreground = null): void
    {
        $this->messages[] = $text;
    }
}

final class FakeTestPushNotificationService extends PushNotificationService
{
    public ?int $calledUserId = null;

    /**
     * @param array{status:string,sent:int} $result
     */
    public function __construct(private readonly array $result)
    {
    }

    public function testDeliveryForUser(int $userId): array
    {
        $this->calledUserId = $userId;

        return $this->result;
    }
}
