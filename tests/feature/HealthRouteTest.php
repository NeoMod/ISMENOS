<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class HealthRouteTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    public function testHealthReturns200WithoutCookies(): void
    {
        $result = $this->call('GET', 'health');

        $result->assertStatus(200);
        $result->assertJSONExact([
            'ok' => true,
            'service' => 'ismenos',
        ]);
        $result->assertCookieMissing('ismenos_csrf_cookie');
        $result->assertCookieMissing('ismenos_session');
        $result->assertHeaderMissing('Set-Cookie');
    }
}
