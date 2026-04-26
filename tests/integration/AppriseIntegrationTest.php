<?php

use App\Services\NotificationService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @group apprise-integration
 *
 * @internal
 */
final class AppriseIntegrationTest extends CIUnitTestCase
{
    public function testRealAppriseTransportCanSendOneNotification(): void
    {
        if (filter_var(getenv('APPRISE_INTEGRATION_TESTS') ?: 'false', FILTER_VALIDATE_BOOL) !== true) {
            $this->markTestSkipped('Apprise smoke test skipped');
        }

        $apiUrl = trim((string) (getenv('APPRISE_API_URL') ?: ''));
        $target = trim((string) (getenv('APPRISE_TEST_TARGET') ?: ''));

        $missing = [];
        if ($apiUrl === '') {
            $missing[] = 'APPRISE_API_URL';
        }
        if ($target === '') {
            $missing[] = 'APPRISE_TEST_TARGET';
        }

        if ($missing !== []) {
            $this->fail('Apprise smoke test requires: ' . implode(', ', $missing));
        }

        putenv('APPRISE_API_URL=' . $apiUrl);

        $title = 'ISMENOS Apprise smoke test';
        $body = 'Single integration test notification from ISMENOS.';

        $this->assertTrue(
            (new NotificationService())->sendApprise($target, $title, $body),
            'Apprise smoke test failed. Check APPRISE_API_URL, APPRISE_TEST_TARGET, and Apprise target delivery.',
        );
    }
}
