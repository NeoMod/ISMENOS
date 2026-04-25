<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUniqueUndoOfEventIndex extends Migration
{
    public function up(): void
    {
        $this->forge->dropKey('intake_events', 'undo_of_event_id', false);
        $this->forge->addUniqueKey('undo_of_event_id', 'unique_undo_of_event_id');
        $this->forge->processIndexes('intake_events');
    }

    public function down(): void
    {
        $this->forge->dropKey('intake_events', 'unique_undo_of_event_id', false);
        $this->forge->addKey('undo_of_event_id');
        $this->forge->processIndexes('intake_events');
    }
}
