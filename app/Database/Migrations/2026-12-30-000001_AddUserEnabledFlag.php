<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUserEnabledFlag extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'is_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1, 'after' => 'is_admin'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('users', 'is_enabled');
    }
}
