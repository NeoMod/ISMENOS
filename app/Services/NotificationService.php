<?php

namespace App\Services;

use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;
use App\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;

class NotificationService
{
    public const SUMMARY = 'daily_summary';
    public const REMINDER = 'behind_goal';

    private const RETRY_MINUTES = 15;

    /** Being behind by less than this share of the target is not worth a reminder. */
    private const REMINDER_TOLERANCE = 0.05;

    public function __construct(
        private readonly NotificationTargetModel $targets = new NotificationTargetModel(),
        private readonly NotificationRuleModel $rules = new NotificationRuleModel(),
        private readonly UserModel $users = new UserModel(),
        private readonly StatsService $statsService = new StatsService(),
        private readonly PushNotificationService $pushNotifications = new PushNotificationService(),
    ) {
    }

    /**
     * Sends whatever is due for this user now. Safe to run as often as you like, even twice at once.
     */
    public function sendDue(int $userId): int
    {
        $user = $this->users->find($userId) ?? [];
        $now = $this->currentTime();
        $sent = 0;

        foreach ($this->rules->where('user_id', $userId)->findAll() as $rule) {
            try {
                $sent += $this->sendRuleIfDue($userId, $user, $rule, $now);
            } catch (Throwable $exception) {
                // One broken rule must not stop the others.
                log_message('error', 'Notification rule {id} failed: {exception}', ['id' => $rule['id'], 'exception' => $exception]);
            }
        }

        return $sent;
    }

    /**
     * Sends a test through the rule's own delivery path without touching its schedule.
     *
     * @param array<string, mixed> $rule
     *
     * @return array{sent: int, problem: string|null}
     */
    public function sendTest(int $userId, array $rule): array
    {
        $problem = $this->deliveryProblem($userId, $rule);
        $devices = empty($rule['target_id']) ? count($this->pushNotifications->listForUser($userId)) : 1;
        $sent = $problem === null
            ? $this->deliver($userId, $rule, 'ISMENOS test', 'This is where your ' . ($rule['rule_type'] === self::REMINDER ? 'reminders' : 'daily summary') . ' will appear.', 'test', 300)
            : 0;

        return ['sent' => $sent, 'failed' => $problem === null ? max(0, $devices - $sent) : 0, 'problem' => $problem ?? ($sent > 0 ? null : 'delivery_failed')];
    }

