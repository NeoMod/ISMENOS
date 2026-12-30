<?php

namespace App\Commands;

/**
 * Old name of ismenos:notify, kept so existing host schedules do not break.
 */
class SendDailySummary extends SendNotifications
{
    protected $name = 'ismenos:daily-summary';
    protected $description = 'Old name of ismenos:notify.';
}
