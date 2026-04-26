<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use stdClass;

class AddUniqueUndoOfEventIndex extends Migration
{
    public function up(): void
    {
        $index = $this->findSingleFieldIndex('intake_events', 'undo_of_event_id', 'INDEX');
        if ($index !== null) {
            $this->forge->dropKey('intake_events', $index->name, false);
        }

        if ($this->findSingleFieldIndex('intake_events', 'undo_of_event_id', 'UNIQUE') === null) {
            $this->forge->addUniqueKey('undo_of_event_id', 'unique_undo_of_event_id');
            $this->forge->processIndexes('intake_events');
        }
    }

    public function down(): void
    {
        $index = $this->findSingleFieldIndex('intake_events', 'undo_of_event_id', 'UNIQUE');
        if ($index !== null) {
            $this->forge->dropKey('intake_events', $index->name, false);
        }

        if ($this->findSingleFieldIndex('intake_events', 'undo_of_event_id', 'INDEX') === null) {
            $this->forge->addKey('undo_of_event_id');
            $this->forge->processIndexes('intake_events');
        }
    }

    private function findSingleFieldIndex(string $table, string $field, string $type): ?stdClass
    {
        foreach ($this->db->getIndexData($table) as $index) {
            if (
                strtoupper((string) ($index->type ?? '')) === strtoupper($type)
                && ($index->fields ?? []) === [$field]
            ) {
                return $index;
            }
        }

        return null;
    }
}
