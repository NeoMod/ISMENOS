<?php

namespace App\Commands;

use App\Models\UserModel;
use App\Services\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SendDailySummary extends BaseCommand
{
    protected $group = 'Ismenos';
    protected $name = 'ismenos:daily-summary';
    protected $description = 'Send enabled daily water summaries through configured notification transports.';

    public function run(array $params)
    {
        $users = (new UserModel())->where('is_enabled', 1)->findAll();
        $service = new NotificationService();
        $sent = 0;

        foreach ($users as $user) {
            $sent += $service->sendDailySummary((int) $user['id']);
        }

        CLI::write(sprintf('Sent %d notification(s).', $sent));
    }
}
