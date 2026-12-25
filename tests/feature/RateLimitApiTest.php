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
    protected $namespace = 'App';
    protected $seed = '';

    protected function setUp(): void
    {
        parent::setUp();
        // The shared throttler keeps the (mock) cache it was built with in an earlier test;
        // rebuild it so it uses this test's fresh cache and starts with a full bucket.
        Services::resetSingle('throttler');
        // Freeze its clock so slow runs do not refill the bucket.
        service('throttler')->setTestTime(time());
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

    public function testLoginIsBlockedAfterLimitWithLoginPage(): void
    {
        // Route filter: loginRateLimit:login,10,300
        $attempt = fn () => $this->call('POST', 'login', [
            csrf_token() => csrf_hash(),
            'login_name' => 'admin',
            'password' => 'wrong',
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $this->assertNotSame(429, $attempt()->response()->getStatusCode(), "attempt {$i} should be allowed");
        }

        $blocked = $attempt();

        $blocked->assertStatus(429);
        $body = (string) $blocked->response()->getBody();
        $this->assertStringContainsString('Too many login attempts', $body);
        $this->assertStringContainsString('action="/login"', $body);
        $this->assertNotSame(429, $this->call('GET', 'login')->response()->getStatusCode());
    }
}
