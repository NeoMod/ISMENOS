<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateIsmenosSchema extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'display_name'    => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => 'Ismenos User'],
            'login_name'      => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'password_hash'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_admin'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'timezone'        => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'UTC'],
            'daily_target_ml' => ['type' => 'INT', 'unsigned' => true, 'default' => 2000],
            'preferred_unit'  => ['type' => 'VARCHAR', 'constraint' => 8, 'default' => 'ml'],
            'theme'           => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'system'],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('login_name', 'unique_login_name');
        $this->forge->createTable('users');

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'          => ['type' => 'INT', 'unsigned' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 80],
            'hydration_factor' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 1.00],
            'color'            => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => '#2563eb'],
            'is_default'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sort_order'       => ['type' => 'INT', 'default' => 0],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('drink_types');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'unsigned' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 80],
            'capacity_ml' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'is_enabled'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sort_order'  => ['type' => 'INT', 'default' => 0],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('containers');

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'unsigned' => true],
            'label'         => ['type' => 'VARCHAR', 'constraint' => 80],
            'volume_ml'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'drink_type_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'container_id'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'icon'          => ['type' => 'VARCHAR', 'constraint' => 48, 'default' => 'droplet'],
            'color'         => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => '#2563eb'],
            'is_enabled'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'sort_order'    => ['type' => 'INT', 'default' => 0],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('drink_type_id', 'drink_types', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('container_id', 'containers', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('quick_actions');

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'unsigned' => true],
            'label'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'token_hash'    => ['type' => 'CHAR', 'constraint' => 64],
            'action_type'   => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'log_intake'],
            'mode'          => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'confirmation_page'],
            'quick_action_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'volume_ml'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'drink_type_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'container_id'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'custom_url'    => ['type' => 'TEXT', 'null' => true],
            'is_enabled'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'last_scanned_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('quick_action_id', 'quick_actions', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('drink_type_id', 'drink_types', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('container_id', 'containers', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('nfc_tags');

        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'             => ['type' => 'INT', 'unsigned' => true],
            'event_time'          => ['type' => 'DATETIME'],
            'volume_ml'           => ['type' => 'INT'],
            'effective_volume_ml' => ['type' => 'INT'],
            'drink_type_id'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'hydration_factor'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 1.00],
            'source'              => ['type' => 'VARCHAR', 'constraint' => 32, 'default' => 'manual'],
            'container_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'quick_action_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'nfc_tag_id'          => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'note'                => ['type' => 'TEXT', 'null' => true],
            'undo_of_event_id'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'undone_at'           => ['type' => 'DATETIME', 'null' => true],
            'metadata'            => ['type' => 'JSON', 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'event_time']);
        $this->forge->addUniqueKey('undo_of_event_id', 'unique_undo_of_event_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('drink_type_id', 'drink_types', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('container_id', 'containers', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('quick_action_id', 'quick_actions', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('nfc_tag_id', 'nfc_tags', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('undo_of_event_id', 'intake_events', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('intake_events');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'goal_date'  => ['type' => 'DATE'],
            'target_ml'  => ['type' => 'INT', 'unsigned' => true],
            'note'       => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'goal_date']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('daily_goals');

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'unsigned' => true],
            'label'       => ['type' => 'VARCHAR', 'constraint' => 120],
            'service_url' => ['type' => 'TEXT'],
            'is_enabled'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notification_targets');

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'unsigned' => true],
            'target_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'rule_type'     => ['type' => 'VARCHAR', 'constraint' => 48, 'default' => 'daily_summary'],
            'is_enabled'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'send_time'     => ['type' => 'TIME', 'default' => '21:00:00'],
            'timezone'      => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'UTC'],
            'last_sent_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('target_id', 'notification_targets', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('notification_rules');

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'endpoint'   => ['type' => 'TEXT'],
            'p256dh'     => ['type' => 'TEXT'],
            'auth'       => ['type' => 'TEXT'],
            'user_agent' => ['type' => 'TEXT', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('push_subscriptions');

        $this->seedDefaults();
    }

    public function down(): void
    {
        foreach ([
            'push_subscriptions',
            'notification_rules',
            'notification_targets',
            'daily_goals',
            'intake_events',
            'nfc_tags',
            'quick_actions',
            'containers',
            'drink_types',
            'users',
        ] as $table) {
            $this->forge->dropTable($table, true);
        }
    }

    private function seedDefaults(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'display_name'    => 'Ismenos User',
            'timezone'        => 'UTC',
            'daily_target_ml' => 2000,
            'preferred_unit'  => 'ml',
            'theme'           => 'system',
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);
        $userId = (int) $this->db->insertID();

        $drinkTypes = [
            ['name' => 'Water', 'hydration_factor' => 1.00, 'color' => '#2563eb', 'is_default' => 1, 'sort_order' => 10],
            ['name' => 'Tea', 'hydration_factor' => 0.95, 'color' => '#16a34a', 'is_default' => 0, 'sort_order' => 20],
            ['name' => 'Coffee', 'hydration_factor' => 0.90, 'color' => '#92400e', 'is_default' => 0, 'sort_order' => 30],
            ['name' => 'Sports drink', 'hydration_factor' => 1.05, 'color' => '#ea580c', 'is_default' => 0, 'sort_order' => 40],
        ];

        foreach ($drinkTypes as $drink) {
            $this->db->table('drink_types')->insert($drink + [
                'user_id'    => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $water = $this->db->table('drink_types')->where('user_id', $userId)->where('name', 'Water')->get()->getRowArray();
        $waterId = (int) $water['id'];

        $containers = [
            ['name' => 'Glass', 'capacity_ml' => 250, 'is_enabled' => 1, 'sort_order' => 10],
            ['name' => 'Bottle', 'capacity_ml' => 750, 'is_enabled' => 1, 'sort_order' => 20],
        ];
        foreach ($containers as $container) {
            $this->db->table('containers')->insert($container + [
                'user_id'    => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach ([
            ['label' => 'Sip', 'volume_ml' => 100, 'icon' => 'sip', 'sort_order' => 10],
            ['label' => 'Glass', 'volume_ml' => 250, 'icon' => 'glass-water', 'sort_order' => 20],
            ['label' => 'Bottle', 'volume_ml' => 500, 'icon' => 'bottle', 'sort_order' => 30],
            ['label' => 'Custom', 'volume_ml' => null, 'icon' => 'plus', 'sort_order' => 40],
        ] as $action) {
            $this->db->table('quick_actions')->insert($action + [
                'user_id'       => $userId,
                'drink_type_id' => $waterId,
                'color'         => '#2563eb',
                'is_enabled'    => 1,
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
        }
    }
}
