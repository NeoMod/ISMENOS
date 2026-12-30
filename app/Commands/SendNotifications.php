<?php

namespace App\Commands;

use App\Models\UserModel;
use App\Services\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SendNotifications extends BaseCommand
{
    protected $group = 'Ismenos';
    protected $name = 'ismenos:notify';
    protected $description = 'Send reminders and daily summaries that are due. The app container runs this every minute.';

    public function run(array $params)
    {
        $users = (new UserModel())->where('is_enabled', 1)->findAll();
        $service = new NotificationService();
        $sent = 0;

        foreach ($users as $user) {
            $sent += $service->sendDue((int) $user['id']);
        }

        CLI::write(sprintf('Sent %d notification(s).', $sent));
    }
}
