<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddReminderRules extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('notification_rules', [
            'end_time'         => ['type' => 'TIME', 'null' => true, 'after' => 'send_time'],
            'interval_minutes' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'end_time'],
            'last_failed_at'   => ['type' => 'DATETIME', 'null' => true, 'after' => 'last_sent_at'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('notification_rules', ['end_time', 'interval_minutes', 'last_failed_at']);
    }
}
