<?php

use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class RateLimitApiTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate = true;
    protected $refresh = true;
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();
        // The shared throttler keeps the (mock) cache it was built with in an earlier test;
        // rebuild it so it uses this test's fresh cache and starts with a full bucket.
        Services::resetSingle('throttler');
    }

    public function testNfcScanIsBlockedAfterLimitWithinWindow(): void
    {
        // Route filter: rateLimit:nfc-scan,30,60
        for ($i = 1; $i <= 30; $i++) {
            $response = $this->call('GET', 's/unknown-token');
            $this->assertNotSame(429, $response->response()->getStatusCode(), "request {$i} should be allowed");
        }

        $blocked = $this->call('GET', 's/unknown-token');

        $blocked->assertStatus(429);
        $blocked->assertJSONFragment(['ok' => false, 'error' => ['code' => 'rate_limited']]);
    }
}
