<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAdminAuthFields extends Migration
{
    public function up(): void
    {
        $fields = [];

        if (! $this->db->fieldExists('login_name', 'users')) {
            $fields['login_name'] = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true, 'after' => 'display_name'];
        }

        if (! $this->db->fieldExists('password_hash', 'users')) {
            $fields['password_hash'] = ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'login_name'];
        }

        if (! $this->db->fieldExists('is_admin', 'users')) {
            $fields['is_admin'] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'password_hash'];
        }

        if ($fields !== []) {
            $this->forge->addColumn('users', $fields);
        }

        if (! $this->hasIndex('users', 'unique_login_name')) {
            $table = $this->db->prefixTable('users');
            $this->db->query(sprintf('CREATE UNIQUE INDEX %s ON %s (%s)', 'unique_login_name', $table, 'login_name'));
        }
    }

    public function down(): void
    {
        if ($this->hasIndex('users', 'unique_login_name')) {
            if ($this->db->DBDriver === 'SQLite3') {
                $this->db->query('DROP INDEX unique_login_name');
            } else {
                $this->db->query(sprintf('DROP INDEX %s ON %s', 'unique_login_name', $this->db->prefixTable('users')));
            }
        }

        foreach (['is_admin', 'password_hash', 'login_name'] as $field) {
            if ($this->db->fieldExists($field, 'users')) {
                $this->forge->dropColumn('users', $field);
            }
        }
    }

    private function hasIndex(string $table, string $indexName): bool
    {
        foreach ($this->db->getIndexData($table) as $index) {
            if (($index->name ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }
}
