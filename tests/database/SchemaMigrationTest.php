<?php

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class SchemaMigrationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testFreshMigrationCreatesCriticalTablesAndFields(): void
    {
        foreach ([
            'users',
            'drink_types',
            'containers',
            'quick_actions',
            'nfc_tags',
            'intake_events',
            'notification_rules',
        ] as $table) {
            $this->assertTrue($this->db->tableExists($table), $table . ' table missing after migration');
        }

        $fields = $this->db->getFieldNames('notification_rules');

        $this->assertContains('send_time', $fields);
        $this->assertContains('timezone', $fields);
        $this->assertContains('last_sent_at', $fields);
        $this->seeInDatabase('users', ['id' => 1]);
        $this->seeInDatabase('drink_types', ['user_id' => 1, 'name' => 'Water']);
    }

    public function testUniqueNfcTokenHashConstraintBlocksDuplicates(): void
    {
        $builder = $this->db->table('nfc_tags');
        $row = [
            'user_id' => 1,
            'label' => 'Desk tag',
            'token_hash' => hash('sha256', 'same-token'),
            'action_type' => 'log_intake',
            'mode' => 'confirmation_page',
            'is_enabled' => 1,
        ];

        $builder->insert($row);

        $this->expectException(DatabaseException::class);
        $builder->insert($row);
    }

    public function testUniqueUndoConstraintAllowsMultipleNullsButBlocksDuplicateUndoReference(): void
    {
        $builder = $this->db->table('intake_events');
        $originalA = [
            'user_id' => 1,
            'event_time' => '2026-04-26 08:00:00',
            'volume_ml' => 250,
            'effective_volume_ml' => 250,
            'hydration_factor' => 1.00,
            'source' => 'manual',
            'undo_of_event_id' => null,
        ];
        $originalB = [
            'user_id' => 1,
            'event_time' => '2026-04-26 09:00:00',
            'volume_ml' => 300,
            'effective_volume_ml' => 300,
            'hydration_factor' => 1.00,
            'source' => 'manual',
            'undo_of_event_id' => null,
        ];

        $builder->insert($originalA);
        $firstId = (int) $this->db->insertID();
        $builder->insert($originalB);
        $this->assertGreaterThan($firstId, (int) $this->db->insertID());

        $builder->insert([
            'user_id' => 1,
            'event_time' => '2026-04-26 08:05:00',
            'volume_ml' => -250,
            'effective_volume_ml' => -250,
            'hydration_factor' => 1.00,
            'source' => 'undo',
            'undo_of_event_id' => $firstId,
        ]);

        $this->expectException(DatabaseException::class);
        $builder->insert([
            'user_id' => 1,
            'event_time' => '2026-04-26 08:06:00',
            'volume_ml' => -250,
            'effective_volume_ml' => -250,
            'hydration_factor' => 1.00,
            'source' => 'undo',
            'undo_of_event_id' => $firstId,
        ]);
    }
}
