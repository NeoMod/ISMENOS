<?php

namespace App\Services;

use App\Models\NotificationRuleModel;
use App\Models\NotificationTargetModel;

class NotificationService
{
    public function __construct(
        private readonly NotificationTargetModel $targets = new NotificationTargetModel(),
        private readonly NotificationRuleModel $rules = new NotificationRuleModel(),
        private readonly StatsService $statsService = new StatsService(),
    ) {
    }

    public function sendDailySummary(int $userId): int
    {
        if (filter_var(getenv('NOTIFICATIONS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOL) !== true) {
            return 0;
        }

        $stats = $this->statsService->today($userId);
        $rules = $this->rules
            ->where('user_id', $userId)
            ->where('rule_type', 'daily_summary')
            ->where('is_enabled', 1)
            ->findAll();

        $sent = 0;
        foreach ($rules as $rule) {
            $target = $this->targets->where('user_id', $userId)->where('is_enabled', 1)->find((int) $rule['target_id']);
            if ($target === null) {
                continue;
            }

            $title = 'ISMENOS daily water summary';
            $body = sprintf(
                '%d ml effective of %d ml target (%s%%).',
                $stats['totals']['effective_volume_ml'],
                $stats['totals']['target_ml'],
                $stats['totals']['percent'],
            );

            if ($this->sendApprise($target['service_url'], $title, $body)) {
                $sent++;
                $this->rules->update((int) $rule['id'], ['last_sent_at' => gmdate('Y-m-d H:i:s')]);
            }
        }

        return $sent;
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
}
