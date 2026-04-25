<?php

namespace App\Services;

class ExportService
{
    public function __construct(private readonly StatsService $statsService = new StatsService())
    {
    }

    public function json(int $userId, ?string $startDate = null, ?string $endDate = null): array
    {
        return $this->statsService->history($userId, $startDate, $endDate);
    }

    public function csv(int $userId, ?string $startDate = null, ?string $endDate = null): string
    {
        $data = $this->json($userId, $startDate, $endDate);
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, [
            'id',
            'event_time_utc',
            'volume_ml',
            'effective_volume_ml',
            'drink_type',
            'hydration_factor',
            'source',
            'container',
            'quick_action',
            'nfc_tag_id',
            'undo_of_event_id',
            'undone_at',
            'note',
        ]);

        foreach ($data['events'] as $event) {
            fputcsv($handle, [
                $event['id'],
                $event['event_time'],
                $event['volume_ml'],
                $event['effective_volume_ml'],
                $event['drink_type_name'],
                $event['hydration_factor'],
                $event['source'],
                $event['container_name'],
                $event['quick_action_label'],
                $event['nfc_tag_id'],
                $event['undo_of_event_id'],
                $event['undone_at'],
                $event['note'],
            ]);
        }

        rewind($handle);

        return stream_get_contents($handle);
    }
}
