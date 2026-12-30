<?php

use App\Models\IntakeEventModel;
use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;
use App\Models\UserModel;
use App\Services\AuthService;
use App\Services\IntakeService;
use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Runs the real rules, claims and stats against the database; only the clock and the network are replaced.
 *
 * @internal
 */
final class NotificationScheduleTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    private int $targetId;
    private string $day;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        putenv('NOTIFICATIONS_ENABLED=true');
        (new UserModel())->update(1, ['timezone' => 'UTC', 'daily_target_ml' => 2000, 'preferred_unit' => 'ml']);
        $this->db->table('daily_goals')->truncate();
        $this->targetId = (int) (new NotificationTargetModel())->insert(['user_id' => 1, 'label' => 'Phone', 'service_url' => 'json://x.test', 'is_enabled' => 1], true);
        // StatsService reads the real date, so the pretend clock stays on the real day.
        $this->day = gmdate('Y-m-d');
    }

    protected function tearDown(): void
    {
        putenv('NOTIFICATIONS_ENABLED');
        parent::tearDown();
    }

    public function testRemindsOncePerIntervalWhileBehindPaceAndOnlyInsideTheWindow(): void
    {
        $this->rule(['rule_type' => 'behind_goal', 'send_time' => '08:00:00', 'end_time' => '20:00:00', 'interval_minutes' => 120]);

        $sentAt = [];
        for ($minute = 0; $minute < 1440; $minute += 5) {
            $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            if ($this->at($time)->sendDue(1) > 0) {
                $sentAt[] = $time;
            }
        }

        $this->assertSame(['10:00', '12:00', '14:00', '16:00', '18:00', '20:00'], $sentAt);
    }

    public function testARecentDrinkOrBeingOnPaceHoldsTheReminder(): void
    {
        $this->rule(['rule_type' => 'behind_goal', 'send_time' => '08:00:00', 'end_time' => '20:00:00', 'interval_minutes' => 120]);
        $this->drink('11:00', 100);

        $this->assertSame(0, $this->at('12:59')->sendDue(1), 'a drink less than two hours ago');
        $service = $this->at('14:00');
        $this->assertSame(1, $service->sendDue(1));
        $this->assertSame('100 ml of 2,000 ml so far. About 900 ml more gets you back on pace.', $service->sent[0]);

        $event = $this->drink('14:01', 1500);
        $this->assertSame(0, $this->at('17:00')->sendDue(1), 'ahead of pace');

        (new IntakeService())->undo(1, $event);
        $this->assertSame(1, $this->at('17:00')->sendDue(1), 'an undone drink does not count');
    }

    public function testReachingTheTargetEndsReminders(): void
    {
        $this->rule(['rule_type' => 'behind_goal', 'send_time' => '08:00:00', 'end_time' => '20:00:00', 'interval_minutes' => 60]);
        $this->drink('09:00', 2000);

        $this->assertSame(0, $this->at('19:59')->sendDue(1));
    }

    public function testOverlappingRunsSendOnce(): void
    {
        $this->rule(['rule_type' => 'daily_summary', 'send_time' => '21:00:00']);
        $second = $this->at('21:00');
        $first = $this->at('21:00');
        // The second run starts while the first is still sending.
        $first->whileSending = static fn () => $second->sendDue(1);

        $this->assertSame(1, $first->sendDue(1));
        $this->assertSame([], $second->sent);
        $this->assertSame(0, $this->at('21:05')->sendDue(1));
    }

    public function testFailedDeliveryIsRecordedAndRetriedLater(): void
    {
        $id = $this->rule(['rule_type' => 'daily_summary', 'send_time' => '21:00:00']);
        $service = $this->at('21:00');
        $service->works = false;
        $this->assertSame(0, $service->sendDue(1));
        $this->seeInDatabase('notification_rules', ['id' => $id, 'last_sent_at' => null, 'last_failed_at' => $this->day . ' 21:00:00']);

        $this->assertSame(0, $this->at('21:14')->sendDue(1), 'waits before retrying');
        $this->assertSame(1, $this->at('21:15')->sendDue(1));
        $this->seeInDatabase('notification_rules', ['id' => $id, 'last_sent_at' => $this->day . ' 21:15:00', 'last_failed_at' => null]);
    }

    public function testOneBrokenRuleDoesNotStopTheOthers(): void
    {
        $this->rule(['rule_type' => 'daily_summary', 'send_time' => '20:00:00']);
        $this->rule(['rule_type' => 'daily_summary', 'send_time' => '20:00:00']);
        $service = $this->at('21:00');
        $service->whileSending = static function () use ($service): void {
            $service->whileSending = null;
            throw new RuntimeException('network');
        };

        $this->assertSame(1, $service->sendDue(1));
    }

    public function testMessagesUseThePreferredUnit(): void
    {
        (new UserModel())->update(1, ['preferred_unit' => 'oz']);
        $this->rule(['rule_type' => 'daily_summary', 'send_time' => '21:00:00']);
        $this->drink('09:00', 500);
        $service = $this->at('21:00');
        $service->sendDue(1);

        $this->assertSame(['17 oz of 68 oz (25%).'], $service->sent);
    }

    public function testRulesApiStoresRemindersAndReportsProblems(): void
    {
        $item = $this->api('POST', '', ['type' => 'behind_goal', 'enabled' => true, 'send_time' => '09:00', 'end_time' => '18:30', 'interval_minutes' => 90], 201)['item'];
        $this->assertSame(['09:00:00', '18:30:00', 90], [$item['send_time'], $item['end_time'], $item['interval_minutes']]);
        $this->assertSame('push_not_configured', $item['problem']);

        $id = '/' . $item['id'];
        $this->api('PATCH', $id, ['send_time' => '19:00'], 422);
        $this->api('PATCH', $id, ['interval_minutes' => 5], 422);
        $this->api('PATCH', $id, ['end_time' => 'late'], 422);
        $this->assertSame(90, $this->api('PATCH', $id, ['enabled' => false])['item']['interval_minutes']);
        $this->assertSame(['sent' => 0, 'problem' => 'push_not_configured'], $this->api('POST', $id . '/test', []));

        $this->assertNull($this->api('PATCH', $id, ['target_id' => $this->targetId])['item']['problem']);
        putenv('NOTIFICATIONS_ENABLED=false');
        $this->assertSame('apprise_disabled', $this->api('GET', '')['items'][0]['problem']);
        $this->assertNull($this->api('PATCH', $id, ['type' => 'daily_summary'])['item']['end_time']);
    }

    public function testNobodyCanTestAnotherPersonsRule(): void
    {
        $other = (int) (new UserModel())->insert(['display_name' => 'Sam', 'login_name' => 'sam', 'timezone' => 'UTC'], true);
        $id = (new NotificationRuleModel())->insert(['user_id' => $other, 'rule_type' => 'daily_summary', 'send_time' => '21:00:00', 'timezone' => ''], true);

        $this->api('POST', '/' . $id . '/test', [], 404);
    }

    private function rule(array $data): int
    {
        return (int) (new NotificationRuleModel())->insert($data + ['user_id' => 1, 'target_id' => $this->targetId, 'is_enabled' => 1, 'timezone' => ''], true);
    }

    private function drink(string $time, int $ml): int
    {
        return (int) (new IntakeEventModel())->insert([
            'user_id' => 1, 'event_time' => $this->day . ' ' . $time . ':00', 'volume_ml' => $ml, 'effective_volume_ml' => $ml, 'hydration_factor' => 1, 'source' => 'manual',
        ], true);
    }

    private function at(string $time): ClockedNotificationService
    {
        $service = new ClockedNotificationService();
        $service->now = new DateTimeImmutable($this->day . ' ' . $time, new DateTimeZone('UTC'));

        return $service;
    }

    private function api(string $method, string $path, array $payload = [], int $status = 200): ?array
    {
        $result = $this
            ->withSession(AuthService::sessionData((new UserModel())->find(1)))
            ->withHeaders([csrf_header() => csrf_hash()])
            ->withBody($payload === [] ? '' : json_encode($payload), 'application/json')
            ->call($method, 'api/notification-rules' . $path);
        $result->assertStatus($status);

        return json_decode((string) $result->response()->getBody(), true)['data'] ?? null;
    }
}

final class ClockedNotificationService extends NotificationService
{
    public DateTimeImmutable $now;
    public bool $works = true;
    public ?Closure $whileSending = null;

    /** @var list<string> */
    public array $sent = [];

    protected function currentTime(): DateTimeImmutable
    {
        return $this->now;
    }

    public function sendApprise(string $serviceUrl, string $title, string $body): bool
    {
        if ($this->whileSending !== null) {
            ($this->whileSending)();
        }
        $this->sent[] = $body;

        return $this->works;
    }
}
