<?php

namespace App\Services;

use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;
use App\Models\UserModel;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

class NotificationService
{
    public function __construct(
        private readonly NotificationTargetModel $targets = new NotificationTargetModel(),
        private readonly NotificationRuleModel $rules = new NotificationRuleModel(),
        private readonly UserModel $users = new UserModel(),
        private readonly StatsService $statsService = new StatsService(),
        private readonly PushNotificationService $pushNotifications = new PushNotificationService(),
    ) {
    }

    public function sendDailySummary(int $userId): int
    {
        $user = $this->users->find($userId) ?? [];
        $now = $this->currentTime();
        $rules = $this->rules->where('user_id', $userId)->findAll();

        $sent = 0;
        foreach ($rules as $rule) {
            if (! $this->shouldSendDailySummary($rule, $user, $now)) {
                continue;
            }

            $stats = $this->statsService->today($userId);
            $title = 'ISMENOS daily water summary';
            $body = sprintf(
                '%d ml effective of %d ml target (%s%%).',
                $stats['totals']['effective_volume_ml'],
                $stats['totals']['target_ml'],
                $stats['totals']['percent'],
            );

            $deliveryCount = $this->deliverDailySummary($userId, $rule, $title, $body, $now);
            if ($deliveryCount > 0) {
                $sent += $deliveryCount;
                $this->markRuleSent((int) $rule['id'], $now);
            }
        }

        return $sent;
    }

    protected function currentTime(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    protected function shouldSendDailySummary(array $rule, array $user, DateTimeImmutable $now): bool
    {
        if (($rule['rule_type'] ?? null) !== 'daily_summary') {
            return false;
        }

        if ((int) ($rule['is_enabled'] ?? 0) !== 1) {
            return false;
        }

        $timezone = new DateTimeZone($this->resolveRuleTimezone($rule, $user));
        $localNow = $now->setTimezone($timezone);
        $scheduledAt = new DateTimeImmutable(
            $localNow->format('Y-m-d') . ' ' . $this->normalizeSendTime($rule['send_time'] ?? null),
            $timezone,
        );

        if ($localNow < $scheduledAt) {
            return false;
        }

        if (empty($rule['last_sent_at'])) {
            return true;
        }

        try {
            $lastSentAt = new DateTimeImmutable((string) $rule['last_sent_at'], new DateTimeZone('UTC'));
        } catch (Exception) {
            return true;
        }

        return $lastSentAt->setTimezone($timezone)->format('Y-m-d') !== $this->localDateForRule($rule, $user, $now);
    }

    protected function resolveRuleTimezone(array $rule, array $user): string
    {
        $timezone = $this->safeTimezone($rule['timezone'] ?? null)
            ?? $this->safeTimezone($user['timezone'] ?? null)
            ?? $this->safeTimezone(config('App')->appTimezone ?? null);

        return $timezone?->getName() ?? date_default_timezone_get();
    }

    protected function localDateForRule(array $rule, array $user, DateTimeImmutable $now): string
    {
        return $now
            ->setTimezone(new DateTimeZone($this->resolveRuleTimezone($rule, $user)))
            ->format('Y-m-d');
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
    private function resolveEnabledTarget(int $userId, array $rule): ?array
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
    private function deliverDailySummary(
        int $userId,
        array $rule,
        string $title,
        string $body,
        DateTimeImmutable $now,
    ): int {
        $target = $this->resolveEnabledTarget($userId, $rule);
        if ($target !== null) {
            if (! $this->appriseEnabled()) {
                return 0;
            }

            return $this->sendApprise($target['service_url'], $title, $body) ? 1 : 0;
        }

        if (! $this->isPushRule($rule)) {
            return 0;
        }

        return $this->pushNotifications->sendToUser($userId, $title, $body, [
            'topic' => 'daily-summary',
            'tag' => 'daily-summary',
            'click_path' => '/app/',
            'timestamp' => $now->getTimestamp(),
        ]);
    }

    private function appriseEnabled(): bool
    {
        return filter_var(getenv('NOTIFICATIONS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOL);
    }

    private function markRuleSent(int $ruleId, DateTimeImmutable $now): void
    {
        $this->rules->update($ruleId, [
            'last_sent_at' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $rule
     */
    private function isPushRule(array $rule): bool
    {
        return ! array_key_exists('target_id', $rule)
            || $rule['target_id'] === null
            || $rule['target_id'] === ''
            || (int) $rule['target_id'] === 0;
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
