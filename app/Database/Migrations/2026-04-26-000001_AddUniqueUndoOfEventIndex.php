<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use stdClass;

class AddUniqueUndoOfEventIndex extends Migration
{
    public function up(): void
    {
        foreach ($this->findSingleFieldIndexes('intake_events', 'undo_of_event_id') as $index) {
            if ($this->isUniqueIndex($index)) {
                continue;
            }

            $this->dropIndex('intake_events', (string) $index->name);
        }

        if ($this->findUniqueIndex('intake_events', 'undo_of_event_id') === null) {
            $this->createUniqueIndex('intake_events', 'undo_of_event_id', 'unique_undo_of_event_id');
        }
    }

    public function down(): void
    {
        foreach ($this->findSingleFieldIndexes('intake_events', 'undo_of_event_id') as $index) {
            if (! $this->isUniqueIndex($index)) {
                continue;
            }

            $this->dropIndex('intake_events', (string) $index->name);
        }

        if ($this->findNormalIndex('intake_events', 'undo_of_event_id') === null) {
            $this->createIndex('intake_events', 'undo_of_event_id', 'undo_of_event_id');
        }
    }

    private function findUniqueIndex(string $table, string $field): ?stdClass
    {
        foreach ($this->findSingleFieldIndexes($table, $field) as $index) {
            if ($this->isUniqueIndex($index)) {
                return $index;
            }
        }

        return null;
    }

    private function findNormalIndex(string $table, string $field): ?stdClass
    {
        foreach ($this->findSingleFieldIndexes($table, $field) as $index) {
            if (! $this->isUniqueIndex($index)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return list<stdClass>
     */
    private function findSingleFieldIndexes(string $table, string $field): array
    {
        $indexes = [];

        foreach ($this->db->getIndexData($table) as $index) {
            if (($index->fields ?? []) === [$field]) {
                $indexes[] = $index;
            }
        }

        return $indexes;
    }

    private function isUniqueIndex(stdClass $index): bool
    {
        return strtoupper((string) ($index->type ?? '')) === 'UNIQUE';
    }

    private function dropIndex(string $table, string $name): void
    {
        if ($name === '') {
            return;
        }

        $tableName = $this->prefixedTable($table);

        if ($this->isMySqlFamily()) {
            $this->db->query(sprintf(
                'ALTER TABLE `%s` DROP INDEX `%s`',
                $tableName,
                $name,
            ));

            return;
        }

        $this->db->query(sprintf('DROP INDEX IF EXISTS "%s"', $name));
    }

    private function createUniqueIndex(string $table, string $field, string $name): void
    {
        $tableName = $this->prefixedTable($table);

        if ($this->isMySqlFamily()) {
            $this->db->query(sprintf(
                'ALTER TABLE `%s` ADD UNIQUE KEY `%s` (`%s`)',
                $tableName,
                $name,
                $field,
            ));

            return;
        }

        $this->db->query(sprintf(
            'CREATE UNIQUE INDEX IF NOT EXISTS "%s" ON "%s" ("%s")',
            $name,
            $tableName,
            $field,
        ));
    }

    private function createIndex(string $table, string $field, string $name): void
    {
        $tableName = $this->prefixedTable($table);

        if ($this->isMySqlFamily()) {
            $this->db->query(sprintf(
                'ALTER TABLE `%s` ADD INDEX `%s` (`%s`)',
                $tableName,
                $name,
                $field,
            ));

            return;
        }

        $this->db->query(sprintf(
            'CREATE INDEX IF NOT EXISTS "%s" ON "%s" ("%s")',
            $name,
            $tableName,
            $field,
        ));
    }

    private function isMySqlFamily(): bool
    {
        return in_array($this->db->DBDriver, ['MySQLi', 'PDO'], true);
    }

    private function prefixedTable(string $table): string
    {
        return $this->db->prefixTable($table);
    }
}
