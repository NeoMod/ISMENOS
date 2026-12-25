<?php

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Models\DailyGoalModel;
use App\Models\UserModel;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class StatsService
{
    /** Longest span /api/history and exports may request, in days (inclusive). */
    public const MAX_RANGE_DAYS = 366;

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
        $end = $endDate !== null ? $this->parseDate($endDate, 'Y-m-d', 'end', $tz) : new DateTimeImmutable('today', $tz);
        $start = $startDate !== null ? $this->parseDate($startDate, 'Y-m-d', 'start', $tz) : $end->sub(new DateInterval('P30D'));

        if ($start > $end) {
            throw new InvalidArgumentException('start must be on or before end.');
        }

        if ($start->diff($end)->days + 1 > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException('Date range must not exceed ' . self::MAX_RANGE_DAYS . ' days.');
        }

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
        $anchor = $month !== null ? $this->parseDate($month, 'Y-m', 'month', $tz) : new DateTimeImmutable('first day of this month', $tz);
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

        $goals = $this->goalsBetween($userId, $startDate, $endDate);
        $days = [];
        $period = new DatePeriod($startLocal, new DateInterval('P1D'), $endLocalExclusive);
        foreach ($period as $day) {
            $date = $day->format('Y-m-d');
            $days[$date] = [
                'date'                => $date,
                'target_ml'           => $goals[$date] ?? (int) $profile['daily_target_ml'],
                'volume_ml'           => 0,
                'effective_volume_ml' => 0,
                'percent'             => 0,
                'event_count'         => 0,
            ];
        }

        foreach ($events as $event) {
            // An undo is timestamped when it happens, possibly days after the intake, so skip
            // both halves of the pair instead of netting them on different days.
            if (! empty($event['undone_at']) || ! empty($event['undo_of_event_id'])) {
                continue;
            }

            $localDate = (new DateTimeImmutable($event['event_time'], new DateTimeZone('UTC')))
                ->setTimezone($tz)
                ->format('Y-m-d');

            if (! isset($days[$localDate])) {
                continue;
            }

            $days[$localDate]['volume_ml'] += (int) $event['volume_ml'];
            $days[$localDate]['effective_volume_ml'] += (int) $event['effective_volume_ml'];

            $days[$localDate]['event_count']++;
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
            'profile' => UserModel::publicProfile($profile),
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

    /**
     * @return array<string, int> target_ml keyed by goal_date
     */
    private function goalsBetween(int $userId, string $startDate, string $endDate): array
    {
        $rows = $this->dailyGoals
            ->where('user_id', $userId)
            ->where('goal_date >=', $startDate)
            ->where('goal_date <=', $endDate)
            ->findAll();

        return array_column(array_map(static fn (array $row): array => [
            'goal_date' => (string) $row['goal_date'],
            'target_ml' => (int) $row['target_ml'],
        ], $rows), 'target_ml', 'goal_date');
    }

    /**
     * Strictly parses a client-supplied date; rejects anything that does not round-trip (e.g. 2026-02-30).
     */
    private function parseDate(string $value, string $format, string $field, DateTimeZone $tz): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $value, $tz);
        if ($parsed === false || $parsed->format($format) !== $value) {
            throw new InvalidArgumentException(sprintf('%s must be a valid date in %s format.', $field, $format === 'Y-m' ? 'YYYY-MM' : 'YYYY-MM-DD'));
        }

        return $parsed;
    }

    private function requireUser(int $userId): array
    {
        $user = $this->users->find($userId);
        if ($user === null) {
            throw new NotFoundException('User not found.');
        }

        return $user;
    }
}
