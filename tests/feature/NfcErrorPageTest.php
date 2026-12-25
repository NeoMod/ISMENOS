<?php

use App\Services\NfcService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * @internal
 */
final class NfcErrorPageTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $basePath = APPPATH . 'Database';
    protected $seed = '';

    public function testUnknownTagIsNotFound(): void
    {
        $this->assertErrorPage('unknown-token', 404, 'NFC tag not found or disabled.');
    }

    public function testMisconfiguredTagHidesCauseAndLogsIt(): void
    {
        $token = (new NfcService())->create(1, ['label' => 'No volume'])['token'];

        $body = $this->assertErrorPage($token, 422, 'This tag is not set up correctly.');

        $this->assertStringNotContainsString('volume_ml', $body);
        $this->assertLogContains('error', 'volume_ml must be greater than zero.');
    }

    public function testServerFaultHidesCauseAndLogsIt(): void
    {
        $token = (new NfcService())->create(1, ['label' => 'Glass', 'volume_ml' => 250, 'drink_type_id' => 1])['token'];
        $forge = Database::forge();
        $forge->renameTable('intake_events', 'intake_events_hidden');

        try {
            $body = $this->assertErrorPage($token, 500, 'Something went wrong.');
        } finally {
            $forge->renameTable('intake_events_hidden', 'intake_events');
        }

        $this->assertStringNotContainsString('intake_events', $body);
        $this->assertLogContains('error', 'NFC request failed: ');
        $this->assertLogContains('error', 'intake_events');
    }

    private function assertErrorPage(string $token, int $status, string $message): string
    {
        $result = $this->call('GET', 's/' . $token);
        $result->assertStatus($status);
        $body = (string) $result->response()->getBody();
        $this->assertStringContainsString($message, $body);

        return $body;
    }
}
