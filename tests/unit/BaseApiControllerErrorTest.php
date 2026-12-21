<?php

use App\Controllers\Api\BaseApiController;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class BaseApiControllerErrorTest extends CIUnitTestCase
{
    public function testUnexpectedExceptionReturnsGenericServerError(): void
    {
        $controller = new ThrowingApiController();
        $controller->initController(service('request'), service('response'), service('logger'));

        $response = $controller->run(static function (): never {
            throw new RuntimeException('SQLSTATE[HY000] secret-db-host password=hunter2');
        });

        $this->assertSame(500, $response->getStatusCode());
        $body = json_decode((string) $response->getBody(), true);
        $this->assertSame(['ok' => false, 'error' => ['code' => 'server_error', 'message' => 'Unexpected server error.']], $body);
        $this->assertStringNotContainsString('hunter2', (string) $response->getBody());
    }
}

final class ThrowingApiController extends BaseApiController
{
    public function run(callable $callback)
    {
        return $this->handle($callback);
    }
}
