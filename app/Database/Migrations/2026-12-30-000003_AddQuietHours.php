<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddQuietHours extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'quiet_start' => ['type' => 'TIME', 'null' => true, 'after' => 'theme'],
            'quiet_end'   => ['type' => 'TIME', 'null' => true, 'after' => 'quiet_start'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('users', ['quiet_start', 'quiet_end']);
    }
}
