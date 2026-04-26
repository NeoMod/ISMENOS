<?php

use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

/**
 * @internal
 */
final class AppConfigProxyTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        putenv('APP_BASE_URL');
        putenv('APP_PROXY_IPS');
        putenv('app.forceGlobalSecureRequests');
        putenv('app.indexPage');

        parent::tearDown();
    }

    public function testAppConfigReadsProxyAndHttpsEnvSettings(): void
    {
        putenv('APP_BASE_URL=https://water.example.test');
        putenv('APP_PROXY_IPS=127.0.0.1,10.0.0.0/24:X-Real-IP');
        putenv('app.forceGlobalSecureRequests=true');
        putenv('app.indexPage=');

        $config = config(App::class, false);

        $this->assertSame('https://water.example.test/', $config->baseURL);
        $this->assertTrue($config->forceGlobalSecureRequests);
        $this->assertSame('', $config->indexPage);
        $this->assertSame([
            '127.0.0.1' => 'X-Forwarded-For',
            '10.0.0.0/24' => 'X-Real-IP',
        ], $config->proxyIPs);
    }
}
