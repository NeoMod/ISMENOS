<?php

namespace App\Services;

use App\Models\DailyGoalModel;
use App\Models\UserModel;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class StatsService
{
    public function __construct(
        private readonly IntakeService $intakeService = new IntakeService(),
        private readonly DailyGoalModel $dailyGoals = new DailyGoalModel(),
        private readonly UserModel $users = new UserModel(),
    ) {
    }

    public function today(int $userId): array
    {
        $profile = $this->requireUser($userId);
        $today = new DateTimeImmutable('now', new DateTimeZone($profile['timezone']));

        return $this->rangeSummary($userId, $today->format('Y-m-d'), $today->format('Y-m-d'));
    }

    public function history(int $userId, ?string $startDate, ?string $endDate): array
    {
        $profile = $this->requireUser($userId);
        $tz = new DateTimeZone($profile['timezone']);
        $end = $endDate !== null ? new DateTimeImmutable($endDate, $tz) : new DateTimeImmutable('today', $tz);
        $start = $startDate !== null ? new DateTimeImmutable($startDate, $tz) : $end->sub(new DateInterval('P30D'));

        return $this->rangeSummary($userId, $start->format('Y-m-d'), $end->format('Y-m-d'));
    }

    public function weekly(int $userId): array
    {
        $profile = $this->requireUser($userId);
        $today = new DateTimeImmutable('today', new DateTimeZone($profile['timezone']));
        $start = $today->sub(new DateInterval('P6D'));

        return $this->rangeSummary($userId, $start->format('Y-m-d'), $today->format('Y-m-d'));
    }

    public function monthly(int $userId, ?string $month = null): array
    {
        $profile = $this->requireUser($userId);
        $tz = new DateTimeZone($profile['timezone']);
        $anchor = $month !== null ? new DateTimeImmutable($month . '-01', $tz) : new DateTimeImmutable('first day of this month', $tz);
        $start = $anchor->modify('first day of this month');
        $end = $anchor->modify('last day of this month');

        return $this->rangeSummary($userId, $start->format('Y-m-d'), $end->format('Y-m-d'));
    }

    public function rangeSummary(int $userId, string $startDate, string $endDate): array
    {
        $profile = $this->requireUser($userId);
        $tz = new DateTimeZone($profile['timezone']);
        $startLocal = new DateTimeImmutable($startDate . ' 00:00:00', $tz);
        $endLocalExclusive = (new DateTimeImmutable($endDate . ' 00:00:00', $tz))->add(new DateInterval('P1D'));
        $events = $this->intakeService->eventsBetween(
            $userId,
            $startLocal->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            $endLocalExclusive->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        );

        $days = [];
        $period = new DatePeriod($startLocal, new DateInterval('P1D'), $endLocalExclusive);
        foreach ($period as $day) {
            $date = $day->format('Y-m-d');
            $target = $this->targetForDate($userId, $date, (int) $profile['daily_target_ml']);
            $days[$date] = [
                'date'                => $date,
                'target_ml'           => $target,
                'volume_ml'           => 0,
                'effective_volume_ml' => 0,
                'percent'             => 0,
                'event_count'         => 0,
            ];
        }

        foreach ($events as $event) {
            $localDate = (new DateTimeImmutable($event['event_time'], new DateTimeZone('UTC')))
                ->setTimezone($tz)
                ->format('Y-m-d');

            if (! isset($days[$localDate])) {
                continue;
            }

            $days[$localDate]['volume_ml'] += (int) $event['volume_ml'];
            $days[$localDate]['effective_volume_ml'] += (int) $event['effective_volume_ml'];

            if ((int) $event['volume_ml'] > 0 && empty($event['undone_at'])) {
                $days[$localDate]['event_count']++;
            }
        }

        foreach ($days as &$day) {
            $day['volume_ml'] = max(0, $day['volume_ml']);
            $day['effective_volume_ml'] = max(0, $day['effective_volume_ml']);
            $day['percent'] = $day['target_ml'] > 0
                ? min(999, round(($day['effective_volume_ml'] / $day['target_ml']) * 100, 1))
                : 0;
        }
        unset($day);

        $totalVolume = array_sum(array_column($days, 'volume_ml'));
        $totalEffective = array_sum(array_column($days, 'effective_volume_ml'));
        $totalTarget = array_sum(array_column($days, 'target_ml'));

        return [
            'profile' => $profile,
            'range'   => [
                'start_date' => $startDate,
                'end_date'   => $endDate,
                'timezone'   => $profile['timezone'],
            ],
            'totals'  => [
                'volume_ml'           => $totalVolume,
                'effective_volume_ml' => $totalEffective,
                'target_ml'           => $totalTarget,
                'percent'             => $totalTarget > 0 ? round(($totalEffective / $totalTarget) * 100, 1) : 0,
            ],
            'days'    => array_values($days),
            'events'  => $events,
        ];
    }

    private function targetForDate(int $userId, string $date, int $fallback): int
    {
        $goal = $this->dailyGoals->where('user_id', $userId)->where('goal_date', $date)->first();

        return $goal === null ? $fallback : (int) $goal['target_ml'];
    }

    private function requireUser(int $userId): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            throw new RuntimeException('User not found.');
        }

        return $user;
    }
}