    /**
     * Why a rule cannot be delivered right now, or null when nothing stands in the way.
     *
     * @param array<string, mixed> $rule
     */
    public function deliveryProblem(int $userId, array $rule): ?string
    {
        if (empty($rule['target_id'])) {
            return $this->pushNotifications->deliveryProblem($userId);
        }

        if (! $this->appriseEnabled()) {
            return 'apprise_disabled';
        }

        return $this->enabledTarget($userId, $rule) === null ? 'target_disabled' : null;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $rule
     */
    private function sendRuleIfDue(int $userId, array $user, array $rule, DateTimeImmutable $now): int
    {
        if ((int) ($rule['is_enabled'] ?? 0) !== 1 || $this->failedRecently($rule, $now)) {
            return 0;
        }

        $message = match ($rule['rule_type'] ?? null) {
            self::SUMMARY  => $this->dueSummary($userId, $user, $rule, $now),
            self::REMINDER => $this->dueReminder($userId, $user, $rule, $now),
            default        => null,
        };

        if ($message === null || $this->deliveryProblem($userId, $rule) !== null) {
            return 0;
        }

        // Claim before sending, so an overlapping run cannot send the same notification twice.
        if (! $this->claim($rule, $now)) {
            return 0;
        }

        $sent = 0;
        try {
            $sent = $this->deliver($userId, $rule, $message['title'], $message['body'], $message['tag'], $message['ttl']);
        } finally {
            $this->rules->update((int) $rule['id'], $sent > 0
                ? ['last_failed_at' => null]
                : ['last_sent_at' => $rule['last_sent_at'] ?? null, 'last_failed_at' => $this->utc($now)]);
        }

        if ($sent === 0) {
            log_message('error', 'Notification rule {id} could not be delivered; next try in {minutes} minutes.', ['id' => $rule['id'], 'minutes' => self::RETRY_MINUTES]);
        }

        return $sent;
    }

    /**
     * @param array<string, mixed> $rule
     */
    protected function claim(array $rule, DateTimeImmutable $now): bool
    {
        $this->rules
            ->where('id', (int) $rule['id'])
            ->where('last_sent_at', $rule['last_sent_at'] ?? null)
            ->set('last_sent_at', $this->utc($now))
            ->update();

        return $this->rules->db->affectedRows() === 1;
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $rule
     *
     * @return array{title: string, body: string, tag: string, ttl: int}|null
     */
    private function dueSummary(int $userId, array $user, array $rule, DateTimeImmutable $now): ?array
    {
        $timezone = new DateTimeZone($this->resolveRuleTimezone($rule, $user));
        $localNow = $now->setTimezone($timezone);
        $lastSentAt = $this->parseUtc($rule['last_sent_at'] ?? null)?->setTimezone($timezone);

        if ($localNow < $this->localTime($localNow, $rule['send_time'] ?? null)
            || $lastSentAt?->format('Y-m-d') === $localNow->format('Y-m-d')) {
            return null;
        }

        $totals = $this->statsService->today($userId)['totals'];

        return [
            'title' => 'Your water today',
            'body'  => sprintf('%s of %s (%s%%).', $this->volume($totals['effective_volume_ml'], $user), $this->volume($totals['target_ml'], $user), round($totals['percent'])),
            'tag'   => 'daily-summary',
            'ttl'   => 3 * 3600,
        ];
    }

    /**
     * Due when the user is behind an even pace through the window and has neither logged a drink
     * nor been reminded for a whole interval.
     *
     * @param array<string, mixed> $user
     * @param array<string, mixed> $rule
     *
     * @return array{title: string, body: string, tag: string, ttl: int}|null
     */
    private function dueReminder(int $userId, array $user, array $rule, DateTimeImmutable $now): ?array
    {
        $localNow = $now->setTimezone(new DateTimeZone($this->resolveRuleTimezone($rule, $user)));
        $start = $this->localTime($localNow, $rule['send_time'] ?? null);
        $end = $this->localTime($localNow, $rule['end_time'] ?? null);
        $interval = max(1, (int) ($rule['interval_minutes'] ?? 0)) * 60;

        $overnight = $end <= $start;
        if ($overnight) {
            $localNow <= $end ? $start = $start->modify('-1 day') : $end = $end->modify('+1 day');
        }

        $quietSince = max($start->getTimestamp(), $this->parseUtc($rule['last_sent_at'] ?? null)?->getTimestamp() ?? 0);
        if ($localNow > $end || $now->getTimestamp() - $quietSince < $interval || $this->inQuietHours($user, $now)) {
            return null;
        }

        // A window past midnight spans two calendar days, so it counts drinks from its own start.
        $summary = $overnight ? $this->summarySince($userId, $user, $start, $now) : $this->statsService->today($userId);
        foreach ($summary['events'] ?? [] as $event) {
            if (empty($event['undone_at']) && empty($event['undo_of_event_id'])
                && $now->getTimestamp() - $this->parseUtc($event['event_time'])->getTimestamp() < $interval) {
                return null;
            }
        }

        $target = (int) $summary['totals']['target_ml'];
        $drunk = (int) $summary['totals']['effective_volume_ml'];
        $elapsed = ($now->getTimestamp() - $start->getTimestamp()) / max(1, $end->getTimestamp() - $start->getTimestamp());
        $behind = (int) ceil(($target * $elapsed - $drunk) / 10) * 10;
        if ($behind < $target * self::REMINDER_TOLERANCE) {
            return null;
        }

        return [
            'title' => 'Time for some water',
            'body'  => sprintf('%s of %s so far. About %s more gets you back on pace.', $this->volume($drunk, $user), $this->volume($target, $user), $this->volume($behind, $user)),
            'tag'   => 'water-reminder',
            'ttl'   => $interval,
        ];
    }

    /**
     * @param array<string, mixed> $user
     *
     * @return array{events: list<array<string, mixed>>, totals: array{target_ml: int, effective_volume_ml: int}}
     */
    private function summarySince(int $userId, array $user, DateTimeImmutable $start, DateTimeImmutable $now): array
    {
        $timezone = new DateTimeZone($this->resolveRuleTimezone([], $user));
        $range = $this->statsService->rangeSummary($userId, $start->setTimezone($timezone)->format('Y-m-d'), $now->setTimezone($timezone)->format('Y-m-d'));
        $events = array_values(array_filter($range['events'], fn (array $event): bool => empty($event['undone_at'])
            && empty($event['undo_of_event_id'])
            && $this->parseUtc($event['event_time']) >= $start));

        return [
            'events' => $events,
            'totals' => [
                'target_ml'           => (int) $range['days'][0]['target_ml'],
                'effective_volume_ml' => (int) array_sum(array_column($events, 'effective_volume_ml')),
            ],
        ];
    }

    /**
     * Quiet hours belong to the person, so they follow the profile timezone and cover every reminder.
     *
     * @param array<string, mixed> $user
     */
    private function inQuietHours(array $user, DateTimeImmutable $now): bool
    {
        $start = $user['quiet_start'] ?? null;
        $end = $user['quiet_end'] ?? null;
        if (empty($start) || empty($end)) {
            return false;
        }

        $time = $now->setTimezone(new DateTimeZone($this->resolveRuleTimezone([], $user)))->format('H:i:s');

        return $start < $end ? $time >= $start && $time < $end : $time >= $start || $time < $end;
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function failedRecently(array $rule, DateTimeImmutable $now): bool
    {
        $failedAt = $this->parseUtc($rule['last_failed_at'] ?? null);

        return $failedAt !== null && $now->getTimestamp() - $failedAt->getTimestamp() < self::RETRY_MINUTES * 60;
    }

    private function localTime(DateTimeImmutable $localNow, mixed $time): DateTimeImmutable
    {
        return new DateTimeImmutable($localNow->format('Y-m-d') . ' ' . $this->normalizeSendTime($time), $localNow->getTimezone());
    }

    private function parseUtc(mixed $value): ?DateTimeImmutable
    {
        try {
            return empty($value) ? null : new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    private function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $user
     */
    private function volume(int|float $ml, array $user): string
    {
        return ($user['preferred_unit'] ?? 'ml') === 'oz'
            ? round($ml / 29.5735) . ' oz'
            : number_format($ml) . ' ml';
    }

    protected function currentTime(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    protected function resolveRuleTimezone(array $rule, array $user): string
    {
        $timezone = $this->safeTimezone($rule['timezone'] ?? null)
            ?? $this->safeTimezone($user['timezone'] ?? null)
            ?? $this->safeTimezone(config('App')->appTimezone ?? null);

        return $timezone?->getName() ?? date_default_timezone_get();
    }

    public function sendApprise(string $serviceUrl, string $title, string $body): bool
    {
        $apiUrl = rtrim((string) (getenv('APPRISE_API_URL') ?: 'http://apprise:8000'), '/') . '/notify';
        $payload = json_encode([
            'urls'  => [$serviceUrl],
            'title' => $title,
            'body'  => $body,
        ]);

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
        ]);

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        return $status >= 200 && $status < 300;
    }

    /**
     * @param array<string, mixed> $rule
     *
     * @return array<string, mixed>|null
     */
    private function enabledTarget(int $userId, array $rule): ?array
    {
        if (empty($rule['target_id'])) {
            return null;
        }

        return $this->targets
            ->where('user_id', $userId)
            ->where('is_enabled', 1)
            ->find((int) $rule['target_id']);
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function deliver(int $userId, array $rule, string $title, string $body, string $tag, int $ttl): int
    {
        $target = $this->enabledTarget($userId, $rule);
        if ($target !== null) {
            return $this->sendApprise($target['service_url'], $title, $body) ? 1 : 0;
        }

        return $this->pushNotifications->sendToUser($userId, $title, $body, [
            'topic'      => $tag,
            // Push services may hold back anything less for a sleeping phone, which is too late for a reminder.
            'urgency'    => $tag === 'daily-summary' ? null : 'high',
            'tag'        => $tag,
            'click_path' => '/app/',
            'timestamp'  => $this->currentTime()->getTimestamp(),
            'ttl'        => $ttl,
        ]);
    }

    private function appriseEnabled(): bool
    {
        return filter_var(getenv('NOTIFICATIONS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOL);
    }

    private function normalizeSendTime(mixed $sendTime): string
    {
        if (! is_string($sendTime)) {
            return '21:00:00';
        }

        $normalized = trim($sendTime);
        if (preg_match('/^(2[0-3]|[01]\d):([0-5]\d)$/', $normalized) === 1) {
            return $normalized . ':00';
        }

        if (preg_match('/^(2[0-3]|[01]\d):([0-5]\d):([0-5]\d)$/', $normalized) === 1) {
            return $normalized;
        }

        return '21:00:00';
    }

    private function safeTimezone(mixed $timezone): ?DateTimeZone
    {
        if (! is_string($timezone) || trim($timezone) === '') {
            return null;
        }

        try {
            return new DateTimeZone(trim($timezone));
        } catch (Exception) {
            return null;
        }
    }
}
