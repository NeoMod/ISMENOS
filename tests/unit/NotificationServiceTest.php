<?php

use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;
use App\Models\UserModel;
use App\Services\NotificationService;
use App\Services\PushNotificationService;
use App\Services\StatsService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class NotificationServiceTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        putenv('NOTIFICATIONS_ENABLED=true');
    }

    protected function tearDown(): void
    {
        putenv('NOTIFICATIONS_ENABLED=');
        parent::tearDown();
    }

    public function testBeforeSendTimeDoesNotSend(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 20:59:00+00:00',
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
    }

    public function testAtOrAfterSendTimeSendsOnce(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 21:00:00+00:00',
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(1, $service->sentMessages);
        $this->assertSame('2026-04-25 21:00:00', $service->rulesState()[0]['last_sent_at']);
    }

    public function testSecondRunSameLocalDayDoesNotSendAgain(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 21:00:00+00:00',
        );

        $this->assertSame(1, $service->sendDue(1));

        $service->setNow('2026-04-25 23:30:00+00:00');

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(1, $service->sentMessages);
    }

    public function testNextLocalDayAfterSendTimeSendsAgain(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 21:00:00+00:00',
        );

        $this->assertSame(1, $service->sendDue(1));

        $service->setNow('2026-04-26 21:05:00+00:00');

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(2, $service->sentMessages);
        $this->assertSame('2026-04-26 21:05:00', $service->rulesState()[0]['last_sent_at']);
    }

    public function testRuleTimezoneOverridesUserTimezone(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '09:00:00', timezone: 'America/New_York')],
            users: [$this->user(timezone: 'Asia/Tokyo')],
            now: '2026-04-25 12:30:00+00:00',
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
    }

    public function testMissingRuleTimezoneFallsBackToUserTimezone(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '09:00:00', timezone: null)],
            users: [$this->user(timezone: 'Asia/Tokyo')],
            now: '2026-04-25 00:30:00+00:00',
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(1, $service->sentMessages);
    }

    public function testMissingUserTimezoneFallsBackToAppTimezone(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '09:00:00', timezone: null)],
            users: [$this->user(timezone: null)],
            now: '2026-04-25 09:00:00+00:00',
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(1, $service->sentMessages);
    }

    public function testDisabledRuleDoesNotSend(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(isEnabled: 0, sendTime: '09:00:00')],
            now: '2026-04-25 12:00:00+00:00',
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
    }

    public function testNonDailySummaryRuleDoesNotSend(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(ruleType: 'weekly_summary', sendTime: '09:00:00')],
            now: '2026-04-25 12:00:00+00:00',
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
    }

    public function testDisabledTargetDoesNotSend(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 21:00:00+00:00',
            targets: [[
                'id' => 10,
                'user_id' => 1,
                'label' => 'Phone',
                'service_url' => 'ntfy://example/topic',
                'is_enabled' => 0,
            ]],
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
        $this->assertNull($service->rulesState()[0]['last_sent_at']);
    }

    public function testFailedSendDoesNotMarkRuleAsSent(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00')],
            now: '2026-04-25 21:00:00+00:00',
            sendResult: false,
        );

        $this->assertSame(0, $service->sendDue(1));
        $this->assertNull($service->rulesState()[0]['last_sent_at']);
    }

    public function testPushDeliveryMarksRuleAsSentWithoutAppriseTarget(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00', lastSentAt: null, targetId: null)],
            now: '2026-04-25 21:00:00+00:00',
            targets: [],
            pushSendCount: 1,
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertSame('2026-04-25 21:00:00', $service->rulesState()[0]['last_sent_at']);
        $this->assertCount(1, $service->pushMessages());
    }

    public function testDisabledAppriseTransportStillAllowsPushRules(): void
    {
        putenv('NOTIFICATIONS_ENABLED=false');
        $service = $this->makeService(
            rules: [
                $this->rule(targetId: 10),
                ['id' => 21] + $this->rule(targetId: null),
            ],
            pushSendCount: 1,
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(0, $service->sentMessages);
        $this->assertCount(1, $service->pushMessages());
        $this->assertNull($service->rulesState()[0]['last_sent_at']);
        $this->assertNotNull($service->rulesState()[1]['last_sent_at']);
    }

    public function testAppriseRuleDoesNotAlsoTriggerPushDelivery(): void
    {
        $service = $this->makeService(
            rules: [$this->rule(sendTime: '21:00:00', targetId: 10)],
            now: '2026-04-25 21:00:00+00:00',
            pushSendCount: 1,
        );

        $this->assertSame(1, $service->sendDue(1));
        $this->assertCount(1, $service->sentMessages);
        $this->assertCount(0, $service->pushMessages());
    }

    /**
     * @param array<int, array<string, mixed>> $rules
     * @param array<int, array<string, mixed>> $users
     * @param array<int, array<string, mixed>>|null $targets
     */
    private function makeService(
        array $rules,
        ?array $users = null,
        string $now = '2026-04-25 21:00:00+00:00',
        bool $sendResult = true,
        ?array $targets = null,
        int $pushSendCount = 0,
    ): TestNotificationService {
        $ruleModel = new InMemoryNotificationRuleModel($rules);
        $targetModel = new InMemoryNotificationTargetModel($targets ?? [
            [
                'id' => 10,
                'user_id' => 1,
                'label' => 'Phone',
                'service_url' => 'ntfy://example/topic',
                'is_enabled' => 1,
            ],
        ]);
        $userModel = new InMemoryUserModel($users ?? [$this->user()]);
        $statsService = new FakeStatsService();
        $pushService = new FakePushNotificationService($pushSendCount);

        return new TestNotificationService(
            $targetModel,
            $ruleModel,
            $userModel,
            $statsService,
            $pushService,
            new \DateTimeImmutable($now, new \DateTimeZone('UTC')),
            $sendResult,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function rule(
        string $ruleType = 'daily_summary',
        int $isEnabled = 1,
        string $sendTime = '21:00:00',
        ?string $timezone = 'UTC',
        ?string $lastSentAt = null,
        ?int $targetId = 10,
    ): array {
        return [
            'id' => 20,
            'user_id' => 1,
            'target_id' => $targetId,
            'rule_type' => $ruleType,
            'is_enabled' => $isEnabled,
            'send_time' => $sendTime,
            'timezone' => $timezone,
            'last_sent_at' => $lastSentAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function user(?string $timezone = 'UTC'): array
    {
        return [
            'id' => 1,
            'display_name' => 'Ismenos User',
            'timezone' => $timezone,
            'daily_target_ml' => 2000,
            'preferred_unit' => 'ml',
            'theme' => 'system',
        ];
    }
}

final class TestNotificationService extends NotificationService
{
    /** @var list<array<string, string>> */
    public array $sentMessages = [];

    public function __construct(
        private readonly InMemoryNotificationTargetModel $targetModel,
        private readonly InMemoryNotificationRuleModel $ruleModel,
        private readonly InMemoryUserModel $userModel,
        private readonly FakeStatsService $statsModel,
        private readonly FakePushNotificationService $pushService,
        private \DateTimeImmutable $now,
        private bool $sendResult,
    ) {
        parent::__construct($targetModel, $ruleModel, $userModel, $statsModel, $pushService);
    }

    public function setNow(string $now): void
    {
        $this->now = new \DateTimeImmutable($now, new \DateTimeZone('UTC'));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rulesState(): array
    {
        return $this->ruleModel->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function pushMessages(): array
    {
        return $this->pushService->messages;
    }

    protected function claim(array $rule, \DateTimeImmutable $now): bool
    {
        return $this->ruleModel->update($rule['id'], ['last_sent_at' => $now->format('Y-m-d H:i:s')]);
    }

    protected function currentTime(): \DateTimeImmutable
    {
        return $this->now;
    }

    public function sendApprise(string $serviceUrl, string $title, string $body): bool
    {
        $this->sentMessages[] = [
            'service_url' => $serviceUrl,
            'title' => $title,
            'body' => $body,
        ];

        return $this->sendResult;
    }
}

final class FakePushNotificationService extends PushNotificationService
{
    /** @var list<array<string, mixed>> */
    public array $messages = [];

    public function __construct(private readonly int $sendCount)
    {
    }

    public function deliveryProblem(int $userId): ?string
    {
        return $this->sendCount > 0 ? null : 'no_devices';
    }

    public function sendToUser(int $userId, string $title, string $body, array $options = []): int
    {
        $this->messages[] = [
            'user_id' => $userId,
            'title' => $title,
            'body' => $body,
            'options' => $options,
        ];

        return $this->sendCount;
    }
}

final class InMemoryNotificationRuleModel extends NotificationRuleModel
{
    /** @var array<int, array<string, mixed>> */
    private array $rules;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /**
     * @param array<int, array<string, mixed>> $rules
     */
    public function __construct(array $rules)
    {
        $this->rules = array_values($rules);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function findAll(?int $limit = null, int $offset = 0)
    {
        $items = array_values($this->filtered());
        $this->filters = [];

        return $items;
    }

    public function update($id = null, $row = null): bool
    {
        foreach ($this->rules as &$rule) {
            if ((int) $rule['id'] === (int) $id) {
                $rule = $rule + [];
                foreach ((array) $row as $field => $value) {
                    $rule[$field] = $value;
                }
            }
        }
        unset($rule);

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->rules;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        return array_values(array_filter($this->rules, function (array $rule): bool {
            foreach ($this->filters as [$key, $value]) {
                if (($rule[$key] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }
}

final class InMemoryNotificationTargetModel extends NotificationTargetModel
{
    /** @var array<int, array<string, mixed>> */
    private array $targets;

    /** @var list<array{0:string,1:mixed}> */
    private array $filters = [];

    /**
     * @param array<int, array<string, mixed>> $targets
     */
    public function __construct(array $targets)
    {
        $this->targets = array_values($targets);
    }

    public function where($key, $value = null, ?bool $escape = null)
    {
        $this->filters[] = [(string) $key, $value];

        return $this;
    }

    public function find($id = null)
    {
        $items = $this->filtered();
        $this->filters = [];

        foreach ($items as $target) {
            if ((int) $target['id'] === (int) $id) {
                return $target;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filtered(): array
    {
        return array_values(array_filter($this->targets, function (array $target): bool {
            foreach ($this->filters as [$key, $value]) {
                if (($target[$key] ?? null) !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }
}

final class InMemoryUserModel extends UserModel
{
    /** @var array<int, array<string, mixed>> */
    private array $users;

    /**
     * @param array<int, array<string, mixed>> $users
     */
    public function __construct(array $users)
    {
        $this->users = array_values($users);
    }

    public function find($id = null)
    {
        foreach ($this->users as $user) {
            if ((int) $user['id'] === (int) $id) {
                return $user;
            }
        }

        return null;
    }
}

final class FakeStatsService extends StatsService
{
    public int $todayCalls = 0;

    public function today(int $userId): array
    {
        $this->todayCalls++;

        return [
            'totals' => [
                'effective_volume_ml' => 1500,
                'target_ml' => 2000,
                'percent' => 75.0,
            ],
        ];
    }
}
